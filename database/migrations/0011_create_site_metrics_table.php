<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_metrics', function (Blueprint $table): void {
            $table->id();
            $table->string('metric_key', 60)->unique();
            $table->string('label_ar', 150);
            $table->unsignedBigInteger('historical_base_value')->default(0);
            $table->unsignedBigInteger('cached_live_value')->default(0);
            $table->boolean('is_visible_on_home')->default(true);
            $table->unsignedTinyInteger('display_order')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_recalculated_at')->nullable();
            $table->timestamps();

            $table->index(['is_visible_on_home', 'display_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_metrics');
    }
};
