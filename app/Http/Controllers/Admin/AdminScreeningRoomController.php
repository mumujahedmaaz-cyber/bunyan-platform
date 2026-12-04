<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\BootcampStage;
use App\Models\NotificationDelivery;
use App\Models\ProgramRun;
use App\Services\Admissions\ApplicationScreeningService;
use App\Services\Admissions\StudentAccountActivationService;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Programs\WorkshopAttendanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminScreeningRoomController extends Controller
{
    public function index(Request $request, ProgramRun $run): View
    {
        $run->loadMissing('program');

        $query = Application::with(['student', 'formVersion', 'reviewer', 'attendanceConfirmer', 'enrollment'])
            ->where('program_run_id', $run->id);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('interview_confirmed')) {
            $query->where('interview_confirmed', $request->boolean('interview_confirmed'));
        }

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->query('search')).'%';
            $query->where(function ($q) use ($search): void {
                $q->whereHas('student', function ($sq) use ($search): void {
                    $sq->where('full_name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                })->orWhere('applicant_snapshot_json->full_name', 'like', $search)
                    ->orWhere('applicant_snapshot_json->email', 'like', $search);
            });
        }

        $applications = $query->orderBy('id', 'desc')->paginate(25)->withQueryString();

        // Load latest notifications for the paginated application IDs
        $appIds = $applications->pluck('id')->all();
        $latestDeliveries = NotificationDelivery::whereIn('application_id', $appIds)
            ->where('channel', 'email')
            ->whereIn('message_type', ['decision_accepted', 'decision_rejected', 'decision_waitlisted'])
            ->orderByDesc('id')
            ->get()
            ->groupBy('application_id')
            ->map(fn ($group) => $group->first());

        $statusCounts = [
            'all' => Application::where('program_run_id', $run->id)->count(),
            'under_review' => Application::where('program_run_id', $run->id)->where('status', 'under_review')->count(),
            'accepted' => Application::where('program_run_id', $run->id)->where('status', 'accepted')->count(),
            'waitlisted' => Application::where('program_run_id', $run->id)->where('status', 'waitlisted')->count(),
            'rejected' => Application::where('program_run_id', $run->id)->where('status', 'rejected')->count(),
        ];

        return view('admin.screening.index', compact('run', 'applications', 'latestDeliveries', 'statusCounts'));
    }

    public function recordDecision(
        Request $request,
        Application $application,
        ApplicationScreeningService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => 'required|string|in:under_review,accepted,waitlisted,rejected,withdrawn',
            'reason' => 'nullable|string|max:1000',
            'interview_confirmed' => 'nullable|boolean',
        ]);

        $interviewConfirmed = $request->has('interview_confirmed')
            ? $request->boolean('interview_confirmed')
            : null;

        $result = DB::transaction(function () use ($service, $application, $validated, $interviewConfirmed): array {
            ProgramRun::whereKey($application->program_run_id)->lockForUpdate()->firstOrFail();
            $service->recordDecision(
                app: $application,
                newStatus: $validated['status'],
                reviewerUserId: (int) Auth::id(),
                reason: $validated['reason'] ?? null,
                interviewConfirmed: $interviewConfirmed,
            );

            return $service->dispatchPendingDecisionNotifications($application->program_run_id, (int) Auth::id(), applicationIds: [$application->id]);
        });

        $message = "تم حفظ القرار وإرسال {$result['queued_count']} إشعار قرار عبر البريد الإلكتروني.";
        if ($validated['status'] === 'accepted' && $application->programRun->program_type === 'bootcamp' && ! $application->fresh()->interview_confirmed) {
            $message .= ' القبول في المعسكر يتطلب تأكيد المقابلة قبل إرسال الإشعار.';
        }

        return back()->with('success_message', $message);
    }

    public function bulkReject(
        ProgramRun $run,
        ApplicationScreeningService $service,
    ): RedirectResponse {
        [$rejectedCount, $result] = DB::transaction(function () use ($service, $run): array {
            ProgramRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $count = $service->bulkRejectRemainingUnderReview($run->id, (int) Auth::id());
            $notifications = $service->dispatchPendingDecisionNotifications($run->id, (int) Auth::id(), applicationIds: Application::where('program_run_id', $run->id)->where('status', 'rejected')->pluck('id')->all());

            return [$count, $notifications];
        });

        return back()->with('success_message', "تم حفظ اعتذار {$rejectedCount} طلب وإرسال {$result['queued_count']} إشعار قرار عبر البريد الإلكتروني.");
    }

    public function dispatchNotifications(
        ProgramRun $run,
        ApplicationScreeningService $service,
    ): RedirectResponse {
        $result = $service->dispatchPendingDecisionNotifications(
            programRunId: $run->id,
            triggeredByUserId: (int) Auth::id(),
        );

        $queuedCount = $result['queued_count'];

        return back()->with('success_message', "تم إرسال {$queuedCount} إشعار قرار عبر البريد الإلكتروني.");
    }

    public function confirmAttendance(
        Request $request,
        Application $application,
        WorkshopAttendanceService $service,
    ): RedirectResponse {
        $service->confirmAttendance(
            app: $application,
            evidenceSource: 'manual_moderator_verify',
            confirmedByUserId: (int) Auth::id(),
        );

        return back()->with('success_message', "تم توثيق وتأكيد حضور المشارك #{$application->id} بنجاح.");
    }

    public function issueWorkshopCertificate(
        Application $application,
        CertificateAndReviewService $service,
    ): RedirectResponse {
        try {
            $cert = $service->issueWorkshopCertificate(
                app: $application,
                issuedByUserId: (int) Auth::id(),
            );
        } catch (\RuntimeException $e) {
            report($e);

            return back()->withErrors(['certificate_error' => 'تعذر إصدار الشهادة. تحقق من توثيق الحضور وحالة الشهادة الحالية، ثم حاول مجددًا.']);
        }

        return back()->with('success_message', "تم إصدار الشهادة الموثقة بنجاح برمز: {$cert->verification_code}");
    }

    public function enrollAndActivateBootcampStudent(
        Application $application,
        BootcampStageProgressionService $progressionService,
        StudentAccountActivationService $activationService,
    ): RedirectResponse {
        $application->loadMissing(['programRun', 'student', 'enrollment']);

        if ($application->programRun?->program_type !== 'bootcamp') {
            return back()->withErrors(['bootcamp_enroll_error' => 'هذا الإجراء مخصص لطلبات المعسكرات فقط.']);
        }

        if ($application->status !== 'accepted') {
            return back()->withErrors(['bootcamp_enroll_error' => 'يجب قبول الطلب أولاً قبل تسجيل الطالب في المعسكر وتفعيل حسابه.']);
        }

        if ($application->student === null) {
            return back()->withErrors(['bootcamp_enroll_error' => 'لا يوجد ملف طالب مرتبط بهذا الطلب.']);
        }

        if (! BootcampStage::where('program_run_id', $application->program_run_id)->exists()) {
            return back()->withErrors(['bootcamp_enroll_error' => 'يرجى إنشاء المرحلة الأولى للمعسكر أولاً من مساحة إدارة المعسكر قبل تسجيل الطالب.']);
        }

        $progressionService->enrollAcceptedApplicant(
            app: $application,
            assignedMentorId: null,
            actorUserId: (int) Auth::id(),
        );

        $activationService->provisionAndSendActivationLink(
            student: $application->student,
            bootcampTitle: $application->programRun->cohort_title,
        );

        return back()->with('success_message', "تم تسجيل الطالب في المعسكر وتفعيل حسابه وإرسال رابط تعيين كلمة المرور إلى {$application->student->email}.");
    }
}
