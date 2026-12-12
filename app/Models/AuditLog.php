<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'audit_logs';

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Audit logs are immutable and cannot be updated or deleted.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Audit logs are immutable and cannot be updated or deleted.');
        });
    }

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'actor_type',
        'actor_id',
        'action',
        'target_type',
        'target_id',
        'old_values_json',
        'new_values_json',
        'reason',
        'ip_address',
        'request_id',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'actor_id' => 'integer',
            'target_id' => 'integer',
            'old_values_json' => 'array',
            'new_values_json' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** No fictional FK or global morph map: automation actors may be opaque IDs. */
    public function resolveActor(): User|Student|null
    {
        if ($this->actor_id === null) {
            return null;
        }

        return match ($this->actor_type) {
            'user' => User::find($this->actor_id),
            'student_self' => Student::find($this->actor_id),
            default => null,
        };
    }

    // target_type/target_id are audit identifiers; deleted/unknown targets remain valid history.
}
