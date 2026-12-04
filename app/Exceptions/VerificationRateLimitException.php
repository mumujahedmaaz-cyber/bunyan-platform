<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class VerificationRateLimitException extends RuntimeException
{
    public function __construct(string $message = 'Verification rate limit exceeded. Please try again later.')
    {
        parent::__construct($message);
    }
}
