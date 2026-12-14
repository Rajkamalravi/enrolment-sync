<?php

declare(strict_types=1);

namespace App\Tests\Cli;

use App\Cli\ImportOutput;
use App\Core\RowValidator;
use App\DTO\CsvRow;
use App\DTO\DatabaseDiffResult;
use App\DTO\InFileResult;
use PHPUnit\Framework\TestCase;

final class ImportOutputTest extends TestCase
{
    private function makeResult(
        int $line,
        string $action,
        string $reason
    ): DatabaseDiffResult {
        $validation = (new RowValidator())->validate(
            new CsvRow($line, [
                'email' => 'john@example.com',
                'first_name' => 'John',
                'last_name' => 'Smith',
                'course_code' => 'PHP101',
                'role' => 'student',
                'starts_at' => '2026-06-01T09:00:00',
                'ends_at' => '2026-06-30T17:00:00',
                'status' => 'active',
                'source_updated_at' => '2026-05-20T10:00:00',
            ])
        );

        $inFile = new InFileResult(
            validation: $validation,
            action: $action,
            reason: $reason,
            message: 'Test result.'
        );

        return new DatabaseDiffResult(
            inFileResult: $inFile,
            action: $action,
            reason: $reason,
            message: 'Test result.',
            updatePerson: false
        );
    }

    public function test_json_output_has_required_shape(): void
    {
        $stream = fopen('php://temp', 'w+b');
        $output = new ImportOutput($stream);

        $output->writeJson([
            $this->makeResult(2, 'create', 'ok'),
            $this->makeResult(3, 'skip', 'invalid_email'),
        ]);

        rewind($stream);
        $json = stream_get_contents($stream);
        fclose($stream);

        self::assertIsString($json);

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([
            'rows' => [
                [
                    'line' => 2,
                    'action' => 'create',
                    'reason' => 'ok',
                ],
                [
                    'line' => 3,
                    'action' => 'skip',
                    'reason' => 'invalid_email',
                ],
            ],
        ], $decoded);
    }

    public function test_json_output_can_stream_empty_results(): void
    {
        $stream = fopen('php://temp', 'w+b');
        $output = new ImportOutput($stream);

        $output->writeJson([]);

        rewind($stream);
        $json = stream_get_contents($stream);
        fclose($stream);

        self::assertSame("{\"rows\":[]}\n", $json);
    }
}
