<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StageSession extends Model
{
    protected $table = 'stage_sessions';

    protected $fillable = [
        'program_run_id',
        'stage_id',
        'title',
        'scheduled_at',
        'meeting_url',
        'recording_or_summary_url',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'stage_id' => 'integer',
            'scheduled_at' => 'immutable_datetime',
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

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class, 'session_id');
    }
}
