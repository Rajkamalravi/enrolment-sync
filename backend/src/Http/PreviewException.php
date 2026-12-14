<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class PreviewException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
    ) {
        parent::__construct($message);
    }
}