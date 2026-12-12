<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminBootcampOperationsController;
use App\Http\Controllers\Admin\AdminModerationController;
use App\Http\Controllers\Admin\MentorController;
use App\Http\Controllers\Admin\AdminOverviewController;
use App\Http\Controllers\Admin\AdminProgramRunController;
use App\Http\Controllers\Admin\AdminScreeningRoomController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\SaddadKnowledgeController;
use App\Http\Controllers\PublicSite\ApplicationVerificationController;
use App\Http\Controllers\PublicSite\ApplicationStatusController;
use App\Http\Controllers\PublicSite\CertificateVerificationController;
use App\Http\Controllers\PublicSite\HomeController;
use App\Http\Controllers\PublicSite\ProgramRunController;
use App\Http\Controllers\PublicSite\PublicInteractionController;
use App\Http\Controllers\PublicSite\WorkshopArchiveController;
use App\Http\Controllers\PublicSite\WorkshopAttendanceController;
use App\Http\Controllers\Student\StudentAuthController;
use App\Http\Controllers\Student\StudentPortalController;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Http\Middleware\EnsureActiveStudentUser;
use Illuminate\Support\Facades\Route;

// ──────────────────────────────────────────────────────────────────────
// Public Portal Routes
// ──────────────────────────────────────────────────────────────────────

Route::get('/', [HomeController::class, 'index'])->name('public.home');

Route::get('/programs/{programSlug}/runs/{runCode}', [ProgramRunController::class, 'show'])
    ->name('public.runs.show');

Route::post('/programs/{programSlug}/runs/{runCode}/apply', [ProgramRunController::class, 'submitApplicationDraft'])
    ->middleware('throttle:15,1')
    ->name('public.runs.apply');

Route::get('/applications/verify/{token}', [ApplicationVerificationController::class, 'verify'])
    ->name('public.applications.verify');

Route::get('/applications/status', [ApplicationStatusController::class, 'index'])
    ->name('public.applications.status');
