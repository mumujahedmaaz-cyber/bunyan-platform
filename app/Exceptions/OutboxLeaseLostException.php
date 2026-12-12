<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class OutboxLeaseLostException extends RuntimeException
{
    public function __construct(string $message = 'Outbox event lease has been lost or superseded by another worker.')
    {
        parent::__construct($message);
    }
}
