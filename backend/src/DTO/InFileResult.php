<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class InFileResult
{
    public function __construct(
        public ValidationResult $validation,
        public string $action,
        public string $reason,
        public string $message,
    ) {
    }
}
