<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_base_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->foreignId('program_run_id')->nullable()->constrained('program_runs')->nullOnDelete();
            $table->string('category', 40)->default('general_faq');
            $table->string('question_or_title', 300);
            $table->longText('answer_markdown');
            $table->string('source_reference_url', 500)->nullable();
            $table->string('visibility_scope', 40)->default('public_bot_and_web');
            $table->string('status', 40)->default('draft_from_telegram');
            $table->unsignedInteger('version_number')->default(1);
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('documented_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'visibility_scope', 'program_id', 'category'], 'idx_kb_lookup');
        });

        Schema::create('saddad_ai_gate', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('window')->default(0);
            $table->unsignedTinyInteger('admitted')->default(0);
        });
        DB::table('saddad_ai_gate')->insert(['id' => 1]);

        Schema::create('saddad_ai_providers', function (Blueprint $table): void {
            $table->string('name', 20)->primary();
            $table->json('state');
        });
        foreach (['gemini', 'groq', 'openrouter', 'ollama'] as $name) {
            DB::table('saddad_ai_providers')->insert(['name' => $name, 'state' => '{}']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saddad_ai_providers');
        Schema::dropIfExists('saddad_ai_gate');
        Schema::dropIfExists('knowledge_base_items');
    }
};
