<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $table = 'reviews';

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'review_target_key',
        'student_id',
        'application_id',
        'program_run_id',
        'verified_badge_type',
        'rating',
        'comment',
        'moderation_status',
        'is_featured_on_home',
        'moderated_by',
        'moderated_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $review): void {
            $review->review_target_key = $review->program_run_id !== null
                ? 'run:'.$review->program_run_id
                : 'general_organization';
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'student_id' => 'integer',
            'application_id' => 'integer',
            'program_run_id' => 'integer',
            'rating' => 'integer',
            'is_featured_on_home' => 'boolean',
            'moderated_by' => 'integer',
            'moderated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }
}
