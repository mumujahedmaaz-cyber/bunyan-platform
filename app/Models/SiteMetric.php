<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteMetric extends Model
{
    protected $table = 'site_metrics';

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'metric_key',
        'label_ar',
        'historical_base_value',
        'cached_live_value',
        'is_visible_on_home',
        'display_order',
        'updated_by',
        'last_recalculated_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'historical_base_value' => 'integer',
            'cached_live_value' => 'integer',
            'is_visible_on_home' => 'boolean',
            'display_order' => 'integer',
            'updated_by' => 'integer',
            'last_recalculated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getDisplayTotalAttribute(): int
    {
        return (int) ($this->historical_base_value + $this->cached_live_value);
    }
}
