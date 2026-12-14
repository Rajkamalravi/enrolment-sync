<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class DatabaseDiffResult
{
    public function __construct(
        public InFileResult $inFileResult,
        public string $action,
        public string $reason,
        public string $message,
        public bool $updatePerson,
    ) {
    }
}
