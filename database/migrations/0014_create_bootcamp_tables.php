<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bootcamp_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->unsignedInteger('stage_number');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedTinyInteger('shield_refill_quota')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique(['program_run_id', 'stage_number']);
        });

        Schema::create('bootcamp_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->restrictOnDelete();
            $table->foreignId('application_id')->unique()->constrained('applications')->restrictOnDelete();
            $table->foreignId('current_stage_id')->constrained('bootcamp_stages')->restrictOnDelete();
            $table->string('academic_status', 30)->default('active');
            $table->string('leave_status', 30)->default('none');
            $table->date('shield_or_leave_until_date')->nullable();
            $table->unsignedTinyInteger('shields_remaining_in_stage')->default(0);
            $table->integer('cached_total_points')->default(0);
            $table->unsignedInteger('current_streak_days')->default(0);
            $table->unsignedInteger('longest_streak_days')->default(0);
            $table->date('last_counted_study_date')->nullable();
            $table->foreignId('assigned_mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graduated_at')->nullable();
            $table->timestamp('eliminated_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['program_run_id', 'academic_status']);
        });

        Schema::create('enrollment_stage_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('bootcamp_stages')->cascadeOnDelete();
            $table->string('status', 30)->default('in_progress');
            $table->timestamp('entered_at');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestamps();

            $table->unique(['enrollment_id', 'stage_id']);
            $table->index(['stage_id', 'status']);
        });

        Schema::create('stage_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('bootcamp_stages')->cascadeOnDelete();
            $table->string('title', 150);
            $table->timestamp('scheduled_at');
            $table->string('meeting_url', 500)->nullable();
            $table->string('recording_or_summary_url', 500)->nullable();
            $table->timestamps();

            $table->index(['stage_id', 'scheduled_at']);
        });

        Schema::create('session_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('stage_sessions')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->timestamp('meeting_link_opened_at')->nullable();
            $table->string('status', 40)->default('unverified');
            $table->string('evidence_source', 40)->default('none');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'enrollment_id']);
            $table->index(['enrollment_id', 'status']);
        });

        Schema::create('stage_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('bootcamp_stages')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->text('acceptance_criteria');
            $table->boolean('is_mandatory_stage_project')->default(false);
            $table->unsignedInteger('base_points_reward')->default(10);
            $table->unsignedInteger('improvement_points_reward')->default(5);
            $table->timestamp('deadline_at');
            $table->timestamps();

            $table->index(['stage_id', 'deadline_at']);
        });

        Schema::create('task_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('stage_tasks')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('github_repo_url', 500);
            $table->string('commit_sha', 64)->nullable();
            $table->text('explanation_text')->nullable();
            $table->string('explanation_voice_telegram_file_id', 255)->nullable();
            $table->string('status', 30)->default('pending_review');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reviewer_feedback_text')->nullable();
            $table->string('reviewer_feedback_voice_telegram_file_id', 255)->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['task_id', 'enrollment_id', 'version_number'], 'uq_sub_task_enroll_ver');
            $table->index(['program_run_id', 'status', 'submitted_at'], 'idx_sub_review_queue');
            $table->index(['enrollment_id', 'task_id'], 'idx_sub_enrollment');
        });

        Schema::create('points_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->string('idempotency_grant_key', 150)->unique();
            $table->integer('points_delta');
            $table->string('reason_type', 50);
            $table->foreignId('task_id')->nullable()->constrained('stage_tasks')->nullOnDelete();
            $table->foreignId('submission_id')->nullable()->constrained('task_submissions')->nullOnDelete();
            $table->unsignedBigInteger('reverses_ledger_id')->nullable()->unique();
            $table->string('note_or_justification', 500);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('effective_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['program_run_id', 'effective_at', 'enrollment_id'], 'idx_ledger_weekly');
            $table->index(['enrollment_id', 'created_at'], 'idx_ledger_enroll_history');
        });

        Schema::create('daily_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->date('log_date');
            $table->decimal('hours_studied', 4, 2);
            $table->text('accomplishment_summary');
            $table->boolean('has_blocker')->default(false);
            $table->text('blocker_details')->nullable();
            $table->string('blocker_status', 20)->default('none');
            $table->boolean('is_late_backfill')->default(false);
            $table->foreignId('approved_by_follow_up_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['enrollment_id', 'log_date']);
            $table->index(['program_run_id', 'has_blocker', 'blocker_status'], 'idx_daily_log_blockers');
        });

        Schema::create('enrollment_shield_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('bootcamp_stages')->cascadeOnDelete();
            $table->string('action_type', 40);
            $table->date('covered_start_date')->nullable();
            $table->date('covered_end_date')->nullable();
            $table->tinyInteger('shields_delta');
            $table->string('reason', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['enrollment_id', 'covered_start_date', 'covered_end_date'], 'idx_shield_logs_dates');
        });

        Schema::create('buddy_pairs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('enrollment_low_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->foreignId('enrollment_high_id')->constrained('bootcamp_enrollments')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('shared_streak_days')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['program_run_id', 'status']);
        });

        Schema::create('active_buddy_memberships', function (Blueprint $table): void {
            $table->unsignedBigInteger('enrollment_id')->primary();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('buddy_pair_id')->constrained('buddy_pairs')->cascadeOnDelete();
            $table->string('member_slot', 10); // low | high
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['buddy_pair_id', 'member_slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('active_buddy_memberships');
        Schema::dropIfExists('buddy_pairs');
        Schema::dropIfExists('enrollment_shield_logs');
        Schema::dropIfExists('daily_logs');
        Schema::dropIfExists('points_ledger');
        Schema::dropIfExists('task_submissions');
        Schema::dropIfExists('stage_tasks');
        Schema::dropIfExists('session_attendances');
        Schema::dropIfExists('stage_sessions');
        Schema::dropIfExists('enrollment_stage_progress');
        Schema::dropIfExists('bootcamp_enrollments');
        Schema::dropIfExists('bootcamp_stages');
    }
};
