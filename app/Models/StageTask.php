<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StageTask extends Model
{
    protected $table = 'stage_tasks';

    protected $fillable = [
        'program_run_id',
        'stage_id',
        'title',
        'description',
        'acceptance_criteria',
        'is_mandatory_stage_project',
        'base_points_reward',
        'improvement_points_reward',
        'deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'stage_id' => 'integer',
            'is_mandatory_stage_project' => 'boolean',
            'base_points_reward' => 'integer',
            'improvement_points_reward' => 'integer',
            'deadline_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(BootcampStage::class, 'stage_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(TaskSubmission::class, 'task_id');
    }
}
