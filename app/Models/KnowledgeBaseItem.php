<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeBaseItem extends Model
{
    protected $table = 'knowledge_base_items';

    protected $fillable = [
        'program_id',
        'program_run_id',
        'category',
        'question_or_title',
        'answer_markdown',
        'source_reference_url',
        'visibility_scope',
        'status',
        'version_number',
        'owner_user_id',
        'documented_by',
        'approved_by',
        'last_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_id' => 'integer',
            'program_run_id' => 'integer',
            'version_number' => 'integer',
            'owner_user_id' => 'integer',
            'documented_by' => 'integer',
            'approved_by' => 'integer',
            'last_reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function documenter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'documented_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
