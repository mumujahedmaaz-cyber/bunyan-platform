<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('saddad_ai_providers', function (Blueprint $table): void {
            $table->string('name', 20)->primary();
            $table->json('state');
        });
        foreach (['gemini', 'groq', 'openrouter', 'ollama'] as $name) {
            DB::table('saddad_ai_providers')->insert(['name' => $name, 'state' => '{}']);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saddad_ai_providers');
    }
};
