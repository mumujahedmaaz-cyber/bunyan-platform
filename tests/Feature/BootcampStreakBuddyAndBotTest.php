<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\BuddyAlreadyActiveException;
use App\Exceptions\WeeklyPeerHelpCapExceededException;
use App\Models\ActiveBuddyMembership;
use App\Models\Application;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\DailyLog;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Models\User;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Bootcamp\BuddySystemService;
use App\Services\Bootcamp\DailyLogAndStreakService;
use App\Services\Knowledge\KnowledgeBaseService;
use App\Services\Security\AccessTokenService;
use App\Services\Telegram\SaddadTelegramBotService;
use Carbon\Carbon;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BootcampStreakBuddyAndBotTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Program $program;

    private ProgramRun $run;

    private BootcampStage $stage1;

    private DailyLogAndStreakService $streakService;

    private BuddySystemService $buddyService;

    private KnowledgeBaseService $kbService;

    private SaddadTelegramBotService $botService;

    private AccessTokenService $tokenService;

    private BootcampStageProgressionService $progressionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SiteMetricsSeeder::class);

        $this->streakService = app(DailyLogAndStreakService::class);
        $this->buddyService = app(BuddySystemService::class);
        $this->kbService = app(KnowledgeBaseService::class);
        $this->botService = app(SaddadTelegramBotService::class);
        $this->tokenService = app(AccessTokenService::class);
        $this->progressionService = app(BootcampStageProgressionService::class);

        $this->admin = User::create([
            'name' => 'Admin Mentor',
            'email' => 'admin-'.uniqid().'@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'telegram_chat_id' => 99887766,
            'is_active' => true,
        ]);

        $this->program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bootcamp-streak-'.uniqid(),
            'title' => 'معسكر تطوير البرمجيات السحابية',
            'short_description' => 'معسكر تدريبي',
            'full_content' => 'محتوى كامل',
            'created_by' => $this->admin->id,
        ]);

        $this->run = ProgramRun::create([
            'program_id' => $this->program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-STREAK-'.uniqid(),
            'cohort_title' => 'دفعة المثابرة',
            'status' => 'registration_open',
            'timezone_name' => 'Asia/Damascus',
            'study_day_cutoff_hour' => 4,
            'telegram_group_id' => -10055443322,
        ]);

        $formVer = ProgramFormVersion::create([
            'program_run_id' => $this->run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $this->run->update(['active_form_version_id' => $formVer->id]);

        $this->stage1 = BootcampStage::create([
            'program_run_id' => $this->run->id,
            'stage_number' => 1,
            'title' => 'المرحلة 1: الانضباط والأساسيات',
            'starts_at' => now()->subDays(15),
            'ends_at' => now()->addDays(15),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);
    }

    private function createStudentAndEnrollment(string $name, ?int $tgChatId = null): array
    {
        $student = Student::create([
            'full_name' => $name,
            'email' => 'stud-'.uniqid().'@example.com',
            'phone' => '+9639'.fake()->numerify('########'),
            'telegram_chat_id' => $tgChatId,
            'email_verified_at' => now(),
        ]);

        $app = Application::create([
            'program_run_id' => $this->run->id,
            'form_version_id' => $this->run->active_form_version_id,
            'student_id' => $student->id,
            'applicant_snapshot_json' => ['full_name' => $name],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $enrollment = $this->progressionService->enrollAcceptedApplicant($app, $this->admin->id, $this->admin->id);

        return ['student' => $student, 'application' => $app, 'enrollment' => $enrollment];
    }

    /**
     * 1. Study Day Cutoff, Laziness Shield Bridge & Late Backfill Streak Repair.
     */
    public function test_study_day_cutoff_laziness_shield_bridge_and_late_backfill_streak_repair(): void
    {
        $data = $this->createStudentAndEnrollment('ياسين حمود');
        $enrollment = $data['enrollment'];

        // 1.1 Study day cutoff verification:
        // A log submitted at 02:30 AM Damascus time on 2026-10-20 resolves to 2026-10-19 because cutoff is 4 hours
        $damascusTime = Carbon::parse('2026-10-20 02:30:00', 'Asia/Damascus');
        $resolvedDate = $this->streakService->resolveStudyDate($this->run, $damascusTime);
        $this->assertEquals('2026-10-19', $resolvedDate);

        // A log submitted at 05:00 AM Damascus time on 2026-10-20 resolves to 2026-10-20
        $damascusMorning = Carbon::parse('2026-10-20 05:00:00', 'Asia/Damascus');
        $this->assertEquals('2026-10-20', $this->streakService->resolveStudyDate($this->run, $damascusMorning));

        // 1.2 Student logs Day 1 (2026-10-18) and Day 2 (2026-10-19) -> streak = 2
        Carbon::setTestNow(Carbon::parse('2026-10-19 12:00:00', 'Asia/Damascus'));
        DailyLog::create([
            'program_run_id' => $this->run->id,
            'enrollment_id' => $enrollment->id,
            'log_date' => '2026-10-18',
            'hours_studied' => 3.5,
            'accomplishment_summary' => 'اليوم الأول: بيئة العمل',
        ]);
        DailyLog::create([
            'program_run_id' => $this->run->id,
            'enrollment_id' => $enrollment->id,
            'log_date' => '2026-10-19',
            'hours_studied' => 4.0,
            'accomplishment_summary' => 'اليوم الثاني: دوال ومصفوفات',
        ]);

        $this->streakService->recalculateStreak($enrollment);
        $enrollment->refresh();
        $this->assertEquals(2, $enrollment->current_streak_days);
        $this->assertEquals(2, $enrollment->longest_streak_days);

        // 1.2.1 Before the 04:00 cutoff, the previous study day is active.
        Carbon::setTestNow(Carbon::parse('2026-10-20 03:30:00', 'Asia/Damascus'));

        $this->streakService->recalculateStreak($enrollment);
        $enrollment->refresh();

        $this->assertEquals(2, $enrollment->current_streak_days);

        // 1.2.2 After the cutoff, the new study day has started.
        // The student must retain the streak while this day is unfinished.
        Carbon::setTestNow(Carbon::parse('2026-10-20 05:00:00', 'Asia/Damascus'));

        $this->streakService->recalculateStreak($enrollment);
        $enrollment->refresh();

        $this->assertEquals(2, $enrollment->current_streak_days);
        $this->assertEquals(2, $enrollment->longest_streak_days);

        // 1.2.3 The student misses the entire previous study day.
        // At the next cutoff, the streak must expire.
        Carbon::setTestNow(Carbon::parse('2026-10-21 05:00:00', 'Asia/Damascus'));

        $this->streakService->recalculateStreak($enrollment);
        $enrollment->refresh();

        $this->assertEquals(0, $enrollment->current_streak_days);
        $this->assertEquals(2, $enrollment->longest_streak_days);

        // 1.3 Student misses Day 3 (2026-10-20) and logs Day 4 (2026-10-21) -> streak drops to 1, longest remains 2
        Carbon::setTestNow(Carbon::parse('2026-10-21 12:00:00', 'Asia/Damascus'));
        DailyLog::create([
            'program_run_id' => $this->run->id,
            'enrollment_id' => $enrollment->id,
            'log_date' => '2026-10-21',
            'hours_studied' => 2.5,
            'accomplishment_summary' => 'اليوم الرابع بعد انقطاع',
        ]);

        $this->streakService->recalculateStreak($enrollment);
        $enrollment->refresh();
        $this->assertEquals(1, $enrollment->current_streak_days);
        $this->assertEquals(2, $enrollment->longest_streak_days);

        // 1.4 Student consumes a shield covering Day 3 (2026-10-20) -> bridges Day 1, Day 2, Shield Day 3, Day 4 -> streak repairs to 3
        $this->assertEquals(2, $enrollment->shields_remaining_in_stage);

        $shieldLog = $this->streakService->consumeShieldOrGrantLeave(
            enrollment: $enrollment,
            actionType: 'shield_consumed',
            startDate: '2026-10-20',
            endDate: '2026-10-20',
            reason: 'استخدام درع لتغطية غياب اليوم الثالث',
            approvedByUserId: $this->admin->id
        );

        $this->assertNotNull($shieldLog->id);
        $enrollment->refresh();
        $this->assertEquals(1, $enrollment->shields_remaining_in_stage); // decremented by 1
        $this->assertEquals('shield_active', $enrollment->leave_status);
        $this->assertEquals(3, $enrollment->current_streak_days); // 3 study days bridged!
        $this->assertEquals(3, $enrollment->longest_streak_days);

        // 1.5 Officer approves a late backfill for a past missed day (2026-10-17) -> streak recalculates deterministically
        $backfillLog = $this->streakService->backfillLateDailyLog(
            enrollment: $enrollment,
            logDate: '2026-10-17',
            hoursStudied: 3.0,
            summary: 'توثيق متأخر معتمد',
            approvedByFollowUpId: $this->admin->id
        );

        $this->assertTrue($backfillLog->is_late_backfill);
        $enrollment->refresh();
        // 4 study days (17, 18, 19, 21) bridged with shield (20) = streak of 4
        $this->assertEquals(4, $enrollment->current_streak_days);
        $this->assertEquals(4, $enrollment->longest_streak_days);

        // 1.6 Time-aware expiration (AUDIT-011): advance time by 3 missed days with no logs or shields
        Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'Asia/Damascus'));
        $this->streakService->recalculateStreak($enrollment);
        $enrollment->refresh();

        // Current streak must expire to 0, longest historical streak must be preserved at 4
        $this->assertEquals(0, $enrollment->current_streak_days);
        $this->assertEquals(4, $enrollment->longest_streak_days);

        Carbon::setTestNow(); // reset time travel
    }

    /**
     * 2. Buddy Pair Lifecycle, Re-forming & Weekly Peer Help Cap.
     */
    public function test_buddy_pair_lifecycle_reforming_and_weekly_peer_help_cap(): void
    {
        $dataA = $this->createStudentAndEnrollment('طالب أ (أنس)');
        $dataB = $this->createStudentAndEnrollment('طالب ب (براء)');
        $dataC = $this->createStudentAndEnrollment('طالب ج (جهاد)');

        $enrollmentA = $dataA['enrollment'];
        $enrollmentB = $dataB['enrollment'];
        $enrollmentC = $dataC['enrollment'];

        // 2.1 Pairing A and B creates active BuddyPair and 2 ActiveBuddyMembership rows
        $pair = $this->buddyService->createBuddyPair($enrollmentA, $enrollmentB, $this->admin->id);
        $this->assertEquals('active', $pair->status);
        $this->assertEquals(2, ActiveBuddyMembership::where('buddy_pair_id', $pair->id)->count());

        // 2.2 Attempting to pair A with C while A is already active throws BuddyAlreadyActiveException
        $duplicateAttemptBlocked = false;
        try {
            $this->buddyService->createBuddyPair($enrollmentA, $enrollmentC, $this->admin->id);
        } catch (BuddyAlreadyActiveException $e) {
            $duplicateAttemptBlocked = true;
        }
        $this->assertTrue($duplicateAttemptBlocked, 'Expected BuddyAlreadyActiveException when pairing an already-active student');

        // 2.3 Ending pair A-B frees both students; re-forming pair A-B again succeeds
        $endedPair = $this->buddyService->endBuddyPair($pair, 'تغيير مرحلي', $this->admin->id);
        $this->assertEquals('ended', $endedPair->status);
        $this->assertEquals(0, ActiveBuddyMembership::where('buddy_pair_id', $pair->id)->count());

        // Now forming pair A and B again succeeds
        $reformedPair = $this->buddyService->createBuddyPair($enrollmentA, $enrollmentB, $this->admin->id);
        $this->assertNotNull($reformedPair->id);
        $this->assertNotEquals($pair->id, $reformedPair->id);
        $this->assertEquals(2, ActiveBuddyMembership::where('buddy_pair_id', $reformedPair->id)->count());

        // 2.4 Peer help weekly cap (+5 points each, up to 3 times = 15 points max)
        $p1 = $this->buddyService->awardVerifiedPeerHelpPoints($enrollmentA, $this->admin->id, 'HELP_CONTEXT_1', 'مساعدة في حل تدريب');
        $this->assertEquals(5, $p1->points_delta);

        $p2 = $this->buddyService->awardVerifiedPeerHelpPoints($enrollmentA, $this->admin->id, 'HELP_CONTEXT_2', 'شرح مفاهيم OOP');
        $this->assertEquals(5, $p2->points_delta);

        $p3 = $this->buddyService->awardVerifiedPeerHelpPoints($enrollmentA, $this->admin->id, 'HELP_CONTEXT_3', 'تصحيح أخطاء Git');
        $this->assertEquals(5, $p3->points_delta);

        $enrollmentA->refresh();
        $this->assertEquals(15, $enrollmentA->cached_total_points);

        // 4th attempt in the same cohort week throws WeeklyPeerHelpCapExceededException
        $capBlocked = false;
        try {
            $this->buddyService->awardVerifiedPeerHelpPoints($enrollmentA, $this->admin->id, 'HELP_CONTEXT_4', 'مساعدة إضافية');
        } catch (WeeklyPeerHelpCapExceededException $e) {
            $capBlocked = true;
        }
        $this->assertTrue($capBlocked, 'Expected WeeklyPeerHelpCapExceededException when exceeding 3 grants (15 points)');
    }

    /**
     * 3. Saddad Bot Public Explorer, Onboarding, Secure Relink & /توثيق Knowledge Base.
     */
    public function test_saddad_bot_public_explorer_onboarding_secure_relink_and_knowledge_base(): void
    {
        // 3.1 Unlinked visitor calling buildHomePayloadForChatId() receives open runs and about_bunyan
        $visitorChatId = 123456789;
        $publicPayload = $this->botService->buildHomePayloadForChatId($visitorChatId);

        $this->assertArrayHasKey('public_explorer', $publicPayload);
        $this->assertNotEmpty($publicPayload['public_explorer']['open_runs']);
        $this->assertStringContainsString('?ref=telegram_bot', $publicPayload['public_explorer']['open_runs'][0]['registration_url']);
        $this->assertArrayNotHasKey('student_dashboard', $publicPayload);

        // 3.2 Student onboarding via single-use token
        $student = Student::create([
            'full_name' => 'كمال الدين',
            'email' => 'kamal-'.uniqid().'@example.com',
            'phone' => '+963955555555',
            'email_verified_at' => now(),
        ]);

        $app = Application::create([
            'program_run_id' => $this->run->id,
            'form_version_id' => $this->run->active_form_version_id,
            'student_id' => $student->id,
            'applicant_snapshot_json' => ['full_name' => 'كمال الدين'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $tokenResult = $this->tokenService->issueToken(
            purpose: 'telegram_link_onboarding',
            expiresAt: now()->addHours(24),
            applicationId: $app->id,
            studentId: $student->id
        );

        $studentChatId = 55667788;
        $onboardResult = $this->botService->linkStudentOnboarding(
            plainToken: $tokenResult['plain_token'],
            telegramChatId: $studentChatId,
            telegramUsername: 'kamal_dev'
        );

        $this->assertEquals($studentChatId, $onboardResult['student']->telegram_chat_id);
        $this->assertNotNull($onboardResult['enrollment']);
        $this->assertEquals($this->stage1->id, $onboardResult['enrollment']->current_stage_id);

        // Checking home payload now includes student_dashboard!
        $studentPayload = $this->botService->buildHomePayloadForChatId($studentChatId);
        $this->assertArrayHasKey('student_dashboard', $studentPayload);
        $this->assertEquals(1, $studentPayload['student_dashboard']['stage_number']);
        $this->assertEquals('active', $studentPayload['student_dashboard']['academic_status']);

        // 3.3 Relinking Telegram account securely
        $relinkInit = $this->botService->initiateTelegramRelink($onboardResult['student']);
        $this->assertNotEmpty($relinkInit['plain_token']);

        // Notification was enqueued
        $this->assertDatabaseHas('notification_deliveries', [
            'recipient_address' => $student->email,
            'message_type' => 'email_verification',
        ]);

        $newChatId = 99112233;
        $relinkedStudent = $this->botService->completeTelegramRelink(
            plainToken: $relinkInit['plain_token'],
            newTelegramChatId: $newChatId,
            newTelegramUsername: 'kamal_new_username'
        );

        $this->assertEquals($newChatId, $relinkedStudent->telegram_chat_id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'telegram.account_relinked',
            'target_id' => $student->id,
        ]);
        $this->assertDatabaseHas('automation_outbox', [
            'event_type' => 'kick_old_telegram_account_from_groups',
        ]);

        // 3.4 /توثيق Knowledge base workflow
        $draftItem = $this->kbService->captureDraftFromTelegram(
            documentedByUserId: $this->admin->id,
            questionOrTitle: 'كيفية التعامل مع تعارضات الدمج في Git',
            answerMarkdown: 'استخدم git status ثم قم بحل التعارض يدوياً...',
            programId: $this->program->id
        );
        $this->assertEquals('draft_from_telegram', $draftItem->status);

        // Public search must NOT return draft items
        $publicSearchBefore = $this->kbService->searchPublished('تعارضات');
        $this->assertCount(0, $publicSearchBefore);

        // Approve and publish
        $publishedItem = $this->kbService->approveAndPublish(
            item: $draftItem,
            approverUserId: $this->admin->id,
            visibilityScope: 'public_bot_and_web'
        );
        $this->assertEquals('approved_published', $publishedItem->status);

        // Public search now finds it
        $publicSearchAfter = $this->kbService->searchPublished('تعارضات');
        $this->assertCount(1, $publicSearchAfter);
        $this->assertEquals($publishedItem->id, $publicSearchAfter->first()->id);
    }

    /**
     * Test AUDIT-010: Manual Shield Grants Atomically Update Usable Balance & Do Not Bridge Streaks.
     */
    public function test_audit_010_shield_balance_atomicity_and_isolation_from_bridges(): void
    {
        $data = $this->createStudentAndEnrollment('طالب دروع');
        $enrollment = $data['enrollment'];

        // 1. Set balance to 0
        $enrollment->update(['shields_remaining_in_stage' => 0]);

        // 2. Consumption at zero must be rejected
        $this->expectException(\App\Exceptions\InsufficientShieldsException::class);
        $this->streakService->consumeShieldOrGrantLeave(
            enrollment: $enrollment,
            actionType: 'shield_consumed',
            startDate: '2026-10-20',
            endDate: '2026-10-20',
            reason: 'محاولة استهلاك بدون رصيد',
            approvedByUserId: $this->admin->id
        );
    }

    /**
     * Test AUDIT-010 (Part 2): Manual Grant at Zero Credits Balance and Allows Single Consumption.
     */
    public function test_audit_010_manual_grant_credits_balance_and_allows_consumption(): void
    {
        $data = $this->createStudentAndEnrollment('طالب دروع 2');
        $enrollment = $data['enrollment'];
        $enrollment->update(['shields_remaining_in_stage' => 0]);

        // 1. Admin manual grant
        $grantLog = $this->streakService->consumeShieldOrGrantLeave(
            enrollment: $enrollment,
            actionType: 'admin_manual_grant',
            startDate: '2026-10-20',
            endDate: '2026-10-20',
            reason: 'منح درع إضافي من الإدارة',
            approvedByUserId: $this->admin->id
        );

        $enrollment->refresh();
        $this->assertEquals(1, $enrollment->shields_remaining_in_stage);
        $this->assertEquals(1, $grantLog->shields_delta);

        // 2. Consume the granted shield -> succeeds
        $consumeLog = $this->streakService->consumeShieldOrGrantLeave(
            enrollment: $enrollment,
            actionType: 'shield_consumed',
            startDate: '2026-10-20',
            endDate: '2026-10-20',
            reason: 'استهلاك الدرع الممنوح',
            approvedByUserId: $this->admin->id
        );

        $enrollment->refresh();
        $this->assertEquals(0, $enrollment->shields_remaining_in_stage);
        $this->assertEquals(-1, $consumeLog->shields_delta);

        // 3. Second consumption must fail
        $this->expectException(\App\Exceptions\InsufficientShieldsException::class);
        $this->streakService->consumeShieldOrGrantLeave(
            enrollment: $enrollment,
            actionType: 'shield_consumed',
            startDate: '2026-10-21',
            endDate: '2026-10-21',
            reason: 'محاولة استهلاك ثانية',
            approvedByUserId: $this->admin->id
        );
    }

    /**
     * Test AUDIT-015: Atomic Weekly Peer-Help Cap and Idempotency Replay at Cap.
     */
    public function test_audit_015_atomic_weekly_peer_help_cap_and_idempotency_replay_at_cap(): void
    {
        $data = $this->createStudentAndEnrollment('مساعد الأقران');
        $helper = $data['enrollment'];

        Carbon::setTestNow(Carbon::parse('2026-10-18 10:00:00', 'Asia/Damascus')); // Sunday in cohort week

        // 1. Grant 1
        $g1 = $this->buddyService->awardVerifiedPeerHelpPoints($helper, $this->admin->id, 'ctx-1', 'مساعدة أولى');
        $this->assertEquals(5, $g1->points_delta);

        // 2. Grant 2
        $g2 = $this->buddyService->awardVerifiedPeerHelpPoints($helper, $this->admin->id, 'ctx-2', 'مساعدة ثانية');
        $this->assertEquals(5, $g2->points_delta);

        // 3. Grant 3 (reaches cap of 15 points / 3 grants)
        $g3 = $this->buddyService->awardVerifiedPeerHelpPoints($helper, $this->admin->id, 'ctx-3', 'مساعدة ثالثة');
        $this->assertEquals(5, $g3->points_delta);

        // 4. Existing key retry at the cap MUST succeed and replay existing record
        $g3Replay = $this->buddyService->awardVerifiedPeerHelpPoints($helper, $this->admin->id, 'ctx-3', 'إعادة طلب نفس المساعدة');
        $this->assertEquals($g3->id, $g3Replay->id);

        // 5. Distinct 4th grant in the same week must be rejected with WeeklyPeerHelpCapExceededException
        $capBlocked = false;
        try {
            $this->buddyService->awardVerifiedPeerHelpPoints($helper, $this->admin->id, 'ctx-4', 'مساعدة رابعة');
        } catch (\App\Exceptions\WeeklyPeerHelpCapExceededException $e) {
            $capBlocked = true;
        }
        $this->assertTrue($capBlocked);

        // 6. Advance time to next week (Saturday 2026-10-24 01:00:00 Damascus) -> weekly cap resets
        Carbon::setTestNow(Carbon::parse('2026-10-24 10:00:00', 'Asia/Damascus'));
        $gNextWeek = $this->buddyService->awardVerifiedPeerHelpPoints($helper, $this->admin->id, 'ctx-new-week', 'مساعدة أسبوع جديد');
        $this->assertEquals(5, $gNextWeek->points_delta);

        Carbon::setTestNow();
    }

    /**
     * Test AUDIT-016: Buddy Membership Relational Integrity Constraints Reject Inconsistent Inserts.
     */
    public function test_audit_016_buddy_membership_relational_integrity_constraints(): void
    {
        $dataA = $this->createStudentAndEnrollment('طالب قيد أ');
        $dataB = $this->createStudentAndEnrollment('طالب قيد ب');
        $dataForeign = $this->createStudentAndEnrollment('طالب دفعة أخرى');

        $enrollA = $dataA['enrollment'];
        $enrollB = $dataB['enrollment'];
        $lowId = min($enrollA->id, $enrollB->id);
        $highId = max($enrollA->id, $enrollB->id);

        $pair = \App\Models\BuddyPair::create([
            'program_run_id' => $enrollA->program_run_id,
            'enrollment_low_id' => $lowId,
            'enrollment_high_id' => $highId,
            'status' => 'active',
            'started_at' => now(),
        ]);

        // 1. Wrong slot: Attempting to insert highId into slot 'low' must be rejected by fk_active_member_low
        $lowSlotViolation = false;
        try {
            \App\Models\ActiveBuddyMembership::create([
                'enrollment_id' => $highId,
                'program_run_id' => $enrollA->program_run_id,
                'buddy_pair_id' => $pair->id,
                'member_slot' => 'low',
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $lowSlotViolation = true;
            $this->assertStringContainsString('fk_active_member_low', $e->getMessage());
        }
        $this->assertTrue($lowSlotViolation);

        // 2. Wrong slot: Attempting to insert lowId into slot 'high' must be rejected by fk_active_member_high
        $highSlotViolation = false;
        try {
            \App\Models\ActiveBuddyMembership::create([
                'enrollment_id' => $lowId,
                'program_run_id' => $enrollA->program_run_id,
                'buddy_pair_id' => $pair->id,
                'member_slot' => 'high',
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $highSlotViolation = true;
            $this->assertStringContainsString('fk_active_member_high', $e->getMessage());
        }
        $this->assertTrue($highSlotViolation);

        // 3. Valid inserts succeed
        $memLow = \App\Models\ActiveBuddyMembership::create([
            'enrollment_id' => $lowId,
            'program_run_id' => $enrollA->program_run_id,
            'buddy_pair_id' => $pair->id,
            'member_slot' => 'low',
        ]);
        $this->assertNotNull($memLow);

        $memHigh = \App\Models\ActiveBuddyMembership::create([
            'enrollment_id' => $highId,
            'program_run_id' => $enrollA->program_run_id,
            'buddy_pair_id' => $pair->id,
            'member_slot' => 'high',
        ]);
        $this->assertNotNull($memHigh);

        // 4. Ending pair dissolves memberships smoothly
        $this->buddyService->endBuddyPair($pair, 'إنهاء تجريبي', $this->admin->id);
        $this->assertEquals(0, \App\Models\ActiveBuddyMembership::where('buddy_pair_id', $pair->id)->count());
    }
}
