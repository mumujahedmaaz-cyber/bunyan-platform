<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('inquiry_type', 30); // volunteer | mentor | sponsor
            $table->string('full_name', 150);
            $table->string('email', 255);
            $table->string('email_normalized', 255);
            $table->string('phone_or_telegram', 100);
            $table->string('organization_name', 150)->nullable();
            $table->string('role_or_specialty', 150)->nullable();
            $table->unsignedSmallInteger('weekly_availability_hours')->nullable();
            $table->string('portfolio_or_linkedin_url', 500)->nullable();
            $table->text('message_or_proposal');
            $table->json('extra_payload_json')->nullable();
            $table->string('status', 30)->default('new');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('internal_notes')->nullable();
            $table->timestamp('next_follow_up_at')->nullable();
            $table->timestamps();

            $table->index(['inquiry_type', 'status', 'created_at']);
            $table->index(['assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
