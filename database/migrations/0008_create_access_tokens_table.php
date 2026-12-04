<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->string('purpose', 50);
            $table->foreignId('draft_id')->nullable()->constrained('application_drafts')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->foreignId('application_id')->nullable()->constrained('applications')->cascadeOnDelete();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses_count')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('first_used_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_id', 'purpose', 'expires_at'], 'idx_tokens_student_purpose');
            $table->index(['application_id', 'purpose', 'expires_at'], 'idx_tokens_app_purpose');
            $table->index(['draft_id', 'purpose'], 'idx_tokens_draft');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_tokens');
    }
};
