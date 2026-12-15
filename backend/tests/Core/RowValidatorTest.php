<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\RowValidator;
use App\DTO\CsvRow;
use PHPUnit\Framework\TestCase;

final class RowValidatorTest extends TestCase
{
    private RowValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new RowValidator();
    }

    private function makeRow(array $overrides = []): CsvRow
    {
        $values = [
            'email' => ' JOHN@EXAMPLE.COM ',
            'first_name' => '  John   Michael ',
            'last_name' => " O'Brien ",
            'course_code' => ' php101 ',
            'role' => ' STUDENT ',
            'starts_at' => '2026-06-01T09:00:00',
            'ends_at' => '2026-06-30T17:00:00',
            'status' => ' ACTIVE ',
            'source_updated_at' => '2026-05-20T10:00:00',
        ];

        return new CsvRow(
            line: 2,
            values: array_merge($values, $overrides)
        );
    }

    public function test_valid_row_is_normalized(): void
    {
        $result = $this->validator->validate($this->makeRow());

        self::assertTrue($result->isValid());
        self::assertSame('ok', $result->reason);

        $enrolment = $result->enrolment;

        self::assertNotNull($enrolment);
        self::assertSame('john@example.com', $enrolment->email);
        self::assertSame('John Michael', $enrolment->firstName);
        self::assertSame("O'Brien", $enrolment->lastName);
        self::assertSame('PHP101', $enrolment->courseCode);
        self::assertSame('student', $enrolment->role);
        self::assertSame('active', $enrolment->status);
        self::assertSame('UTC', $enrolment->startsAtUtc->getTimezone()->getName());
        self::assertSame(
            ' JOHN@EXAMPLE.COM ',
            $result->sourceRow['email']
        );
    }

    public function test_names_are_normalized_to_unicode_nfc(): void
    {
        $result = $this->validator->validate(
            $this->makeRow([
                'first_name' => "  Jose\u{0301}   Mari\u{0301}a ",
                'last_name' => " N\u{0303}unez ",
            ])
        );

        self::assertTrue($result->isValid());
        self::assertNotNull($result->enrolment);
        self::assertSame(
            "Jos\u{00E9} Mar\u{00ED}a",
            $result->enrolment->firstName
        );
        self::assertSame(
            "\u{00D1}unez",
            $result->enrolment->lastName
        );
    }

    public function test_invalid_email_is_rejected(): void
    {
        $result = $this->validator->validate(
            $this->makeRow(['email' => 'invalid-email'])
        );

        self::assertFalse($result->isValid());
        self::assertSame('invalid_email', $result->reason);
        self::assertSame('invalid-email', $result->sourceRow['email']);
    }

    public function test_missing_required_field_is_rejected(): void
    {
        $result = $this->validator->validate(
            $this->makeRow(['first_name' => ''])
        );

        self::assertFalse($result->isValid());
        self::assertSame('missing_field', $result->reason);
    }

    public function test_invalid_date_is_rejected(): void
    {
        $result = $this->validator->validate(
            $this->makeRow(['starts_at' => 'not-a-date'])
        );

        self::assertFalse($result->isValid());
        self::assertSame('bad_date', $result->reason);
    }

    public function test_end_before_start_is_rejected(): void
    {
        $result = $this->validator->validate(
            $this->makeRow([
                'starts_at' => '2026-06-30T17:00:00',
                'ends_at' => '2026-06-01T09:00:00',
            ])
        );

        self::assertFalse($result->isValid());
        self::assertSame('ends_before_start', $result->reason);
    }

    public function test_nonexistent_auckland_dst_time_is_rejected(): void
    {
        $result = $this->validator->validate(
            $this->makeRow([
                'starts_at' => '2026-09-27T02:30:00',
            ])
        );

        self::assertFalse($result->isValid());
        self::assertSame('bad_date', $result->reason);
    }
}
