<?php

declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\ImportApplier;
use App\Core\RowValidator;
use App\DTO\CsvRow;
use App\DTO\DatabaseDiffResult;
use App\DTO\InFileResult;
use PDO;
use PHPUnit\Framework\TestCase;

final class ImportApplierTest extends TestCase
{
    private PDO $pdo;
    private ImportApplier $applier;
    private RowValidator $validator;

    protected function setUp(): void
    {
        $this->pdo = new PDO(
            sprintf(
                'pgsql:host=%s;port=%s;dbname=%s',
                getenv('DB_HOST') ?: 'db',
                getenv('DB_PORT') ?: '5432',
                getenv('DB_NAME') ?: 'sync'
            ),
            getenv('DB_USER') ?: 'sync',
            getenv('DB_PASSWORD') ?: 'sync',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        $this->pdo->exec(
            'CREATE TEMP TABLE people (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                email VARCHAR(254) NOT NULL UNIQUE,
                first_name VARCHAR(100) NOT NULL,
                last_name VARCHAR(100) NOT NULL,
                profile_source_updated_at TIMESTAMPTZ,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TEMP TABLE courses (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                course_code VARCHAR(100) NOT NULL UNIQUE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TEMP TABLE enrolments (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                person_id BIGINT NOT NULL REFERENCES people(id),
                course_id BIGINT NOT NULL REFERENCES courses(id),
                role VARCHAR(20) NOT NULL,
                starts_at TIMESTAMPTZ NOT NULL,
                ends_at TIMESTAMPTZ NOT NULL,
                status VARCHAR(20) NOT NULL,
                source_updated_at TIMESTAMPTZ NOT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (person_id, course_id)
            )'
        );

        $this->applier = new ImportApplier();
        $this->validator = new RowValidator();
    }

    private function makeResult(
        string $sourceUpdatedAt = '2026-05-20T10:00:00',
        string $status = 'active'
    ): DatabaseDiffResult {
        $validation = $this->validator->validate(
            new CsvRow(2, [
                'email' => 'john@example.com',
                'first_name' => 'John',
                'last_name' => 'Smith',
                'course_code' => 'PHP101',
                'role' => 'student',
                'starts_at' => '2026-06-01T09:00:00',
                'ends_at' => '2026-06-30T17:00:00',
                'status' => $status,
                'source_updated_at' => $sourceUpdatedAt,
            ])
        );

        self::assertTrue($validation->isValid());

        $inFile = new InFileResult(
            validation: $validation,
            action: 'candidate',
            reason: 'ok',
            message: 'Candidate row.'
        );

        return new DatabaseDiffResult(
            inFileResult: $inFile,
            action: 'create',
            reason: 'ok',
            message: 'New enrolment.',
            updatePerson: true
        );
    }

    private function apply(DatabaseDiffResult $result): array
    {
        return iterator_to_array(
            $this->applier->apply($this->pdo, [$result]),
            false
        );
    }

    public function test_creates_person_course_and_enrolment(): void
    {
        $this->apply($this->makeResult());

        self::assertSame(
            1,
            (int) $this->pdo->query(
                'SELECT COUNT(*) FROM people'
            )->fetchColumn()
        );

        self::assertSame(
            1,
            (int) $this->pdo->query(
                'SELECT COUNT(*) FROM courses'
            )->fetchColumn()
        );

        self::assertSame(
            1,
            (int) $this->pdo->query(
                'SELECT COUNT(*) FROM enrolments'
            )->fetchColumn()
        );
    }

    public function test_identical_second_apply_does_not_change_updated_at(): void
    {
        $this->apply($this->makeResult());

        $this->pdo->exec(
            "UPDATE enrolments
             SET updated_at = '2020-01-01 00:00:00+00'"
        );

        $this->apply($this->makeResult());

        $updatedAt = $this->pdo->query(
            'SELECT updated_at::text FROM enrolments'
        )->fetchColumn();

        self::assertStringStartsWith('2020-01-01', $updatedAt);
    }

    public function test_newer_source_updates_enrolment(): void
    {
        $this->apply($this->makeResult());

        $this->apply(
            $this->makeResult(
                sourceUpdatedAt: '2026-05-22T10:00:00',
                status: 'suspended'
            )
        );

        $status = $this->pdo->query(
            'SELECT status FROM enrolments'
        )->fetchColumn();

        self::assertSame('suspended', $status);
    }

    public function test_older_source_cannot_overwrite_existing_enrolment(): void
    {
        $this->apply(
            $this->makeResult(
                sourceUpdatedAt: '2026-05-22T10:00:00',
                status: 'suspended'
            )
        );

        $this->apply(
            $this->makeResult(
                sourceUpdatedAt: '2026-05-20T10:00:00',
                status: 'active'
            )
        );

        $status = $this->pdo->query(
            'SELECT status FROM enrolments'
        )->fetchColumn();

        self::assertSame('suspended', $status);
    }
}
