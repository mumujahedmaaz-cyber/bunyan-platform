<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

class EmailProviderException extends RuntimeException implements ShouldntReport
{
    public function __construct(public readonly bool $retryable, public readonly bool $ambiguous)
    {
        parent::__construct($ambiguous ? 'email_provider_outcome_unknown' : 'email_provider_request_rejected');
    }
}
