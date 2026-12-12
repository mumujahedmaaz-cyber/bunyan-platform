<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class LedgerEntryAlreadyReversedException extends RuntimeException
{
    public function __construct(string $message = 'This ledger entry has already been reversed or is a reversal itself.')
    {
        parent::__construct($message);
    }
}
