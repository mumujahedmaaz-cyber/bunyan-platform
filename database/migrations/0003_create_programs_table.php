<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 30); // bootcamp | workshop
            $table->string('slug', 150)->unique();
            $table->string('title', 200);
            $table->text('short_description');
            $table->longText('full_content');
            $table->string('cover_image_path', 255)->nullable();
            $table->boolean('is_published_on_catalog')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['is_published_on_catalog', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
