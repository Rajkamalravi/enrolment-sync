<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class ValidationResult
{
    public function __construct(
        public int $line,
        public ?ValidatedEnrolment $enrolment,
        public string $reason,
        public string $message,
    ) {
    }

    public function isValid(): bool
    {
        return $this->enrolment !== null;
    }
}
