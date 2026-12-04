<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class UnverifiedGraduationException extends RuntimeException
{
    public function __construct(string $message = 'Cannot issue a bootcamp completion certificate before the student completes and graduates.')
    {
        parent::__construct($message);
    }
}
