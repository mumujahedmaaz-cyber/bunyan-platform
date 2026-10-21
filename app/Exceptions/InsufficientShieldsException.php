<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class InsufficientShieldsException extends RuntimeException
{
    public function __construct(string $message = 'Enrollment has no remaining shields in this stage.')
    {
        parent::__construct($message);
    }
}
