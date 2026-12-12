<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_outbox', function (Blueprint $table): void {
            $table->id();
            $table->char('event_id', 36)->unique();
            $table->string('event_type', 100);
            $table->string('aggregate_type', 50);
            $table->unsignedBigInteger('aggregate_id');
            $table->json('payload_json');
            $table->string('status', 30)->default('pending');
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('locked_at')->nullable();
            $table->string('locked_by', 100)->nullable();
            $table->char('lease_token', 36)->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at', 'lease_expires_at'], 'idx_outbox_claim');
        });

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('idempotency_key', 190)->unique();
            $table->foreignId('outbox_event_id')->nullable()->constrained('automation_outbox')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('application_id')->nullable()->constrained('applications')->nullOnDelete();
            $table->foreignId('draft_id')->nullable()->constrained('application_drafts')->nullOnDelete();
            $table->string('channel', 20); // email | telegram
            $table->string('recipient_address', 255);
            $table->string('message_type', 50);
            $table->string('status', 40)->default('queued');
            $table->string('provider_name', 50)->nullable();
            $table->string('provider_message_id', 255)->nullable();
            $table->longText('provider_request_json')->nullable();
            $table->timestamp('provider_first_attempt_at')->nullable();
            $table->unsignedSmallInteger('attempts_count')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('provider_accepted_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'channel', 'created_at'], 'idx_notif_status_channel');
            $table->index(['application_id', 'message_type'], 'idx_notif_app');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('actor_type', 30);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 100);
            $table->string('target_type', 50);
            $table->unsignedBigInteger('target_id');
            $table->json('old_values_json')->nullable();
            $table->json('new_values_json')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['target_type', 'target_id', 'created_at'], 'idx_audit_target');
            $table->index(['action', 'created_at'], 'idx_audit_action_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('automation_outbox');
    }
};
