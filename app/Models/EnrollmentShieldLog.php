<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentShieldLog extends Model
{
    protected $table = 'enrollment_shield_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'program_run_id',
        'enrollment_id',
        'stage_id',
        'action_type',
        'covered_start_date',
        'covered_end_date',
        'shields_delta',
        'reason',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'enrollment_id' => 'integer',
            'stage_id' => 'integer',
            'covered_start_date' => 'date',
            'covered_end_date' => 'date',
            'shields_delta' => 'integer',
            'approved_by' => 'integer',
            'created_at' => 'immutable_datetime',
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
