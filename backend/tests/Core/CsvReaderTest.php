<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\CsvException;
use App\Core\CsvReader;
use PHPUnit\Framework\TestCase;

final class CsvReaderTest extends TestCase
{
    private string $filePath;

    protected function setUp(): void
    {
        $this->filePath = tempnam(
            sys_get_temp_dir(),
            'enrolment-sync-'
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->filePath)) {
            unlink($this->filePath);
        }
    }

    public function testReadsCsvRecords(): void
    {
        file_put_contents(
            $this->filePath,
            "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
            . "john@example.com,John,Smith,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00\n"
        );

        $reader = new CsvReader();

        $rows = iterator_to_array(
            $reader->read($this->filePath)
        );

        self::assertCount(1, $rows);
        self::assertSame(1, $rows[0]->line);
        self::assertSame(
            'john@example.com',
            $rows[0]->get('email')
        );
    }

    public function testSupportsUtf8Bom(): void
    {
        $csv = "\xEF\xBB\xBF"
            . "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
            . "john@example.com,John,Smith,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00\n";

        file_put_contents($this->filePath, $csv);

        $reader = new CsvReader();

        $rows = iterator_to_array(
            $reader->read($this->filePath)
        );

        self::assertCount(1, $rows);
        self::assertSame(
            'john@example.com',
            $rows[0]->get('email')
        );
    }

    public function testIgnoresAdditionalColumns(): void
    {
        $csv = "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n"
            . "john@example.com,John,Smith,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00,Extra note\n";

        file_put_contents($this->filePath, $csv);

        $reader = new CsvReader();

        $rows = iterator_to_array(
            $reader->read($this->filePath)
        );

        self::assertSame(
            'Extra note',
            $rows[0]->get('notes')
        );
    }

    public function testSupportsQuotedCommas(): void
    {
        $csv = "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
            . "john@example.com,\"John, Jr.\",Smith,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00\n";

        file_put_contents($this->filePath, $csv);

        $reader = new CsvReader();

        $rows = iterator_to_array(
            $reader->read($this->filePath)
        );

        self::assertSame(
            'John, Jr.',
            $rows[0]->get('first_name')
        );
    }

    public function testRejectsMissingRequiredHeaders(): void
    {
        file_put_contents(
            $this->filePath,
            "email,first_name,last_name\n"
        );

        $this->expectException(CsvException::class);
        $this->expectExceptionMessage('missing required columns');

        iterator_to_array(
            (new CsvReader())->read($this->filePath)
        );
    }

    public function testRejectsDuplicateHeaders(): void
    {
        file_put_contents(
            $this->filePath,
            "email,email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
        );

        $this->expectException(CsvException::class);
        $this->expectExceptionMessage('duplicate column names');

        iterator_to_array(
            (new CsvReader())->read($this->filePath)
        );
    }

    public function testReportsIncorrectColumnCount(): void
    {
        $csv = "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
            . "john@example.com,John,Smith\n";

        file_put_contents($this->filePath, $csv);

        try {
            iterator_to_array(
                (new CsvReader())->read($this->filePath)
            );

            self::fail('Expected CsvException was not thrown.');
        } catch (CsvException $exception) {
            self::assertSame(1, $exception->csvLine);
            self::assertStringContainsString(
                'Expected 9 columns',
                $exception->getMessage()
            );
        }
    }

    public function testRejectsMissingFile(): void
    {
        $this->expectException(CsvException::class);
        $this->expectExceptionMessage('does not exist');

        iterator_to_array(
            (new CsvReader())->read(
                $this->filePath . '-missing'
            )
        );
    }
}