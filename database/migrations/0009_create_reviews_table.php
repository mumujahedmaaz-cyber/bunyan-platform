<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('application_id')->constrained('applications')->restrictOnDelete();
            $table->foreignId('program_run_id')->nullable()->constrained('program_runs')->nullOnDelete();
            $table->string('review_target_key', 64);
            $table->string('verified_badge_type', 40);
            $table->unsignedTinyInteger('rating');
            $table->text('comment');
            $table->string('moderation_status', 30)->default('pending');
            $table->boolean('is_featured_on_home')->default(false);
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'review_target_key'], 'uq_reviews_one_per_target');
            $table->index(['program_run_id', 'moderation_status', 'created_at'], 'idx_reviews_public_run');
            $table->index(['moderation_status', 'is_featured_on_home', 'created_at'], 'idx_reviews_home_featured');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
