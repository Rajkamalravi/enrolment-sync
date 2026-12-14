<?php

declare(strict_types=1);

namespace App\Cli;

use App\DTO\DatabaseDiffResult;
use JsonException;
use RuntimeException;

final class ImportOutput
{
    private $outputStream;

    /**
     * @param resource|null $outputStream
     */
    public function __construct($outputStream = null)
    {
        $this->outputStream = $outputStream ?? STDOUT;
    }

    /**
     * @param iterable<DatabaseDiffResult> $results
     */
    public function writeJson(iterable $results): void
    {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Unable to create JSON output stream.');
        }

        try {
            fwrite($stream, '{"rows":[');

            $first = true;

            foreach ($results as $result) {
                $row = [
                    'line' => $result->inFileResult->validation->line,
                    'action' => $result->action,
                    'reason' => $result->reason,
                ];

                $json = json_encode($row, JSON_THROW_ON_ERROR);

                if (!$first) {
                    fwrite($stream, ',');
                }

                fwrite($stream, $json);
                $first = false;
            }

            fwrite($stream, "]}\n");
            rewind($stream);

            if (stream_copy_to_stream($stream, $this->outputStream) === false) {
                throw new RuntimeException('Unable to write JSON output.');
            }
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                'Failed to generate complete JSON output.',
                previous: $exception
            );
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param iterable<DatabaseDiffResult> $results
     */
    public function writeText(iterable $results): void
    {
        printf(
            "%-10s %-12s %-24s %s\n",
            'LINE',
            'ACTION',
            'REASON',
            'MESSAGE'
        );

        foreach ($results as $result) {
            printf(
                "%-10d %-12s %-24s %s\n",
                $result->inFileResult->validation->line,
                $result->action,
                $result->reason,
                $result->message
            );
        }
    }
}
