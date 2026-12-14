<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\InFileDuplicateDetector;
use App\Core\RowValidator;
use App\DTO\CsvRow;
use PHPUnit\Framework\TestCase;

final class InFileDuplicateDetectorTest extends TestCase
{
    private RowValidator $validator;
    private InFileDuplicateDetector $detector;

    protected function setUp(): void
    {
        $this->validator = new RowValidator();
        $this->detector = new InFileDuplicateDetector();
    }

    private function makeRow(
        int $line,
        array $overrides = []
    ): CsvRow {
        $values = [
            'email' => 'john@example.com',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'course_code' => 'PHP101',
            'role' => 'student',
            'starts_at' => '2026-06-01T09:00:00',
            'ends_at' => '2026-06-30T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-05-20T10:00:00',
        ];

        return new CsvRow(
            line: $line,
            values: array_merge($values, $overrides)
        );
    }

    private function detectRows(array $rows): array
    {
        $results = [];

        foreach ($rows as $row) {
            $results[] = $this->validator->validate($row);
        }

        return iterator_to_array(
            $this->detector->detect($results),
            false
        );
    }

    public function test_first_valid_row_is_candidate(): void
    {
        $results = $this->detectRows([
            $this->makeRow(1),
        ]);

        self::assertCount(1, $results);
        self::assertSame('candidate', $results[0]->action);
        self::assertSame('ok', $results[0]->reason);
    }

    public function test_later_duplicate_is_skipped(): void
    {
        $results = $this->detectRows([
            $this->makeRow(1),
            $this->makeRow(2, [
                'source_updated_at' => '2026-05-21T10:00:00',
            ]),
        ]);

        self::assertSame('candidate', $results[0]->action);
        self::assertSame('skip', $results[1]->action);
        self::assertSame('duplicate_in_file', $results[1]->reason);
    }

    public function test_older_duplicate_is_stale(): void
    {
        $results = $this->detectRows([
            $this->makeRow(1, [
                'source_updated_at' => '2026-05-21T10:00:00',
            ]),
            $this->makeRow(2, [
                'source_updated_at' => '2026-05-20T10:00:00',
            ]),
        ]);

        self::assertSame('candidate', $results[0]->action);
        self::assertSame('skip', $results[1]->action);
        self::assertSame('stale_source', $results[1]->reason);
    }

    public function test_every_row_with_different_roles_conflicts(): void
    {
        $results = $this->detectRows([
            $this->makeRow(1, ['role' => 'student']),
            $this->makeRow(2, ['role' => 'teacher']),
            $this->makeRow(3, ['role' => 'student']),
        ]);

        foreach ($results as $result) {
            self::assertSame('conflict', $result->action);
            self::assertSame(
                'role_conflict_in_file',
                $result->reason
            );
        }
    }

    public function test_invalid_rows_do_not_create_role_conflicts(): void
    {
        $results = $this->detectRows([
            $this->makeRow(1, ['role' => 'student']),
            $this->makeRow(2, [
                'role' => 'teacher',
                'status' => 'unknown',
            ]),
        ]);

        self::assertSame('candidate', $results[0]->action);
        self::assertSame('skip', $results[1]->action);
        self::assertSame('missing_field', $results[1]->reason);
    }

    public function test_original_row_order_is_preserved(): void
    {
        $results = $this->detectRows([
            $this->makeRow(10),
            $this->makeRow(20, [
                'email' => 'jane@example.com',
            ]),
            $this->makeRow(30, [
                'email' => 'john@example.com',
            ]),
        ]);

        self::assertSame(
            [10, 20, 30],
            array_map(
                static fn ($result): int => $result->validation->line,
                $results
            )
        );
    }
}