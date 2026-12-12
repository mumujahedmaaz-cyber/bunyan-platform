<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class IneligibleReviewerException extends RuntimeException
{
    public function __construct(string $message = 'Reviewer is not eligible to submit a verified review.')
    {
        parent::__construct($message);
    }
}
