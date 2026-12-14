<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\DatabaseDiffer;
use App\Core\RowValidator;
use App\DTO\CsvRow;
use App\DTO\InFileResult;
use PDO;
use PHPUnit\Framework\TestCase;

final class DatabaseDifferTest extends TestCase
{
    private PDO $pdo;
    private DatabaseDiffer $differ;
    private RowValidator $validator;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec(
            'CREATE TABLE people (
                id INTEGER PRIMARY KEY,
                email TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                profile_source_updated_at TEXT
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE courses (
                id INTEGER PRIMARY KEY,
                course_code TEXT NOT NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE enrolments (
                id INTEGER PRIMARY KEY,
                person_id INTEGER NOT NULL,
                course_id INTEGER NOT NULL,
                role TEXT NOT NULL,
                starts_at TEXT NOT NULL,
                ends_at TEXT NOT NULL,
                status TEXT NOT NULL,
                source_updated_at TEXT NOT NULL
            )'
        );

        $this->differ = new DatabaseDiffer();
        $this->validator = new RowValidator();
    }

    private function candidate(array $overrides = []): InFileResult
    {
        $values = array_merge([
            'email' => 'john@example.com',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'course_code' => 'PHP101',
            'role' => 'student',
            'starts_at' => '2026-06-01T09:00:00',
            'ends_at' => '2026-06-30T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-05-20T10:00:00',
        ], $overrides);

        $validation = $this->validator->validate(
            new CsvRow(2, $values)
        );

        self::assertTrue($validation->isValid());

        return new InFileResult(
            validation: $validation,
            action: 'candidate',
            reason: 'ok',
            message: 'Candidate row.'
        );
    }

    private function seedExisting(
        string $sourceUpdatedAt = '2026-05-19 22:00:00.000000',
        string $firstName = 'John',
        string $lastName = 'Smith',
        string $profileUpdatedAt = '2026-05-19 22:00:00.000000',
        string $status = 'active'
    ): void {
        $this->pdo->exec(
            "INSERT INTO people
                (id, email, first_name, last_name, profile_source_updated_at)
             VALUES
                (1, 'john@example.com', '$firstName', '$lastName', '$profileUpdatedAt')"
        );

        $this->pdo->exec(
            "INSERT INTO courses (id, course_code)
             VALUES (1, 'PHP101')"
        );

        $this->pdo->exec(
            "INSERT INTO enrolments
                (id, person_id, course_id, role, starts_at, ends_at, status, source_updated_at)
             VALUES
                (1, 1, 1, 'student',
                 '2026-05-31 21:00:00.000000',
                 '2026-06-30 05:00:00.000000',
                 '$status', '$sourceUpdatedAt')"
        );
    }

    private function compare(InFileResult $candidate): array
    {
        return iterator_to_array(
            $this->differ->compare($this->pdo, [$candidate]),
            false
        );
    }

    public function test_missing_enrolment_is_create(): void
    {
        $results = $this->compare($this->candidate());

        self::assertSame('create', $results[0]->action);
        self::assertTrue($results[0]->updatePerson);
    }

    public function test_matching_enrolment_is_unchanged(): void
    {
        $this->seedExisting();

        $results = $this->compare($this->candidate());

        self::assertSame('unchanged', $results[0]->action);
        self::assertFalse($results[0]->updatePerson);
    }

    public function test_older_source_is_skipped(): void
    {
        $this->seedExisting(
            sourceUpdatedAt: '2026-05-20 22:00:00.000000'
        );

        $results = $this->compare($this->candidate());

        self::assertSame('skip', $results[0]->action);
        self::assertSame('stale_source', $results[0]->reason);
    }

    public function test_newer_source_with_changed_status_is_update(): void
    {
        $this->seedExisting();

        $results = $this->compare(
            $this->candidate([
                'source_updated_at' => '2026-05-22T10:00:00',
                'status' => 'suspended',
            ])
        );

        self::assertSame('update', $results[0]->action);
    }

    public function test_newer_person_profile_is_updated(): void
    {
        $this->seedExisting(
            firstName: 'Jonathan',
            profileUpdatedAt: '2026-05-19 10:00:00.000000'
        );

        $results = $this->compare($this->candidate());

        self::assertSame('update', $results[0]->action);
        self::assertTrue($results[0]->updatePerson);
    }
}
