<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PointsLedger extends Model
{
    protected $table = 'points_ledger';

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Points ledger entries are immutable. Issue a reversal entry instead.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Points ledger entries are immutable. Issue a reversal entry instead.');
        });
    }

    protected $fillable = [
        'program_run_id',
        'enrollment_id',
        'idempotency_grant_key',
        'points_delta',
        'reason_type',
        'task_id',
        'submission_id',
        'reverses_ledger_id',
        'note_or_justification',
        'actor_user_id',
        'effective_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'enrollment_id' => 'integer',
            'points_delta' => 'integer',
            'task_id' => 'integer',
            'submission_id' => 'integer',
            'reverses_ledger_id' => 'integer',
            'actor_user_id' => 'integer',
            'effective_at' => 'immutable_datetime',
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

    public function task(): BelongsTo
    {
        return $this->belongsTo(StageTask::class, 'task_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(TaskSubmission::class, 'submission_id');
    }

    public function reversesLedger(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_ledger_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_ledger_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
