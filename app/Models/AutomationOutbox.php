<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\EncryptedJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AutomationOutbox extends Model
{
    protected $table = 'automation_outbox';

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'event_id',
        'event_type',
        'aggregate_type',
        'aggregate_id',
        'payload_json',
        'status',
        'available_at',
        'locked_at',
        'locked_by',
        'lease_token',
        'lease_expires_at',
        'processed_at',
        'attempts',
        'max_attempts',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'aggregate_id' => 'integer',
            'payload_json' => EncryptedJson::class,
            'available_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
            'lease_expires_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function notificationDeliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'outbox_event_id');
    }

    // aggregate_type/aggregate_id are event identifiers, not a fabricated database FK.
}
