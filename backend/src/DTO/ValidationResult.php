<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class ValidationResult
{
    /**
     * @param array<string, string> $sourceRow
     */
    public function __construct(
        public int $line,
        public ?ValidatedEnrolment $enrolment,
        public string $reason,
        public string $message,
        public array $sourceRow = [],
    ) {
    }

    public function isValid(): bool
    {
        return $this->enrolment !== null;
    }
}
