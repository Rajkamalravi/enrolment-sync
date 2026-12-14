<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class CsvException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $csvLine = null
    ) {
        parent::__construct($message);
    }
}