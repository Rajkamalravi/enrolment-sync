<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\CsvRow;
use Generator;
use Throwable;

final class CsvReader
{
    private const REQUIRED_COLUMNS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at',
    ];

    /**
     * Read CSV records one at a time.
     *
     * Data row numbering starts at 1, excluding the header.
     *
     * @return Generator<int, CsvRow>
     */
    public function read(string $filePath): Generator
    {
        if (!is_file($filePath)) {
            throw new CsvException('CSV file does not exist.');
        }

        if (!is_readable($filePath)) {
            throw new CsvException('CSV file is not readable.');
        }

        $handle = @fopen($filePath, 'rb');

        if ($handle === false) {
            throw new CsvException('Unable to open CSV file.');
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');

            if ($headers === false || $headers === [null]) {
                throw new CsvException('CSV file is empty or has no header.');
            }

            $headers = $this->normalizeHeaders($headers);

            $this->validateHeaders($headers);

            $expectedColumns = count($headers);
            $dataRow = 0;

            while (true) {
                try {
                    $values = fgetcsv($handle, null, ',', '"', '');
                } catch (Throwable $exception) {
                    throw new CsvException(
                        'Unable to parse CSV record.',
                        $dataRow + 1
                    );
                }

                if ($values === false) {
                    break;
                }

                $dataRow++;

                // Ignore empty records but retain their row position.
                if ($values === [null]) {
                    continue;
                }

                if (count($values) !== $expectedColumns) {
                    throw new CsvException(
                        sprintf(
                            'Expected %d columns, received %d.',
                            $expectedColumns,
                            count($values)
                        ),
                        $dataRow
                    );
                }

                $associativeValues = array_combine(
                    $headers,
                    array_map(
                        static fn (mixed $value): string =>
                        $value === null ? '' : (string) $value,
                        $values
                    )
                );

                if ($associativeValues === false) {
                    throw new CsvException(
                        'Unable to map CSV columns.',
                        $dataRow
                    );
                }

                yield new CsvRow(
                    line: $dataRow,
                    values: $associativeValues
                );
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<int, string|null> $headers
     * @return list<string>
     */
    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $index => $header) {
            $value = trim((string) $header);

            // Remove UTF-8 BOM from the first header.
            if ($index === 0) {
                $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
            }

            $normalized[] = strtolower($value);
        }

        return $normalized;
    }

    /**
     * @param list<string> $headers
     */
    private function validateHeaders(array $headers): void
    {
        if (count($headers) !== count(array_unique($headers))) {
            throw new CsvException('CSV contains duplicate column names.');
        }

        $missing = array_diff(self::REQUIRED_COLUMNS, $headers);

        if ($missing !== []) {
            throw new CsvException(
                sprintf(
                    'CSV is missing required columns: %s',
                    implode(', ', $missing)
                )
            );
        }
    }
}