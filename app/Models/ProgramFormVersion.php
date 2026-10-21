<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramFormVersion extends Model
{
    protected $table = 'program_form_versions';

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Program form versions are immutable snapshots. Create a new version instead.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Program form versions are immutable snapshots. Create a new version instead.');
        });
    }

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'program_run_id',
        'version_number',
        'schema_snapshot_json',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'version_number' => 'integer',
            'schema_snapshot_json' => 'array',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'form_version_id');
    }

    public function drafts(): HasMany
    {
        return $this->hasMany(ApplicationDraft::class, 'form_version_id');
    }

    public function activeForRuns(): HasMany
    {
        return $this->hasMany(ProgramRun::class, 'active_form_version_id');
    }
}
