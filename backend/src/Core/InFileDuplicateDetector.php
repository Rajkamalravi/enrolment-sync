<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\InFileResult;
use App\DTO\ValidationResult;
use Generator;
use PDO;
use RuntimeException;

final class InFileDuplicateDetector
{
    /**
     * @param iterable<ValidationResult> $results
     * @return Generator<int, InFileResult>
     */
    public function detect(iterable $results): Generator
    {
        $databasePath = tempnam(sys_get_temp_dir(), 'enrolment-sync-');

        if ($databasePath === false) {
            throw new RuntimeException(
                'Unable to create temporary staging database.'
            );
        }

        $pdo = null;

        try {
            $pdo = new PDO('sqlite:' . $databasePath);

            $pdo->setAttribute(
                PDO::ATTR_ERRMODE,
                PDO::ERRMODE_EXCEPTION
            );

            $pdo->setAttribute(
                PDO::ATTR_DEFAULT_FETCH_MODE,
                PDO::FETCH_ASSOC
            );

            $pdo->exec('PRAGMA journal_mode = DELETE');
            $pdo->exec('PRAGMA synchronous = NORMAL');

            $pdo->exec(
                'CREATE TABLE staged_rows (
                    line INTEGER PRIMARY KEY,
                    is_valid INTEGER NOT NULL,
                    email TEXT,
                    course_code TEXT,
                    role TEXT,
                    source_updated_at_utc TEXT,
                    payload BLOB NOT NULL,
                    action TEXT NOT NULL,
                    reason TEXT NOT NULL,
                    message TEXT NOT NULL
                )'
            );

            $insert = $pdo->prepare(
                'INSERT INTO staged_rows (
                    line,
                    is_valid,
                    email,
                    course_code,
                    role,
                    source_updated_at_utc,
                    payload,
                    action,
                    reason,
                    message
                ) VALUES (
                    :line,
                    :is_valid,
                    :email,
                    :course_code,
                    :role,
                    :source_updated_at_utc,
                    :payload,
                    :action,
                    :reason,
                    :message
                )'
            );

            $pdo->beginTransaction();

            foreach ($results as $result) {
                $enrolment = $result->enrolment;

                $insert->execute([
                    'line' => $result->line,
                    'is_valid' => $result->isValid() ? 1 : 0,
                    'email' => $enrolment?->email,
                    'course_code' => $enrolment?->courseCode,
                    'role' => $enrolment?->role,
                    'source_updated_at_utc' => $enrolment?->sourceUpdatedAtUtc
                        ->format('Y-m-d\TH:i:s.u\Z'),
                    'payload' => serialize($result),
                    'action' => $result->isValid() ? 'candidate' : 'skip',
                    'reason' => $result->reason,
                    'message' => $result->message,
                ]);
            }

            $pdo->commit();

            $pdo->exec(
                'CREATE INDEX idx_staged_identity
                 ON staged_rows(email, course_code, role, line)'
            );

            // Mark every valid row in a multi-role email/course group
            // as a role conflict.
            $pdo->exec(
                "UPDATE staged_rows
                 SET
                    action = 'conflict',
                    reason = 'role_conflict_in_file',
                    message = 'The same email and course have different roles in this file.'
                 WHERE is_valid = 1
                   AND EXISTS (
                       SELECT 1
                       FROM staged_rows grouped
                       WHERE grouped.email = staged_rows.email
                         AND grouped.course_code = staged_rows.course_code
                         AND grouped.is_valid = 1
                       GROUP BY grouped.email, grouped.course_code
                       HAVING COUNT(DISTINCT grouped.role) > 1
                   )"
            );

            // For same-role duplicates, keep the first valid row as
            // the candidate. Compare later timestamps with that first row.
            $pdo->exec(
                "WITH ranked AS (
                    SELECT
                        line,
                        source_updated_at_utc,
                        ROW_NUMBER() OVER (
                            PARTITION BY email, course_code, role
                            ORDER BY line
                        ) AS row_number,
                        FIRST_VALUE(source_updated_at_utc) OVER (
                            PARTITION BY email, course_code, role
                            ORDER BY line
                        ) AS first_timestamp
                    FROM staged_rows
                    WHERE is_valid = 1
                )
                UPDATE staged_rows
                SET
                    action = 'skip',
                    reason = (
                        SELECT CASE
                            WHEN ranked.source_updated_at_utc
                                 < ranked.first_timestamp
                            THEN 'stale_source'
                            ELSE 'duplicate_in_file'
                        END
                        FROM ranked
                        WHERE ranked.line = staged_rows.line
                    ),
                    message = (
                        SELECT CASE
                            WHEN ranked.source_updated_at_utc
                                 < ranked.first_timestamp
                            THEN 'Duplicate row has an older source timestamp than the first occurrence.'
                            ELSE 'Duplicate email, course and role in this file.'
                        END
                        FROM ranked
                        WHERE ranked.line = staged_rows.line
                    )
                WHERE line IN (
                    SELECT line
                    FROM ranked
                    WHERE row_number > 1
                )"
            );

            // Role conflicts take precedence over duplicate classification.
            // The role-conflict update above is applied first, and duplicate
            // classification must not overwrite those rows.
            $pdo->exec(
                "UPDATE staged_rows
                 SET
                    action = 'conflict',
                    reason = 'role_conflict_in_file',
                    message = 'The same email and course have different roles in this file.'
                 WHERE is_valid = 1
                   AND EXISTS (
                       SELECT 1
                       FROM staged_rows grouped
                       WHERE grouped.email = staged_rows.email
                         AND grouped.course_code = staged_rows.course_code
                         AND grouped.is_valid = 1
                       GROUP BY grouped.email, grouped.course_code
                       HAVING COUNT(DISTINCT grouped.role) > 1
                   )"
            );

            $select = $pdo->query(
                'SELECT payload, action, reason, message
                 FROM staged_rows
                 ORDER BY line'
            );

            while ($record = $select->fetch()) {
                $validation = unserialize(
                    $record['payload'],
                    ['allowed_classes' => true]
                );

                if (!$validation instanceof ValidationResult) {
                    throw new RuntimeException(
                        'Invalid validation result in temporary staging database.'
                    );
                }

                yield new InFileResult(
                    validation: $validation,
                    action: $record['action'],
                    reason: $record['reason'],
                    message: $record['message']
                );
            }
        } finally {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pdo = null;

            if (is_file($databasePath)) {
                unlink($databasePath);
            }
        }
    }
}
