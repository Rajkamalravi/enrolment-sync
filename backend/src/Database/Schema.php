<?php

declare(strict_types=1);

namespace App\Database;

use PDO;

final class Schema
{
    public static function create(PDO $pdo): void
    {
        $statements = [
            // Courses must exist before enrolments.
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS courses (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                course_code VARCHAR(100) NOT NULL UNIQUE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

                CONSTRAINT courses_code_not_empty
                    CHECK (course_code <> ''),

                CONSTRAINT courses_code_normalized
                    CHECK (course_code = UPPER(BTRIM(course_code)))
            )
            SQL,

            // One record per normalized email address.
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS people (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                email VARCHAR(254) NOT NULL UNIQUE,
                first_name VARCHAR(150) NOT NULL,
                last_name VARCHAR(150) NOT NULL,
                profile_source_updated_at TIMESTAMPTZ NOT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

                CONSTRAINT people_email_not_empty
                    CHECK (email <> ''),

                CONSTRAINT people_email_normalized
                    CHECK (email = LOWER(BTRIM(email))),

                CONSTRAINT people_first_name_not_empty
                    CHECK (BTRIM(first_name) <> ''),

                CONSTRAINT people_last_name_not_empty
                    CHECK (BTRIM(last_name) <> '')
            )
            SQL,

            // One enrolment per person and course.
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS enrolments (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

                person_id BIGINT NOT NULL
                    REFERENCES people(id) ON DELETE RESTRICT,

                course_id BIGINT NOT NULL
                    REFERENCES courses(id) ON DELETE RESTRICT,

                role VARCHAR(20) NOT NULL,
                starts_at TIMESTAMPTZ NOT NULL,
                ends_at TIMESTAMPTZ NOT NULL,
                status VARCHAR(20) NOT NULL,
                source_updated_at TIMESTAMPTZ NOT NULL,

                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

                CONSTRAINT enrolments_person_course_unique
                    UNIQUE (person_id, course_id),

                CONSTRAINT enrolments_valid_role
                    CHECK (role IN ('student', 'teacher', 'assistant')),

                CONSTRAINT enrolments_valid_status
                    CHECK (status IN ('active', 'suspended')),

                CONSTRAINT enrolments_valid_dates
                    CHECK (ends_at >= starts_at)
            )
            SQL,

            'CREATE INDEX IF NOT EXISTS idx_enrolments_person_id
                ON enrolments(person_id)',

            'CREATE INDEX IF NOT EXISTS idx_enrolments_course_id
                ON enrolments(course_id)',

            'CREATE INDEX IF NOT EXISTS idx_enrolments_source_updated_at
                ON enrolments(source_updated_at)',
        ];

        $pdo->beginTransaction();

        try {
            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }
}