<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class InvalidAccessTokenException extends RuntimeException
{
    public function __construct(
        public readonly string $reasonCode,
        string $message = '',
    ) {
        parent::__construct($message ?: "Invalid access token: {$reasonCode}");
    }
}
