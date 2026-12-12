<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskSubmission extends Model
{
    protected $table = 'task_submissions';

    protected $fillable = [
        'program_run_id',
        'task_id',
        'enrollment_id',
        'version_number',
        'github_repo_url',
        'commit_sha',
        'explanation_text',
        'explanation_voice_telegram_file_id',
        'status',
        'reviewer_id',
        'reviewer_feedback_text',
        'reviewer_feedback_voice_telegram_file_id',
        'submitted_at',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'task_id' => 'integer',
            'enrollment_id' => 'integer',
            'version_number' => 'integer',
            'reviewer_id' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(StageTask::class, 'task_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
