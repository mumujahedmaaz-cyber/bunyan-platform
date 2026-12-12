<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApplicationDraft extends Model
{
    protected $table = 'application_drafts';

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'submitted_email_normalized',
        'program_run_id',
        'form_version_id',
        'submitted_email',
        'applicant_snapshot_json',
        'answers_json',
        'traffic_source',
        'status',
        'verification_send_count',
        'last_verification_sent_at',
        'expires_at',
        'converted_application_id',
        'submitter_ip',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $draft): void {
            if (is_string($draft->submitted_email)) {
                $draft->submitted_email = trim($draft->submitted_email);
                $draft->submitted_email_normalized = mb_strtolower($draft->submitted_email);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'form_version_id' => 'integer',
            'applicant_snapshot_json' => 'array',
            'answers_json' => 'array',
            'verification_send_count' => 'integer',
            'last_verification_sent_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'converted_application_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(ProgramFormVersion::class, 'form_version_id');
    }

    public function convertedApplication(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'converted_application_id');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class, 'draft_id');
    }
}
