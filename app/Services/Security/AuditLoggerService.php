<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\AuditLog;

class AuditLoggerService
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = ['password', 'token', 'token_hash', 'secret'];

    /**
     * Record an immutable audit log entry, automatically scrubbing sensitive values.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        string $actorType,
        ?int $actorId,
        string $action,
        string $targetType,
        int $targetId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?string $ipAddress = null,
        ?string $requestId = null,
    ): AuditLog {
        return AuditLog::create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'old_values_json' => $oldValues !== null ? $this->scrubSensitiveKeys($oldValues) : null,
            'new_values_json' => $newValues !== null ? $this->scrubSensitiveKeys($newValues) : null,
            'reason' => $reason,
            'ip_address' => $ipAddress,
            'request_id' => $requestId,
        ]);
    }

    /**
     * Replace values of sensitive keys with '***REDACTED***'.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scrubSensitiveKeys(array $data): array
    {
        foreach (self::SENSITIVE_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '***REDACTED***';
            }
        }

        return $data;
    }
}
