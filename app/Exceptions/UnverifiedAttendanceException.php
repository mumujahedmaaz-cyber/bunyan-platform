<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class UnverifiedAttendanceException extends RuntimeException
{
    public function __construct(string $message = 'Attendance must be confirmed present before issuing a certificate.')
    {
        parent::__construct($message);
    }
}
