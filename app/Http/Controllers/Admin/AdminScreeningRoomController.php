<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessToken;
use App\Models\ActiveBuddyMembership;
use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\Certificate;
use App\Models\DailyLog;
use App\Models\EnrollmentShieldLog;
use App\Models\EnrollmentStageProgress;
use App\Models\NotificationDelivery;
use App\Models\PointsLedger;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\SessionAttendance;
use App\Models\TaskSubmission;
use App\Services\Admissions\ApplicationScreeningService;
use App\Services\Admissions\StudentAccountActivationService;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Programs\WorkshopAttendanceService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminScreeningRoomController extends Controller
{
    public function index(Request $request, ProgramRun $run): View
    {
        $run->loadMissing('program');

        $applications = $this->filteredApplicationsQuery($request, $run)
            ->orderBy('id', 'desc')
            ->paginate(25)
            ->withQueryString();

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

        try {
            $activationService->provisionAndSendActivationLink(
                student: $application->student,
                bootcampTitle: $application->programRun->cohort_title,
            );
        } catch (\DomainException) {
            return back()->withErrors([
                'bootcamp_enroll_error' => 'تم التسجيل في المعسكر، وتعذّر إرسال التفعيل لأن البريد مرتبط بحساب غير مؤهل. راجع مسؤول الحسابات.',
            ]);
        }

        return back()->with('success_message', "تم تسجيل الطالب في المعسكر وتفعيل حسابه وإرسال رابط تعيين كلمة المرور إلى {$application->student->email}.");
    }

    public function destroyApplication(Application $application, AuditLoggerService $auditLogger): RedirectResponse
    {
        if (Certificate::where('application_id', $application->id)->where('status', 'active')->exists()) {
            return back()->withErrors([
                'delete_error' => 'لا يمكن حذف هذا الطلب لوجود شهادة نشطة صادرة له.',
            ]);
        }

        if (Certificate::where('application_id', $application->id)->exists()) {
            return back()->withErrors([
                'delete_error' => 'لا يمكن حذف طلب مرتبط بسجل شهادة موثقة حفاظاً على سجل التحقق.',
            ]);
        }

        $applicationId = $application->id;

        DB::transaction(function () use ($application, $auditLogger): void {
            Review::where('application_id', $application->id)->delete();

            $enrollment = BootcampEnrollment::where('application_id', $application->id)->first();
            if ($enrollment !== null) {
                $pairIds = BuddyPair::where('enrollment_low_id', $enrollment->id)
                    ->orWhere('enrollment_high_id', $enrollment->id)
                    ->pluck('id');

                ActiveBuddyMembership::where('enrollment_id', $enrollment->id)->delete();
                if ($pairIds->isNotEmpty()) {
                    ActiveBuddyMembership::whereIn('buddy_pair_id', $pairIds)->delete();
                    BuddyPair::whereIn('id', $pairIds)->delete();
                }

                EnrollmentShieldLog::where('enrollment_id', $enrollment->id)->delete();
                DailyLog::where('enrollment_id', $enrollment->id)->delete();
                PointsLedger::where('enrollment_id', $enrollment->id)->delete();
                TaskSubmission::where('enrollment_id', $enrollment->id)->delete();
                SessionAttendance::where('enrollment_id', $enrollment->id)->delete();
                EnrollmentStageProgress::where('enrollment_id', $enrollment->id)->delete();
                $enrollment->delete();
            }

            AccessToken::where('application_id', $application->id)->delete();
            NotificationDelivery::where('application_id', $application->id)->update(['application_id' => null]);
            ApplicationDraft::where('converted_application_id', $application->id)->update(['converted_application_id' => null]);

            $auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'application.deleted',
                targetType: 'application',
                targetId: $application->id,
                oldValues: ['program_run_id' => $application->program_run_id, 'student_id' => $application->student_id],
                reason: 'Safe deletion of application without certificates',
            );

            $application->delete();
        });

        return back()->with('success_message', "تم حذف الطلب #{$applicationId} بنجاح.");
    }

    public function exportCsv(Request $request, ProgramRun $run): Response
    {
        $run->loadMissing('activeFormVersion');

        $applications = $this->filteredApplicationsQuery($request, $run)
            ->orderByDesc('id')
            ->get();

        $statusLabels = [
            'under_review' => 'قيد المراجعة',
            'accepted' => 'مقبول',
            'waitlisted' => 'قائمة الانتظار',
            'rejected' => 'معتذر عنه',
            'withdrawn' => 'منسحب',
        ];

        // Collect all dynamic form questions across active and historical versions used in this run
        $questionLabels = [];
        foreach ($run->activeFormVersion?->schema_snapshot_json['questions'] ?? [] as $question) {
            if (! empty($question['question_uid'])) {
                $questionLabels[$question['question_uid']] = (string) ($question['label'] ?? $question['question_uid']);
            }
        }
        foreach ($applications as $app) {
            foreach ($app->formVersion?->schema_snapshot_json['questions'] ?? [] as $question) {
                if (! empty($question['question_uid']) && ! isset($questionLabels[$question['question_uid']])) {
                    $questionLabels[$question['question_uid']] = (string) ($question['label'] ?? $question['question_uid']);
                }
            }
            foreach (array_keys($app->answers_json ?? []) as $uid) {
                if (! isset($questionLabels[$uid])) {
                    $questionLabels[$uid] = (string) $uid;
                }
            }
        }

        $headersRow = array_map(
            fn (string $col): string => $this->sanitizeCsvCell($col),
            array_merge(
                ['الرقم', 'الاسم', 'البريد الإلكتروني', 'الهاتف', 'الحالة', 'تأكيد المقابلة', 'الحضور', 'تاريخ التقديم'],
                array_values($questionLabels),
            ),
        );

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headersRow);

        foreach ($applications as $app) {
            $snapshot = $app->applicant_snapshot_json ?? [];
            $answers = $app->answers_json ?? [];

            $baseCells = [
                $app->id,
                $app->student?->full_name ?? ($snapshot['full_name'] ?? ''),
                $app->student?->email ?? ($snapshot['email'] ?? ''),
                $app->student?->phone ?? ($snapshot['phone'] ?? ''),
                $statusLabels[$app->status] ?? $app->status,
                $app->interview_confirmed ? 'مؤكد' : 'غير مؤكد',
                $app->attendance_status === 'confirmed_present' ? 'حاضر' : 'غير مسجل',
                $app->created_at?->format('Y-m-d H:i') ?? '',
            ];

            $dynamicCells = [];
            foreach (array_keys($questionLabels) as $uid) {
                $dynamicCells[] = $answers[$uid] ?? '';
            }

            fputcsv(
                $stream,
                array_map(fn ($cell): string => $this->sanitizeCsvCell($cell), array_merge($baseCells, $dynamicCells)),
            );
        }

        rewind($stream);
        $csvContent = (string) stream_get_contents($stream);
        fclose($stream);

        $safeRunCode = preg_replace('/[^A-Za-z0-9_-]/', '-', $run->run_code) ?: 'run';

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"applications-{$safeRunCode}.csv\"",
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function filteredApplicationsQuery(Request $request, ProgramRun $run): Builder
    {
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
            $query->where(function (Builder $q) use ($search): void {
                $q->whereHas('student', function (Builder $sq) use ($search): void {
                    $sq->where('full_name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                })->orWhere('applicant_snapshot_json->full_name', 'like', $search)
                    ->orWhere('applicant_snapshot_json->email', 'like', $search);
            });
        }

        return $query;
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode('، ', array_map(
                fn ($item): string => is_scalar($item) ? (string) $item : '',
                $value,
            ));
        } elseif (is_bool($value)) {
            $value = $value ? 'نعم' : 'لا';
        } elseif ($value === null) {
            $value = '';
        } else {
            $value = (string) $value;
        }

        if ($value !== '' && preg_match('/^[\s]*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
