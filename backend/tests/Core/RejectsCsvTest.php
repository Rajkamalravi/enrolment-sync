<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\RejectsCsv;
use App\DTO\DatabaseDiffResult;
use App\DTO\InFileResult;
use App\DTO\ValidationResult;
use PHPUnit\Framework\TestCase;

final class RejectsCsvTest extends TestCase
{
    private function makeResult(
        int $line,
        string $action,
        string $reason,
        string $message,
        array $source
    ): DatabaseDiffResult {
        return new DatabaseDiffResult(
            inFileResult: new InFileResult(
                validation: new ValidationResult(
                    line: $line,
                    enrolment: null,
                    reason: $reason,
                    message: $message,
                    sourceRow: $source
                ),
                action: $action,
                reason: $reason,
                message: $message
            ),
            action: $action,
            reason: $reason,
            message: $message,
            updatePerson: false
        );
    }

    public function test_exports_only_rejected_rows_with_source_columns(): void
    {
        $csv = RejectsCsv::render([
            $this->makeResult(
                line: 1,
                action: 'create',
                reason: 'ok',
                message: 'New enrolment.',
                source: [
                    'email' => 'new@example.com',
                    'first_name' => 'New',
                    'notes' => 'keep',
                ]
            ),
            $this->makeResult(
                line: 2,
                action: 'skip',
                reason: 'invalid_email',
                message: 'Invalid email address.',
                source: [
                    'email' => 'not-an-email',
                    'first_name' => 'Bad',
                    'notes' => 'Comma, "quote"',
                ]
            ),
            $this->makeResult(
                line: 3,
                action: 'conflict',
                reason: 'role_conflict_in_file',
                message: 'Conflicting roles.',
                source: [
                    'email' => 'conflict@example.com',
                    'first_name' => 'Conflict',
                    'notes' => '',
                ]
            ),
        ]);

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $lines = explode("\r\n", ltrim(substr($csv, 3)));

        self::assertSame(
            'line,action,reason,message,email,first_name,notes',
            $lines[0]
        );
        self::assertStringStartsWith(
            '2,skip,invalid_email,Invalid email address.,not-an-email,Bad,"Comma, ""quote"""',
            $lines[1]
        );
        self::assertStringStartsWith(
            '3,conflict,role_conflict_in_file,Conflicting roles.,conflict@example.com,Conflict,',
            $lines[2]
        );
        self::assertCount(4, $lines);
    }

    public function test_renders_base_header_when_there_are_no_rows(): void
    {
        self::assertSame(
            "\xEF\xBB\xBFline,action,reason,message\r\n",
            RejectsCsv::render([])
        );
    }
}
