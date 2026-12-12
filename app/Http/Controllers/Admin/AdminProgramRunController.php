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
use App\Models\KnowledgeBaseItem;
use App\Models\NotificationDelivery;
use App\Models\PointsLedger;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\TaskSubmission;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Programs\FormBuilderVersioningService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminProgramRunController extends Controller
{
    public function __construct(
        private TransactionalOutboxService $outboxService,
    ) {}

    public function programsIndex(): View
    {
        $programs = Program::withCount('runs')->orderByDesc('id')->get();

        return view('admin.programs.index', compact('programs'));
    }

    public function programsStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|in:bootcamp,workshop',
            'title' => 'required|string|max:200',
            'slug' => 'nullable|string|max:150',
            'short_description' => 'required|string',
            'full_content' => 'required|string',
            'is_published_on_catalog' => 'sometimes|boolean',
        ]);

        if (! empty($validated['slug'])) {
            $slug = Str::slug($validated['slug']);
            if ($slug === '') {
                throw ValidationException::withMessages([
                    'slug' => 'يرجى إدخال معرف رابط صالح يحتوي على أحرف إنجليزية أو أرقام.',
                ]);
            }
        } else {
            $baseSlug = Str::slug($validated['title']);
            $slug = ($baseSlug !== '' ? $baseSlug : 'program').'-'.uniqid();
        }

        if (Program::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => 'معرف الرابط (slug) مستخدم مسبقاً.',
            ]);
        }

        Program::create([
            'type' => $validated['type'],
            'title' => $validated['title'],
            'slug' => $slug,
            'short_description' => $validated['short_description'],
            'full_content' => $validated['full_content'],
            'is_published_on_catalog' => $request->boolean('is_published_on_catalog'),
            'created_by' => (int) Auth::id(),
        ]);

        return back()->with('success_message', 'تمت إضافة البرنامج التدريبي بنجاح.');
    }

    public function programsDestroy(Program $program, AuditLoggerService $auditLogger): RedirectResponse
    {
        if ($program->runs()->exists()) {
            return back()->withErrors([
                'delete_error' => 'لا يمكن حذف هذا البرنامج لوجود دفعات مرتبطة به. يرجى حذف دفعاته أو إلغاؤها أولاً.',
            ]);
        }

        $title = $program->title;

        DB::transaction(function () use ($program, $auditLogger, $title): void {
            KnowledgeBaseItem::where('program_id', $program->id)->update(['program_id' => null]);

            $auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'program.deleted',
                targetType: 'program',
                targetId: $program->id,
                oldValues: ['title' => $title, 'slug' => $program->slug],
                reason: 'Deleted program with no linked program runs',
            );

            $program->delete();
        });

        return back()->with('success_message', "تم حذف البرنامج «{$title}» بنجاح.");
    }

    public function runsIndex(): View
    {
        $runs = ProgramRun::with(['program', 'activeFormVersion'])
            ->withCount('applications')
            ->orderByDesc('id')
            ->get();

        $programs = Program::orderBy('title')->get();

        return view('admin.runs.index', compact('runs', 'programs'));
    }

    public function runsStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'program_id' => 'required|exists:programs,id',
            'run_code' => 'required|string|max:50|unique:program_runs,run_code',
            'cohort_title' => 'required|string|max:200',
            'participant_requirements' => 'nullable|string|max:1500',
            'time_commitment' => 'nullable|string|max:500',
            'status' => 'required|string|in:draft,registration_open,registration_closed,ongoing,completed,cancelled',
            'instructor_or_lead_name' => 'nullable|string|max:150',
            'registration_starts_at' => 'nullable|date',
            'registration_ends_at' => 'nullable|date|after_or_equal:registration_starts_at',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'capacity_limit' => 'nullable|integer|min:1',
            'live_meeting_url' => 'nullable|url:http,https|max:500',
            'recorded_video_url' => 'nullable|url:http,https|max:500',
        ]);

        /** @var Program $program */
        $program = Program::findOrFail($validated['program_id']);

        $run = DB::transaction(function () use ($validated, $program): ProgramRun {
            $createdRun = ProgramRun::create([
                'program_id' => $program->id,
                'program_type' => $program->type,
                'run_code' => $validated['run_code'],
                'cohort_title' => $validated['cohort_title'],
                'participant_requirements' => $validated['participant_requirements'] ?? null,
                'time_commitment' => $validated['time_commitment'] ?? null,
                'status' => $validated['status'],
                'instructor_or_lead_name' => $validated['instructor_or_lead_name'] ?? null,
                'registration_starts_at' => $validated['registration_starts_at'] ?? null,
                'registration_ends_at' => $validated['registration_ends_at'] ?? null,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'capacity_limit' => isset($validated['capacity_limit']) ? (int) $validated['capacity_limit'] : null,
                'live_meeting_url' => $validated['live_meeting_url'] ?? null,
                'recorded_video_url' => $validated['recorded_video_url'] ?? null,
            ]);

            // Optionally enqueue automation event for provisioning drive folders
            if ($createdRun->status === 'registration_open') {
                $this->outboxService->enqueueEvent(
                    eventType: 'provision_drive_folders',
                    aggregateType: 'program_run',
                    aggregateId: $createdRun->id,
                    payload: [
                        'run_code' => $createdRun->run_code,
                        'cohort_title' => $createdRun->cohort_title,
                    ],
                );
            }

            return $createdRun;
        });

        return redirect()->route('admin.runs.show', $run)->with('success_message', 'تم إنشاء الدفعة التدريبية بنجاح.');
    }

    public function runsUpdate(Request $request, ProgramRun $run): RedirectResponse
    {
        $request->mergeIfMissing($run->only(['registration_starts_at', 'registration_ends_at', 'starts_at', 'ends_at']));
        $validated = $request->validate([
            'cohort_title' => 'required|string|max:200',
            'participant_requirements' => 'nullable|string|max:1500',
            'time_commitment' => 'nullable|string|max:500',
            'instructor_or_lead_name' => 'nullable|string|max:150',
            'registration_starts_at' => 'nullable|date',
            'registration_ends_at' => 'nullable|date|after_or_equal:registration_starts_at',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'capacity_limit' => 'nullable|integer|min:1',
            'live_meeting_url' => 'nullable|url:http,https|max:500',
            'recorded_video_url' => 'nullable|url:http,https|max:500',
        ], [
            'registration_ends_at.after_or_equal' => 'يجب أن يكون إغلاق التسجيل بعد موعد فتحه أو مساوياً له.',
            'ends_at.after_or_equal' => 'يجب أن تكون نهاية الدفعة بعد بدايتها أو مساوية لها.',
            '*.date' => 'يرجى إدخال تاريخ ووقت صالحين.',
        ]);
        $run->update($validated);

        return back()->with('success_message', 'تم تحديث بيانات الدفعة ومواعيدها مع الاحتفاظ بالطلبات الحالية.');
    }

    public function runsShow(ProgramRun $run): View
    {
        $run->loadMissing(['program', 'activeFormVersion']);

        // Funnel Metrics
        $applicationsCount = Application::where('program_run_id', $run->id)->count();
        $acceptedCount = Application::where('program_run_id', $run->id)->where('status', 'accepted')->count();
        $waitlistedCount = Application::where('program_run_id', $run->id)->where('status', 'waitlisted')->count();
        $rejectedCount = Application::where('program_run_id', $run->id)->where('status', 'rejected')->count();
        $confirmedPresentCount = Application::where('program_run_id', $run->id)->where('attendance_status', 'confirmed_present')->count();
        $joinedTelegramCount = Application::where('program_run_id', $run->id)->whereNotNull('joined_telegram_group_at')->count();

        $funnel = [
            'page_views_total' => $run->page_views_total,
            'form_starts_total' => $run->form_starts_total,
            'applications_count' => $applicationsCount,
            'accepted_count' => $acceptedCount,
            'waitlisted_count' => $waitlistedCount,
            'rejected_count' => $rejectedCount,
            'confirmed_present_count' => $confirmedPresentCount,
            'joined_telegram_count' => $joinedTelegramCount,
        ];

        // Traffic sources breakdown
        $trafficSources = Application::where('program_run_id', $run->id)
            ->select('traffic_source', DB::raw('COUNT(*) as count'))
            ->groupBy('traffic_source')
            ->orderByDesc('count')
            ->get();

        // Form versions history
        $formVersions = ProgramFormVersion::with('creator')
            ->where('program_run_id', $run->id)
            ->orderByDesc('version_number')
            ->get();

        // Other runs with active form versions for cloning
        $availableSourceRuns = ProgramRun::with('program')
            ->where('id', '!=', $run->id)
            ->whereNotNull('active_form_version_id')
            ->orderByDesc('id')
            ->get();

        return view('admin.runs.show', compact('run', 'funnel', 'trafficSources', 'formVersions', 'availableSourceRuns'));
    }

    public function publishFormVersion(
        Request $request,
        ProgramRun $run,
        FormBuilderVersioningService $service,
    ): RedirectResponse {
        $questionsInput = $request->input('questions') ?? $request->input('questions_json');

        if (is_string($questionsInput)) {
            $questionsInput = json_decode($questionsInput, true);
        }

        if (! is_array($questionsInput)) {
            return back()->withErrors(['questions' => 'صيغة حقول النموذج غير صالحة.']);
        }

        try {
            $formVersion = $service->publishNewVersion(
                run: $run,
                questions: $questionsInput,
                actorUserId: (int) Auth::id(),
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['questions' => $e->getMessage()]);
        }

        return back()->with('success_message', "تم نشر الإصدار رقم {$formVersion->version_number} من النموذج بنجاح وتعيينه كإصدار نشط.");
    }

    public function cloneFormVersion(
        Request $request,
        ProgramRun $run,
        FormBuilderVersioningService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'source_run_id' => 'required|exists:program_runs,id',
        ]);

        /** @var ProgramRun $sourceRun */
        $sourceRun = ProgramRun::findOrFail($validated['source_run_id']);

        try {
            $formVersion = $service->cloneFormFromRun(
                targetRun: $run,
                sourceRun: $sourceRun,
                actorUserId: (int) Auth::id(),
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['clone_error' => $e->getMessage()]);
        }

        return back()->with('success_message', "تم استنساخ نموذج التقديم بنجاح ونشر الإصدار رقم {$formVersion->version_number}.");
    }

    public function updateStatus(Request $request, ProgramRun $run): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:draft,registration_open,registration_closed,ongoing,completed,cancelled',
        ]);

        $oldStatus = $run->status;
        $newStatus = $validated['status'];

        DB::transaction(function () use ($run, $oldStatus, $newStatus): void {
            $run->update(['status' => $newStatus]);

            if ($newStatus === 'registration_open' && $oldStatus !== 'registration_open') {
                $this->outboxService->enqueueEvent(
                    eventType: 'provision_drive_folders',
                    aggregateType: 'program_run',
                    aggregateId: $run->id,
                    payload: [
                        'run_code' => $run->run_code,
                        'cohort_title' => $run->cohort_title,
                    ],
                );
            }
        });

        return back()->with('success_message', "تم تحديث حالة الدفعة بنجاح إلى: {$newStatus}.");
    }

    public function runsDestroy(ProgramRun $run, AuditLoggerService $auditLogger): RedirectResponse
    {
        if (Certificate::where('program_run_id', $run->id)->exists()) {
            return back()->withErrors([
                'delete_error' => 'لا يمكن حذف هذه الدفعة لوجود شهادات صادرة مرتبطة بها. لحماية روابط التحقق، يُنصح بتغيير حالتها إلى «ملغاة» بدلاً من الحذف.',
            ]);
        }

        $cohortTitle = $run->cohort_title;

        DB::transaction(function () use ($run, $auditLogger, $cohortTitle): void {
            $appIds = Application::where('program_run_id', $run->id)->pluck('id');
            $draftIds = ApplicationDraft::where('program_run_id', $run->id)->pluck('id');

            // Clean up bootcamp structure & enrollment dependents first (respecting restrictOnDelete FKs)
            ActiveBuddyMembership::where('program_run_id', $run->id)->delete();
            BuddyPair::where('program_run_id', $run->id)->delete();
            EnrollmentShieldLog::where('program_run_id', $run->id)->delete();
            DailyLog::where('program_run_id', $run->id)->delete();
            PointsLedger::where('program_run_id', $run->id)->delete();
            TaskSubmission::where('program_run_id', $run->id)->delete();
            SessionAttendance::where('program_run_id', $run->id)->delete();
            EnrollmentStageProgress::where('program_run_id', $run->id)->delete();
            BootcampEnrollment::where('program_run_id', $run->id)->delete();
            StageTask::where('program_run_id', $run->id)->delete();
            StageSession::where('program_run_id', $run->id)->delete();
            BootcampStage::where('program_run_id', $run->id)->delete();

            // Clean up reviews, tokens, notification references, applications, drafts, form versions
            if ($appIds->isNotEmpty()) {
                Review::whereIn('application_id', $appIds)->delete();
                AccessToken::whereIn('application_id', $appIds)->delete();
                NotificationDelivery::whereIn('application_id', $appIds)->update(['application_id' => null]);
            }
            Review::where('program_run_id', $run->id)->update(['program_run_id' => null]);

            if ($draftIds->isNotEmpty()) {
                AccessToken::whereIn('draft_id', $draftIds)->delete();
                NotificationDelivery::whereIn('draft_id', $draftIds)->update(['draft_id' => null]);
            }

            Application::where('program_run_id', $run->id)->delete();
            ApplicationDraft::where('program_run_id', $run->id)->delete();

            $run->update(['active_form_version_id' => null]);
            ProgramFormVersion::where('program_run_id', $run->id)->delete();
            KnowledgeBaseItem::where('program_run_id', $run->id)->update(['program_run_id' => null]);

            $auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'program_run.deleted',
                targetType: 'program_run',
                targetId: $run->id,
                oldValues: ['run_code' => $run->run_code, 'cohort_title' => $cohortTitle],
                reason: 'Safe deletion of program run without certificates',
            );

            $run->delete();
        });

        return redirect()->route('admin.runs.index')->with('success_message', "تم حذف الدفعة «{$cohortTitle}» وتوابعها بنجاح.");
    }
}
