<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class WeeklyPeerHelpCapExceededException extends RuntimeException
{
    public function __construct(string $message = 'Weekly peer help points cap of 15 points (3 grants) has been reached.')
    {
        parent::__construct($message);
    }
}