Route::get('/applications/status/{token}', [ApplicationStatusController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('public.applications.status.token');
Route::post('/applications/status', [ApplicationStatusController::class, 'resend'])
    ->middleware('throttle:5,1')->name('public.applications.status.resend');

Route::get('/attend/{token}', [WorkshopAttendanceController::class, 'redirect'])
    ->name('public.workshops.attend');

Route::get('/verify', [CertificateVerificationController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('public.certificates.index');

Route::get('/verify/{verificationCode}', [CertificateVerificationController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('public.certificates.verify');

Route::post('/reviews/request-token', [PublicInteractionController::class, 'requestReviewToken'])
    ->middleware('throttle:5,1')
    ->name('public.reviews.request_token');

Route::post('/reviews', [PublicInteractionController::class, 'submitReview'])
    ->middleware('throttle:10,1')
    ->name('public.reviews.store');

Route::get('/workshops/archive', WorkshopArchiveController::class)->name('public.workshops.archive');
Route::view('/about', 'public.about')->name('public.about');
Route::view('/privacy', 'public.privacy')->name('public.privacy');
Route::view('/volunteer', 'public.participate', ['support' => false])->name('public.volunteer');
Route::view('/support', 'public.participate', ['support' => true])->name('public.support');

Route::post('/inquiries', [PublicInteractionController::class, 'submitInquiry'])
    ->middleware('throttle:10,1')
    ->name('public.inquiries.store');

// ──────────────────────────────────────────────────────────────────────

// ──────────────────────────────────────────────────────────────────────
// Student Portal & Activation Routes (Optional login for guests; required for enrolled bootcamp tracking)
// ──────────────────────────────────────────────────────────────────────

Route::prefix('student')->name('student.')->group(function (): void {
    Route::get('login', [StudentAuthController::class, 'showLoginForm'])->name('login');
    Route::post('login', [StudentAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
    Route::post('logout', [StudentAuthController::class, 'logout'])->name('logout');

    Route::get('activate/{token}', [StudentAuthController::class, 'showPasswordSetupForm'])->name('password.setup');
    Route::post('activate', [StudentAuthController::class, 'completePasswordSetup'])->middleware('throttle:10,1')->name('password.setup.submit');

    Route::middleware(['auth', EnsureActiveStudentUser::class])->group(function (): void {
        Route::get('dashboard', [StudentPortalController::class, 'dashboard'])->name('dashboard');
        Route::post('enrollments/{enrollment}/daily-log', [StudentPortalController::class, 'storeDailyLog'])->name('daily-log.store');
        Route::post('enrollments/{enrollment}/tasks/{task}/submit', [StudentPortalController::class, 'submitTask'])->name('tasks.submit');
    });
});

// Admin Authentication Routes
// ──────────────────────────────────────────────────────────────────────

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');
});

// ──────────────────────────────────────────────────────────────────────
// Protected Admin Dashboard Routes
// ──────────────────────────────────────────────────────────────────────

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', EnsureActiveAdminUser::class])
    ->group(function (): void {
        // Overview & Analytics
        Route::get('saddad/knowledge', [SaddadKnowledgeController::class, 'index'])->name('saddad.knowledge.index')->middleware('can:approve-knowledge-base');
        Route::post('saddad/knowledge', [SaddadKnowledgeController::class, 'store'])->name('saddad.knowledge.store')->middleware('can:approve-knowledge-base');
        Route::patch('saddad/knowledge/{item}', [SaddadKnowledgeController::class, 'update'])->name('saddad.knowledge.update')->middleware('can:approve-knowledge-base');
        Route::delete('saddad/knowledge/{item}', [SaddadKnowledgeController::class, 'destroy'])->name('saddad.knowledge.destroy')->middleware('can:approve-knowledge-base');
        Route::get('/', [AdminOverviewController::class, 'index'])->name('dashboard')->middleware('can:manage-overview');
        Route::post('metrics/recalculate', [AdminOverviewController::class, 'recalculateMetrics'])->name('metrics.recalculate')->middleware('can:manage-overview');
        Route::patch('metrics/{metric}', [AdminOverviewController::class, 'updateMetric'])->name('metrics.update')->middleware('can:manage-overview');

        // Users & Students Management
        Route::get('users', [AdminUserController::class, 'index'])->name('users.index')->middleware('can:manage-users');
        Route::post('users', [AdminUserController::class, 'store'])->name('users.store')->middleware('can:manage-users');
        Route::patch('users/{user}/toggle-active', [AdminUserController::class, 'toggleActive'])->name('users.toggle-active')->middleware('can:manage-users');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy')->middleware('can:manage-users');

        Route::patch('users/{user}/responsibilities', [AdminUserController::class, 'updateResponsibilities'])
            ->name('users.responsibilities')->middleware('can:manage-users');
        Route::get('mentoring', [MentorController::class, 'index'])->name('mentor.index')->middleware('can:mentor-dashboard');
        Route::get('mentoring/{run}', [MentorController::class, 'show'])->name('mentor.show')->middleware('can:mentor-run,run');

        // Programs & Program Runs
        Route::get('programs', [AdminProgramRunController::class, 'programsIndex'])->name('programs.index')->middleware('can:manage-programs');
        Route::post('programs', [AdminProgramRunController::class, 'programsStore'])->name('programs.store')->middleware('can:manage-programs');
        Route::delete('programs/{program}', [AdminProgramRunController::class, 'programsDestroy'])->name('programs.destroy')->middleware('can:manage-programs');

        Route::get('runs', [AdminProgramRunController::class, 'runsIndex'])->name('runs.index')->middleware('can:manage-programs');
        Route::post('runs', [AdminProgramRunController::class, 'runsStore'])->name('runs.store')->middleware('can:manage-programs');
        Route::get('runs/{run}', [AdminProgramRunController::class, 'runsShow'])->name('runs.show')->middleware('can:manage-programs');
        Route::patch('runs/{run}', [AdminProgramRunController::class, 'runsUpdate'])->name('runs.update')->middleware('can:manage-programs');
        Route::patch('runs/{run}/status', [AdminProgramRunController::class, 'updateStatus'])->name('runs.status.update')->middleware('can:manage-programs');
        Route::delete('runs/{run}', [AdminProgramRunController::class, 'runsDestroy'])->name('runs.destroy')->middleware('can:manage-programs');
        Route::post('runs/{run}/form-versions', [AdminProgramRunController::class, 'publishFormVersion'])->name('runs.form-versions.store')->middleware('can:manage-programs');
        Route::post('runs/{run}/form-versions/clone', [AdminProgramRunController::class, 'cloneFormVersion'])->name('runs.form-versions.clone')->middleware('can:manage-programs');

        // Screening Room & Admissions Actions
        Route::get('runs/{run}/applications', [AdminScreeningRoomController::class, 'index'])->name('runs.applications.index')->middleware('can:screen-applications');
        Route::get('runs/{run}/applications/export', [AdminScreeningRoomController::class, 'exportCsv'])->name('runs.applications.export')->middleware('can:screen-applications');
        Route::get('runs/{run}/screening', [AdminScreeningRoomController::class, 'index'])->name('screening.index')->middleware('can:screen-applications');
        Route::post('applications/{application}/decision', [AdminScreeningRoomController::class, 'recordDecision'])->name('applications.decision')->middleware('can:decide-applications');
        Route::delete('applications/{application}', [AdminScreeningRoomController::class, 'destroyApplication'])->name('applications.destroy')->middleware('can:decide-applications');
        Route::post('runs/{run}/bulk-reject', [AdminScreeningRoomController::class, 'bulkReject'])->name('runs.bulk-reject')->middleware('can:decide-applications');
        Route::post('runs/{run}/dispatch-notifications', [AdminScreeningRoomController::class, 'dispatchNotifications'])->name('runs.dispatch-notifications')->middleware('can:screen-applications');
        Route::post('applications/{application}/confirm-attendance', [AdminScreeningRoomController::class, 'confirmAttendance'])->name('applications.confirm-attendance')->middleware('can:screen-applications');
        Route::post('applications/{application}/issue-workshop-certificate', [AdminScreeningRoomController::class, 'issueWorkshopCertificate'])->name('applications.issue-certificate')->middleware('can:issue-workshop-certificates');
        Route::post('applications/{application}/enroll-and-activate', [AdminScreeningRoomController::class, 'enrollAndActivateBootcampStudent'])->name('applications.enroll-and-activate')->middleware('can:decide-applications');

        // Moderation: Reviews, Certificates, Inquiries
        Route::get('reviews', [AdminModerationController::class, 'reviewsIndex'])->name('reviews.index')->middleware('can:manage-reviews');
        Route::patch('reviews/{review}', [AdminModerationController::class, 'reviewsUpdate'])->name('reviews.update')->middleware('can:manage-reviews');
        Route::delete('reviews/{review}', [AdminModerationController::class, 'reviewsDestroy'])->name('reviews.destroy')->middleware('can:manage-reviews');

        Route::get('certificates', [AdminModerationController::class, 'certificatesIndex'])->name('certificates.index')->middleware('can:manage-certificates');
        Route::post('certificates/{certificate}/revoke', [AdminModerationController::class, 'certificatesRevoke'])->name('certificates.revoke')->middleware('can:revoke-certificates');
        Route::post('certificates/{certificate}/reissue', [AdminModerationController::class, 'certificatesReissue'])->name('certificates.reissue')->middleware('can:revoke-certificates');

        Route::get('inquiries', [AdminModerationController::class, 'inquiriesIndex'])->name('inquiries.index')->middleware('can:manage-inquiries');
        Route::patch('inquiries/{inquiry}', [AdminModerationController::class, 'inquiriesUpdate'])->name('inquiries.update')->middleware('can:manage-inquiries');
        Route::delete('inquiries/{inquiry}', [AdminModerationController::class, 'inquiriesDestroy'])->name('inquiries.destroy')->middleware('can:manage-inquiries');

        // Bootcamp Engine Operations
        Route::get('runs/{run}/bootcamp', [AdminBootcampOperationsController::class, 'workspace'])->name('bootcamp.workspace')->middleware('can:view-bootcamp');
        Route::post('runs/{run}/stages', [AdminBootcampOperationsController::class, 'createStage'])->name('bootcamp.stages.store')->middleware('can:manage-bootcamp-structure');
        Route::delete('stages/{stage}', [AdminBootcampOperationsController::class, 'destroyStage'])->name('bootcamp.stages.destroy')->middleware('can:manage-bootcamp-structure');
        Route::post('stages/{stage}/tasks', [AdminBootcampOperationsController::class, 'createTask'])->name('bootcamp.tasks.store')->middleware('can:manage-bootcamp-structure');
        Route::delete('tasks/{task}', [AdminBootcampOperationsController::class, 'destroyTask'])->name('bootcamp.tasks.destroy')->middleware('can:manage-bootcamp-structure');
        Route::post('stages/{stage}/sessions', [AdminBootcampOperationsController::class, 'createSession'])->name('bootcamp.sessions.store')->middleware('can:manage-bootcamp-structure');
        Route::delete('sessions/{session}', [AdminBootcampOperationsController::class, 'destroySession'])->name('bootcamp.sessions.destroy')->middleware('can:manage-bootcamp-structure');
        Route::post('sessions/{session}/attendance', [AdminBootcampOperationsController::class, 'recordSessionAttendance'])->name('bootcamp.sessions.attendance')->middleware('can:manage-bootcamp-structure');
        Route::post('enrollments/{enrollment}/stage-transition', [AdminBootcampOperationsController::class, 'transitionStage'])->name('bootcamp.enrollments.stage-transition')->middleware('can:transition-stages');
        Route::post('submissions/{submission}/review', [AdminBootcampOperationsController::class, 'reviewSubmission'])->name('bootcamp.submissions.review')->middleware('can:review-submissions,submission');
        Route::post('enrollments/{enrollment}/reverse-points/{ledger}', [AdminBootcampOperationsController::class, 'reversePoints'])->name('bootcamp.enrollments.reverse-points')->middleware('can:reverse-points');
        Route::post('enrollments/{enrollment}/peer-help', [AdminBootcampOperationsController::class, 'awardPeerHelp'])->name('bootcamp.enrollments.peer-help')->middleware('can:reverse-points');
        Route::post('enrollments/{enrollment}/grant-shield-or-leave', [AdminBootcampOperationsController::class, 'grantShieldOrLeave'])->name('bootcamp.enrollments.grant-shield')->middleware('can:grant-shields-leave');
        Route::post('enrollments/{enrollment}/backfill-log', [AdminBootcampOperationsController::class, 'backfillLog'])->name('bootcamp.enrollments.backfill-log')->middleware('can:backfill-daily-logs');
        Route::post('daily-logs/{dailyLog}/resolve-blocker', [AdminBootcampOperationsController::class, 'resolveBlocker'])->name('bootcamp.daily-logs.resolve-blocker')->middleware('can:resolve-blocker,dailyLog');
        Route::post('runs/{run}/buddy-pairs', [AdminBootcampOperationsController::class, 'createBuddyPair'])->name('bootcamp.buddy-pairs.store')->middleware('can:manage-buddies');
        Route::post('buddy-pairs/{pair}/end', [AdminBootcampOperationsController::class, 'endBuddyPair'])->name('bootcamp.buddy-pairs.end')->middleware('can:manage-buddies');
        Route::post('enrollments/{enrollment}/issue-bootcamp-certificate', [AdminBootcampOperationsController::class, 'issueBootcampCertificate'])->name('bootcamp.enrollments.issue-certificate')->middleware('can:issue-bootcamp-certificates');
        Route::post('knowledge-base/{item}/approve', [AdminBootcampOperationsController::class, 'approveKnowledgeBaseItem'])->name('bootcamp.kb.approve')->middleware('can:approve-knowledge-base');
    });
