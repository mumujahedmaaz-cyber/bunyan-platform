<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BootcampStage extends Model
{
    protected $table = 'bootcamp_stages';

    protected $fillable = [
        'program_run_id',
        'stage_number',
        'title',
        'description',
        'starts_at',
        'ends_at',
        'shield_refill_quota',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'stage_number' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'shield_refill_quota' => 'integer',
            'is_published' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(BootcampEnrollment::class, 'current_stage_id');
    }

    public function stageProgresses(): HasMany
    {
        return $this->hasMany(EnrollmentStageProgress::class, 'stage_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(StageSession::class, 'stage_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(StageTask::class, 'stage_id');
    }
}
