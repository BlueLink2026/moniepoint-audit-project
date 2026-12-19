<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class BigQueryUnavailableException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $tableName = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 503, $previous);
    }
}
