<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyLog extends Model
{
    protected $table = 'daily_logs';

    protected $fillable = [
        'program_run_id',
        'enrollment_id',
        'log_date',
        'hours_studied',
        'accomplishment_summary',
        'has_blocker',
        'blocker_details',
        'blocker_status',
        'is_late_backfill',
        'approved_by_follow_up_id',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'enrollment_id' => 'integer',
            'log_date' => 'date',
            'hours_studied' => 'decimal:2',
            'has_blocker' => 'boolean',
            'is_late_backfill' => 'boolean',
            'approved_by_follow_up_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_follow_up_id');
    }
}
