<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class EncryptedJson implements CastsAttributes
{
    /**
     * Cast the given value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

        if (is_array($decoded) && isset($decoded['_bunyan_encrypted_v1'])) {
            return json_decode(Crypt::decryptString($decoded['_bunyan_encrypted_v1']), true, 512, JSON_THROW_ON_ERROR);
        }

        return $decoded;
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        return json_encode([
            '_bunyan_encrypted_v1' => Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR)),
        ], JSON_THROW_ON_ERROR);
    }
}
