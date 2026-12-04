<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('form_version_id')->constrained('program_form_versions')->restrictOnDelete();
            $table->json('applicant_snapshot_json');
            $table->json('answers_json');
            $table->timestamp('email_verified_at');
            $table->string('status', 30)->default('under_review');
            $table->boolean('interview_confirmed')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->string('traffic_source', 100)->nullable();
            $table->timestamp('meeting_link_opened_at')->nullable();
            $table->unsignedInteger('meeting_link_open_count')->default(0);
            $table->string('attendance_status', 30)->default('unverified');
            $table->string('attendance_evidence_source', 40)->default('none');
            $table->foreignId('attendance_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('attendance_confirmed_at')->nullable();
            $table->timestamp('joined_telegram_group_at')->nullable();
            $table->timestamps();

            $table->unique(['program_run_id', 'student_id'], 'uq_app_one_per_student_run');
            $table->index(['program_run_id', 'status', 'created_at'], 'idx_app_screening');
            $table->index(['student_id', 'status'], 'idx_app_student_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
