<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class JsonResponse
{
    public static function send(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    public static function sendPreview(
        string $token,
        string $expiresAt,
        iterable $results
    ): void {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Unable to create preview response stream.');
        }

        try {
            $prefix = [
                'token' => $token,
                'expires_at' => $expiresAt,
            ];

            fwrite(
                $stream,
                json_encode(
                    $prefix,
                    JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
                )
            );

            // Insert the rows property before the closing object brace.
            fseek($stream, -1, SEEK_CUR);
            fwrite($stream, ',"rows":[');

            $first = true;

            foreach ($results as $result) {
                $row = [
                    'line' => $result->inFileResult->validation->line,
                    'action' => $result->action,
                    'reason' => $result->reason,
                    'message' => $result->message,
                    'source' => $result->inFileResult->validation->sourceRow,
                ];

                if (!$first) {
                    fwrite($stream, ',');
                }

                fwrite(
                    $stream,
                    json_encode(
                        $row,
                        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
                    )
                );

                $first = false;
            }

            fwrite($stream, ']}' . PHP_EOL);

            rewind($stream);

            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');

            if (stream_copy_to_stream($stream, fopen('php://output', 'wb')) === false) {
                throw new RuntimeException('Unable to send preview response.');
            }
        } finally {
            fclose($stream);
        }
    }

    public static function sendApply(
        string $token,
        iterable $results,
        callable $onComplete
    ): void {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($stream === false) {
            throw new RuntimeException(
                'Unable to create import response stream.'
            );
        }

        try {
            fwrite(
                $stream,
                json_encode(
                    [
                        'token' => $token,
                        'status' => 'applied',
                    ],
                    JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
                )
            );

            fseek($stream, -1, SEEK_CUR);
            fwrite($stream, ',"rows":[');

            $first = true;

            foreach ($results as $result) {
                $row = [
                    'line' => $result->inFileResult->validation->line,
                    'action' => $result->action,
                    'reason' => $result->reason,
                    'message' => $result->message,
                    'source' => $result->inFileResult->validation->sourceRow,
                ];

                if (!$first) {
                    fwrite($stream, ',');
                }

                fwrite(
                    $stream,
                    json_encode(
                        $row,
                        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
                    )
                );

                $first = false;
            }

            fwrite($stream, ']}' . PHP_EOL);

            // The import generator has been fully consumed here.
            // Its database transaction should now be committed.
            $onComplete();

            rewind($stream);

            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');

            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException(
                    'Unable to open HTTP response output.'
                );
            }

            try {
                if (stream_copy_to_stream($stream, $output) === false) {
                    throw new RuntimeException(
                        'Unable to send import response.'
                    );
                }
            } finally {
                fclose($output);
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param callable(resource): void $write
     */
    public static function sendCsv(string $filename, callable $write): void
    {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Unable to create CSV response stream.');
        }

        try {
            $write($stream);
            rewind($stream);

            http_response_code(200);
            header('Content-Type: text/csv; charset=utf-8');
            header(
                'Content-Disposition: attachment; filename="' . $filename . '"'
            );

            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException(
                    'Unable to open HTTP response output.'
                );
            }

            try {
                if (stream_copy_to_stream($stream, $output) === false) {
                    throw new RuntimeException(
                        'Unable to send CSV response.'
                    );
                }
            } finally {
                fclose($output);
            }
        } finally {
            fclose($stream);
        }
    }
}