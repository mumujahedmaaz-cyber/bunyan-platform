<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_form_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_run_id')->constrained('program_runs')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('schema_snapshot_json');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['program_run_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_form_versions');
    }
};
