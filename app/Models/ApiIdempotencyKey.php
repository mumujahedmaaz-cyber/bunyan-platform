<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\EncryptedJson;
use Illuminate\Database\Eloquent\Model;

class ApiIdempotencyKey extends Model
{
    protected $table = 'api_idempotency_keys';

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'idempotency_key',
        'client_identifier',
        'endpoint_path',
        'request_hash',
        'status',
        'response_status_code',
        'response_body_json',
        'locked_until',
        'lease_token',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'response_status_code' => 'integer',
            'response_body_json' => EncryptedJson::class,
            'locked_until' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
