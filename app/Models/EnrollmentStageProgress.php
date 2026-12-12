<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentStageProgress extends Model
{
    protected $table = 'enrollment_stage_progress';

    protected $fillable = [
        'program_run_id',
        'enrollment_id',
        'stage_id',
        'status',
        'entered_at',
        'decided_at',
        'decided_by',
        'decision_reason',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'enrollment_id' => 'integer',
            'stage_id' => 'integer',
            'entered_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'decided_by' => 'integer',
            'active_stage_guard' => 'integer',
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

    public function stage(): BelongsTo
    {
        return $this->belongsTo(BootcampStage::class, 'stage_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
