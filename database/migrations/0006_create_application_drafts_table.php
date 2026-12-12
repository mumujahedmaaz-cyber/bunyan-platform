<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->foreignId('form_version_id')->constrained('program_form_versions')->restrictOnDelete();
            $table->string('submitted_email', 255);
            $table->string('submitted_email_normalized', 255);
            $table->json('applicant_snapshot_json');
            $table->json('answers_json');
            $table->string('traffic_source', 100)->nullable();
            $table->string('status', 40)->default('pending_verification');
            $table->unsignedTinyInteger('verification_send_count')->default(0);
            $table->timestamp('last_verification_sent_at')->nullable();
            $table->timestamp('expires_at');
            $table->unsignedBigInteger('converted_application_id')->nullable();
            $table->string('submitter_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['program_run_id', 'submitted_email_normalized', 'status', 'expires_at'], 'idx_drafts_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_drafts');
    }
};
