<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->string('program_type', 30); // bootcamp | workshop
            $table->string('run_code', 50)->unique();
            $table->string('cohort_title', 200);
            $table->string('status', 30)->default('draft');
            $table->string('instructor_or_lead_name', 150)->nullable();
            $table->timestamp('registration_starts_at')->nullable();
            $table->timestamp('registration_ends_at')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone_name', 64)->default('Asia/Damascus');
            $table->unsignedTinyInteger('study_day_cutoff_hour')->default(0);
            $table->unsignedInteger('capacity_limit')->nullable();
            $table->unsignedBigInteger('active_form_version_id')->nullable();
            $table->json('email_templates_json')->nullable();
            $table->string('live_meeting_url', 500)->nullable();
            $table->string('recorded_video_url', 500)->nullable();
            $table->string('telegram_channel_post_url', 500)->nullable();
            $table->bigInteger('telegram_group_id')->nullable();
            $table->string('google_drive_folder_id', 150)->nullable();
            $table->unsignedBigInteger('page_views_total')->default(0);
            $table->unsignedBigInteger('form_starts_total')->default(0);
            $table->timestamps();

            $table->index(['status', 'registration_starts_at', 'registration_ends_at'], 'idx_runs_status_dates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_runs');
    }
};
