<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table): void {
            $table->id();
            $table->string('verification_code', 64)->unique();
            $table->foreignId('program_run_id')->constrained('program_runs')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('application_id')->constrained('applications')->restrictOnDelete();
            $table->unsignedBigInteger('enrollment_id')->nullable();
            $table->string('certificate_type', 40); // bootcamp_completion | workshop_attendance
            $table->string('status', 20)->default('active'); // active | revoked
            $table->string('recipient_name_on_certificate', 150);
            $table->string('final_project_github_url', 500)->nullable();
            $table->boolean('is_project_url_public')->default(false);
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->unsignedBigInteger('replaces_certificate_id')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'program_run_id', 'certificate_type', 'status'], 'idx_cert_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
