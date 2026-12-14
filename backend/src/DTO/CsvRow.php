<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class CsvRow
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(
        public int $line,
        public array $values
    ) {
    }

    public function get(string $column): string
    {
        return $this->values[$column] ?? '';
    }
}
