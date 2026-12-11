<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('staff_responsibilities')->nullable();
        });

        Schema::table('program_runs', function (Blueprint $table): void {
            $table->text('participant_requirements')->nullable();
            $table->text('time_commitment')->nullable();
        });

        Schema::create('mentor_program_run', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_run_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'program_run_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_program_run');
        Schema::table('program_runs', function (Blueprint $table): void {
            $table->dropColumn(['participant_requirements', 'time_commitment']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('staff_responsibilities');
        });
    }
};
