<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BuddyPair extends Model
{
    protected $table = 'buddy_pairs';

    protected $fillable = [
        'program_run_id',
        'enrollment_low_id',
        'enrollment_high_id',
        'status',
        'shared_streak_days',
        'started_at',
        'ended_at',
        'ended_reason',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'enrollment_low_id' => 'integer',
            'enrollment_high_id' => 'integer',
            'active_pair_guard' => 'integer',
            'shared_streak_days' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function lowEnrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_low_id');
    }

    public function highEnrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_high_id');
    }

    public function activeMemberships(): HasMany
    {
        return $this->hasMany(ActiveBuddyMembership::class, 'buddy_pair_id');
    }
}
