<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\Certificate;
use App\Models\StageTask;
use App\Models\Student;
use App\Services\Bootcamp\DailyLogAndStreakService;
use App\Services\Bootcamp\TaskSubmissionReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class StudentPortalController extends Controller
{
    public function __construct(
        private readonly DailyLogAndStreakService $streakService,
        private readonly TaskSubmissionReviewService $submissionReviewService,
    ) {}

    public function dashboard(): View
    {
        $student = $this->resolveCurrentStudent();

        $applications = collect();
        $enrollments = collect();
        $certificates = collect();
        $buddyInfoByEnrollment = [];

        if ($student) {
            $applications = Application::with(['programRun.program'])
                ->where('student_id', $student->id)
                ->latest()
                ->get();

            $applicationIds = $applications->pluck('id');

            $enrollments = BootcampEnrollment::with([
                'programRun.program',
                'programRun.stages' => fn ($q) => $q->orderBy('stage_number'),
                'stageProgresses',
                'activeBuddyMembership.buddyPair.lowEnrollment.application.student',
                'activeBuddyMembership.buddyPair.highEnrollment.application.student',
                'currentStage.tasks' => fn ($q) => $q->orderBy('id'),
                'currentStage.sessions' => fn ($q) => $q->orderBy('scheduled_at')->orderBy('id'),
                'dailyLogs' => fn ($q) => $q->latest('log_date')->limit(7),
                'submissions' => fn ($q) => $q->latest('id'),
            ])
                ->whereIn('application_id', $applicationIds)
                ->latest()
                ->get();

            foreach ($enrollments as $enrollment) {
                $pair = $enrollment->activeBuddyMembership?->buddyPair;
                if ($pair !== null && $pair->status === 'active') {
                    $partnerEnrollment = (int) $pair->enrollment_low_id === (int) $enrollment->id
                        ? $pair->highEnrollment
                        : $pair->lowEnrollment;
                    $partnerStudent = $partnerEnrollment?->application?->student;
                    if ($partnerStudent !== null) {
                        $buddyInfoByEnrollment[$enrollment->id] = [
                            'name' => $partnerStudent->full_name,
                            'shared_streak_days' => (int) $pair->shared_streak_days,
                        ];
                    }
                }
            }

            $certificates = Certificate::with('programRun.program')
                ->where('student_id', $student->id)
                ->where('status', 'active')
                ->latest('issued_at')
                ->get();
        }

        return view('student.dashboard', [
            'user' => Auth::user(),
            'student' => $student,
            'applications' => $applications,
            'enrollments' => $enrollments,
            'certificates' => $certificates,
            'buddyInfoByEnrollment' => $buddyInfoByEnrollment,
        ]);
    }

    public function storeDailyLog(Request $request, BootcampEnrollment $enrollment): RedirectResponse
    {
        $student = $this->resolveCurrentStudent();
        $enrollment->loadMissing('application');

        abort_unless($student && $enrollment->application?->student_id === $student->id, 403);

        $validated = $request->validate([
            'hours_studied' => ['required', 'numeric', 'min:0.25', 'max:24'],
            'accomplishment_summary' => ['required', 'string', 'min:5', 'max:2000'],
            'has_blocker' => ['sometimes', 'boolean'],
            'blocker_details' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->streakService->submitDailyLog(
                enrollment: $enrollment,
                hoursStudied: (float) $validated['hours_studied'],
                summary: $validated['accomplishment_summary'],
                hasBlocker: (bool) ($validated['has_blocker'] ?? false),
                blockerDetails: $validated['blocker_details'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors([
                'daily_log' => 'تعذر تسجيل الإنجاز اليومي؛ لا يمكن تسجيل الإنجاز لحالة القيد الحالية.',
            ]);
        }

        return back()->with('success_message', 'تم تسجيل إنجازك اليومي وتحديث سلسلة الالتزام بنجاح!');
    }

    public function submitTask(
        Request $request,
        BootcampEnrollment $enrollment,
        StageTask $task,
    ): RedirectResponse {
        $student = $this->resolveCurrentStudent();
        $enrollment->loadMissing('application');

        abort_unless($student && $enrollment->application?->student_id === $student->id, 403);

        $validated = $request->validate([
            'github_repo_url' => ['required', 'url:http,https', 'max:500'],
            'commit_sha' => ['nullable', 'string', 'max:64'],
            'explanation_text' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        try {
            $this->submissionReviewService->submitTaskSolution(
                enrollment: $enrollment,
                task: $task,
                githubRepoUrl: $validated['github_repo_url'],
                commitSha: $validated['commit_sha'] ?? null,
                explanationText: $validated['explanation_text'],
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors([
                'task_submission' => 'تعذر تسليم حل المهمة؛ تحقق من حالة القيد وملاءمة المهمة للدفعة الحالية.',
            ]);
        }

        return back()->with('success_message', 'تم إرسال حل المهمة بنجاح وهو الآن قيد المراجعة.');
    }

    private function resolveCurrentStudent(): ?Student
    {
        $user = Auth::user();
        if (! $user->isStudent()) {
            return null;
        }

        $student = $user->student()->first();
        if ($student !== null) {
            return $student;
        }

        // Match legacy student records only when no account has claimed them.
        $student = Student::whereNull('user_id')
            ->where('email_normalized', $user->email_normalized)
            ->first();

        if ($student === null) {
            return null;
        }

        Student::whereKey($student->id)->whereNull('user_id')->update(['user_id' => $user->id]);
        $student->refresh();

        return $student->user_id === $user->id ? $student : null;
    }
}
