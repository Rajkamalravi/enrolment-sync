<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\DatabaseDiffResult;
use RuntimeException;

final class RejectsCsv
{
    private const BASE_COLUMNS = [
        'line',
        'action',
        'reason',
        'message',
    ];

    /**
     * @param iterable<DatabaseDiffResult> $results
     * @param resource $output
     */
    public static function write(iterable $results, $output): void
    {
        if (!is_resource($output)) {
            throw new RuntimeException('Invalid rejects CSV output stream.');
        }

        $headerWritten = false;
        $sourceColumns = [];

        foreach ($results as $result) {
            if (!$headerWritten) {
                $sourceColumns = array_keys(
                    $result->inFileResult->validation->sourceRow
                );

                self::writeRecord(
                    $output,
                    array_merge(self::BASE_COLUMNS, $sourceColumns),
                    true
                );

                $headerWritten = true;
            }

            if (!self::isReject($result)) {
                continue;
            }

            $sourceRow = $result->inFileResult->validation->sourceRow;
            $record = [
                $result->inFileResult->validation->line,
                $result->action,
                $result->reason,
                $result->message,
            ];

            foreach ($sourceColumns as $column) {
                $record[] = $sourceRow[$column] ?? '';
            }

            self::writeRecord($output, $record);
        }

        if (!$headerWritten) {
            self::writeRecord($output, self::BASE_COLUMNS, true);
        }
    }

    /**
     * @param iterable<DatabaseDiffResult> $results
     */
    public static function render(iterable $results): string
    {
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Unable to create rejects CSV stream.');
        }

        try {
            self::write($results, $stream);
            rewind($stream);

            $contents = stream_get_contents($stream);

            if ($contents === false) {
                throw new RuntimeException('Unable to read rejects CSV stream.');
            }

            return $contents;
        } finally {
            fclose($stream);
        }
    }

    private static function isReject(DatabaseDiffResult $result): bool
    {
        return $result->action === 'skip' || $result->action === 'conflict';
    }

    /**
     * @param resource $output
     * @param list<string|int> $record
     */
    private static function writeRecord(
        $output,
        array $record,
        bool $withBom = false
    ): void {
        $line = implode(
            ',',
            array_map(
                static fn (string|int $value): string =>
                    self::escape((string) $value),
                $record
            )
        );

        $prefix = $withBom ? "\xEF\xBB\xBF" : '';

        if (fwrite($output, $prefix . $line . "\r\n") === false) {
            throw new RuntimeException('Unable to write rejects CSV.');
        }
    }

    private static function escape(string $value): string
    {
        if (preg_match('/[",\r\n]/', $value) === 1) {
            return '"' . str_replace('"', '""', $value) . '"';
        }

        return $value;
    }
}
