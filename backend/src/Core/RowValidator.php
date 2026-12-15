<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\CsvRow;
use App\DTO\ValidatedEnrolment;
use App\DTO\ValidationResult;
use Normalizer;

final class RowValidator
{
    private const ROLES = [
        'student',
        'teacher',
        'assistant',
    ];

    private const STATUSES = [
        'active',
        'suspended',
    ];

    public function validate(CsvRow $row): ValidationResult
    {
        $email = strtolower(trim($row->get('email')));
        $firstName = $this->normalizeName($row->get('first_name'));
        $lastName = $this->normalizeName($row->get('last_name'));
        $courseCode = strtoupper(trim($row->get('course_code')));
        $role = strtolower(trim($row->get('role')));
        $status = strtolower(trim($row->get('status')));

        $required = [
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'course_code' => $courseCode,
            'role' => $role,
            'starts_at' => trim($row->get('starts_at')),
            'ends_at' => trim($row->get('ends_at')),
            'status' => $status,
            'source_updated_at' => trim($row->get('source_updated_at')),
        ];

        foreach ($required as $field => $value) {
            if ($value === '') {
                return $this->invalid(
                    $row,
                    'missing_field',
                    "Required field '{$field}' is empty."
                );
            }
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->invalid(
                $row,
                'invalid_email',
                'Invalid email address.'
            );
        }

        if (!in_array($role, self::ROLES, true)) {
            return $this->invalid(
                $row,
                'missing_field',
                'Unsupported role value.'
            );
        }

        if (!in_array($status, self::STATUSES, true)) {
            return $this->invalid(
                $row,
                'missing_field',
                'Unsupported status value.'
            );
        }

        $startsAt = LocalDateTimeParser::parseToUtc(
            $required['starts_at']
        );

        $endsAt = LocalDateTimeParser::parseToUtc(
            $required['ends_at']
        );

        $sourceUpdatedAt = LocalDateTimeParser::parseToUtc(
            $required['source_updated_at']
        );

        if (
            $startsAt === null ||
            $endsAt === null ||
            $sourceUpdatedAt === null
        ) {
            return $this->invalid(
                $row,
                'bad_date',
                'One or more timestamps are invalid.'
            );
        }

        if ($endsAt < $startsAt) {
            return $this->invalid(
                $row,
                'ends_before_start',
                'End date cannot be earlier than start date.'
            );
        }

        return new ValidationResult(
            line: $row->line,
            enrolment: new ValidatedEnrolment(
                line: $row->line,
                email: $email,
                firstName: $firstName,
                lastName: $lastName,
                courseCode: $courseCode,
                role: $role,
                startsAtUtc: $startsAt,
                endsAtUtc: $endsAt,
                status: $status,
                sourceUpdatedAtUtc: $sourceUpdatedAt,
            ),
            reason: 'ok',
            message: 'Row is valid.',
            sourceRow: $row->values
        );
    }

    private function normalizeName(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        if ($normalized !== false) {
            $value = $normalized;
        }

        $value = trim($value);

        $normalized = preg_replace('/\s+/u', ' ', $value);

        return $normalized ?? $value;
    }

    private function invalid(
        CsvRow $row,
        string $reason,
        string $message
    ): ValidationResult {
        return new ValidationResult(
            line: $row->line,
            enrolment: null,
            reason: $reason,
            message: $message,
            sourceRow: $row->values
        );
    }
}
