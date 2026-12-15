<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\CsvFileTypeValidator;
use PHPUnit\Framework\TestCase;

final class CsvFileTypeValidatorTest extends TestCase
{
    private string $filePath;
    private CsvFileTypeValidator $validator;

    protected function setUp(): void
    {
        $this->filePath = tempnam(sys_get_temp_dir(), 'enrolment-sync-');
        $this->validator = new CsvFileTypeValidator();
    }

    protected function tearDown(): void
    {
        if (is_file($this->filePath)) {
            unlink($this->filePath);
        }
    }

    public function test_accepts_csv_content(): void
    {
        file_put_contents(
            $this->filePath,
            "email,first_name,last_name\njohn@example.com,John,Smith\n"
        );

        self::assertTrue($this->validator->isValid($this->filePath));
    }

    public function test_rejects_non_csv_content(): void
    {
        file_put_contents(
            $this->filePath,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n"
        );

        self::assertFalse($this->validator->isValid($this->filePath));
    }

    public function test_rejects_binary_content(): void
    {
        file_put_contents($this->filePath, "email,first_name\n\0\1\2\3");

        self::assertFalse($this->validator->isValid($this->filePath));
    }

    public function test_rejects_missing_file(): void
    {
        self::assertFalse(
            $this->validator->isValid($this->filePath . '-missing')
        );
    }
}
