<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccessToken;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DatabaseBatchOneIntegrityTest extends TestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();
        // Check BEFORE migrate:fresh. This suite intentionally destroys a test database.
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_testing', DB::connection()->getDatabaseName());
        $version = DB::selectOne('SELECT VERSION() AS version')->version;
        $this->assertStringNotContainsString('MariaDB', $version);
        $this->assertTrue(version_compare($version, '8.0.32', '>='), $version);
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        if (! self::$migrated) {
            $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
            self::$migrated = true;
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function assertMysqlViolation(callable $operation, int $errno, string $constraint): void
    {
        try {
            $operation();
        } catch (QueryException $e) {
            $this->assertSame($errno, (int) $e->errorInfo[1]);
            $this->assertStringContainsString($constraint, $e->getMessage());

            return;
        }
        $this->fail("Expected MySQL constraint {$constraint} to reject the write.");
    }

    public function test_telegram_onboarding_rejects_null_max_uses(): void
    {
        $this->rejectTokenLimit(null);
    }

    public function test_telegram_onboarding_rejects_two_max_uses(): void
    {
        $this->rejectTokenLimit(2);
    }

    private function rejectTokenLimit(?int $limit): void
    {
        $student = Student::create(['full_name' => 'Student', 'email' => 'student@example.test']);
        $this->assertMysqlViolation(fn () => AccessToken::create([
            'token_hash' => hash('sha256', random_bytes(32)),
            'purpose' => 'telegram_link_onboarding',
            'student_id' => $student->id,
            'max_uses' => $limit,
            'expires_at' => now()->addHour(),
        ]), 3819, 'chk_tokens_single_use_tg');
    }

    private function catalog(): array
    {
        $user = User::create([
            'name' => 'Manager', 'email' => 'manager@example.test',
            'password' => 'test-password-only', 'role' => 'program_manager',
        ]);
        $program = Program::create([
            'type' => 'bootcamp', 'slug' => 'test-bootcamp', 'title' => 'Test',
            'short_description' => 'Test', 'full_content' => 'Test', 'created_by' => $user->id,
        ]);

        return [$user, $program];
    }

    private function runFor(Program $program, string $code): ProgramRun
    {
        return ProgramRun::create([
            'program_id' => $program->id, 'program_type' => $program->type,
            'run_code' => $code, 'cohort_title' => $code, 'active_form_version_id' => null,
        ]);
    }

    private function formFor(ProgramRun $run, User $user): ProgramFormVersion
    {
        return ProgramFormVersion::create([
            'program_run_id' => $run->id, 'version_number' => 1,
            'schema_snapshot_json' => ['fields' => []], 'created_by' => $user->id,
        ]);
    }

    public function test_active_form_from_another_run_is_rejected(): void
    {
        [$user, $program] = $this->catalog();
        $first = $this->runFor($program, 'FIRST');
        $second = $this->runFor($program, 'SECOND');
        $foreignForm = $this->formFor($second, $user);
        $this->assertMysqlViolation(
            fn () => $first->update(['active_form_version_id' => $foreignForm->id]),
            1452,
            'fk_runs_active_form_same_run',
        );
        $this->assertNull($first->fresh()->active_form_version_id);
    }

    public function test_null_then_form_then_activation_succeeds_in_transaction(): void
    {
        [$user, $program] = $this->catalog();
        $run = DB::transaction(function () use ($user, $program) {
            $run = $this->runFor($program, 'VALID');
            $this->assertNull($run->active_form_version_id);
            $form = $this->formFor($run, $user);
            $run->update(['active_form_version_id' => $form->id]);

            return $run;
        });
        $run->refresh();
        $this->assertNotNull($run->active_form_version_id);
        $this->assertSame($run->id, $run->activeFormVersion->program_run_id);
        $this->assertSame(['fields' => []], $run->activeFormVersion->schema_snapshot_json);
        $this->assertCount(1, $run->formVersions);
    }

    public function test_normalized_email_is_generated_and_unique(): void
    {
        $student = Student::create(['full_name' => 'One', 'email' => '  Student@Example.test  ']);
        $this->assertSame('student@example.test', $student->fresh()->email_normalized);
        $this->assertMysqlViolation(
            fn () => Student::create(['full_name' => 'Two', 'email' => 'student@example.test']),
            1062, 'uq_students_email_norm',
        );
    }

    public function test_single_use_token_accepts_one_and_rejects_overuse(): void
    {
        $token = AccessToken::create([
            'token_hash' => hash('sha256', random_bytes(32)),
            'purpose' => 'telegram_link_onboarding', 'max_uses' => 1,
            'expires_at' => now()->addHour(),
        ]);
        $token->update(['uses_count' => 1]);
        $this->assertMysqlViolation(fn () => $token->update(['uses_count' => 2]), 3819, 'chk_tokens_uses_limit');
    }
}
