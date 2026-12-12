<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class BuddyAlreadyActiveException extends RuntimeException
{
    public function __construct(string $message = 'One or both students are already members of an active buddy pair.')
    {
        parent::__construct($message);
    }
}
