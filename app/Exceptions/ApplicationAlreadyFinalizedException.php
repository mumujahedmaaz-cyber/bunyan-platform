<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ApplicationAlreadyFinalizedException extends RuntimeException
{
    public function __construct(string $message = 'This application has already been finalized and cannot be modified.')
    {
        parent::__construct($message);
    }
}
