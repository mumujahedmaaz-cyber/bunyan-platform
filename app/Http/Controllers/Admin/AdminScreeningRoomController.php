<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\NotificationDelivery;
use App\Models\ProgramRun;
use App\Services\Admissions\ApplicationScreeningService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Programs\WorkshopAttendanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminScreeningRoomController extends Controller
{
    public function index(Request $request, ProgramRun $run): View
    {
        $run->loadMissing('program');

        $query = Application::with(['student', 'formVersion', 'reviewer', 'attendanceConfirmer'])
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

        $service->recordDecision(
            app: $application,
            newStatus: $validated['status'],
            reviewerUserId: (int) Auth::id(),
            reason: $validated['reason'] ?? null,
            interviewConfirmed: $interviewConfirmed,
        );

        return back()->with('success_message', "تم تحديث قرار الفرز للطلب #{$application->id} بنجاح.");
    }

    public function bulkReject(
        ProgramRun $run,
        ApplicationScreeningService $service,
    ): RedirectResponse {
        $rejectedCount = $service->bulkRejectRemainingUnderReview(
            programRunId: $run->id,
            reviewerUserId: (int) Auth::id(),
        );

        return back()->with('success_message', "تم الرفض الجماعي للطلبات المتبقية قيد المراجعة بنجاح (العدد: {$rejectedCount}).");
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

        return back()->with('success_message', "تم إدراج {$queuedCount} إشعار قرار في طابور الإرسال بنجاح.");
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
}
