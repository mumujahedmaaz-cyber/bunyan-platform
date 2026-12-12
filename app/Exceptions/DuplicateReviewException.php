<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class DuplicateReviewException extends RuntimeException
{
    public function __construct(string $message = 'Reviewer has already submitted a review for this target.')
    {
        parent::__construct($message);
    }
}
