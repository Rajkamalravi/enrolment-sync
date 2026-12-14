<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\DatabaseDiffResult;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use PDO;
use RuntimeException;
use Throwable;

final class ImportApplier
{
    private const LOCK_NAMESPACE = 6279;
    private const LOCK_RESOURCE = 1;

    /**
     * Applies database diff results inside one transaction.
     *
     * The caller must consume the generator completely. The transaction
     * remains open until iteration finishes.
     *
     * @param iterable<DatabaseDiffResult> $results
     * @return Generator<int, DatabaseDiffResult>
     */
    public function apply(
        PDO $pdo,
        iterable $results
    ): Generator {
        if ($pdo->inTransaction()) {
            throw new RuntimeException(
                'Import application requires ownership of the transaction.'
            );
        }

        $pdo->beginTransaction();

        try {
            // Serialize imports that use this importer.
            $lock = $pdo->prepare(
                'SELECT pg_advisory_xact_lock(:namespace, :resource)'
            );

            $lock->execute([
                'namespace' => self::LOCK_NAMESPACE,
                'resource' => self::LOCK_RESOURCE,
            ]);

            $personStatement = $pdo->prepare(
                'INSERT INTO people (
                    email,
                    first_name,
                    last_name,
                    profile_source_updated_at
                ) VALUES (
                    :email,
                    :first_name,
                    :last_name,
                    :profile_source_updated_at
                )
                ON CONFLICT (email) DO UPDATE SET
                    first_name = EXCLUDED.first_name,
                    last_name = EXCLUDED.last_name,
                    profile_source_updated_at =
                        EXCLUDED.profile_source_updated_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE
                    people.profile_source_updated_at IS NULL
                    OR EXCLUDED.profile_source_updated_at
                        > people.profile_source_updated_at'
            );

            $courseStatement = $pdo->prepare(
                'INSERT INTO courses (course_code)
                 VALUES (:course_code)
                 ON CONFLICT (course_code) DO NOTHING'
            );

            $enrolmentStatement = $pdo->prepare(
                'INSERT INTO enrolments (
                    person_id,
                    course_id,
                    role,
                    starts_at,
                    ends_at,
                    status,
                    source_updated_at
                ) VALUES (
                    :person_id,
                    :course_id,
                    :role,
                    :starts_at,
                    :ends_at,
                    :status,
                    :source_updated_at
                )
                ON CONFLICT (person_id, course_id) DO UPDATE SET
                    role = EXCLUDED.role,
                    starts_at = EXCLUDED.starts_at,
                    ends_at = EXCLUDED.ends_at,
                    status = EXCLUDED.status,
                    source_updated_at = EXCLUDED.source_updated_at,
                    updated_at = CURRENT_TIMESTAMP                
                WHERE
                    EXCLUDED.source_updated_at >= enrolments.source_updated_at
                    AND (
                        EXCLUDED.source_updated_at > enrolments.source_updated_at
                        OR enrolments.role IS DISTINCT FROM EXCLUDED.role
                        OR enrolments.starts_at IS DISTINCT FROM EXCLUDED.starts_at
                        OR enrolments.ends_at IS DISTINCT FROM EXCLUDED.ends_at
                        OR enrolments.status IS DISTINCT FROM EXCLUDED.status
                    )'
            );

            $findPerson = $pdo->prepare(
                'SELECT id FROM people WHERE email = :email'
            );

            $findCourse = $pdo->prepare(
                'SELECT id FROM courses WHERE course_code = :course_code'
            );

            foreach ($results as $result) {
                if (!in_array(
                    $result->action,
                    ['create', 'update', 'unchanged'],
                    true
                )) {
                    yield $result;
                    continue;
                }

                $enrolment = $result->inFileResult->validation->enrolment;

                if ($enrolment === null) {
                    throw new RuntimeException(
                        'A database diff result has no validated enrolment.'
                    );
                }

                $timestamp = $this->formatUtc(
                    $enrolment->sourceUpdatedAtUtc
                );

                // Update or create the person profile only when the
                // diff says this row is allowed to update that profile.
                if ($result->updatePerson) {
                    $personStatement->execute([
                        'email' => $enrolment->email,
                        'first_name' => $enrolment->firstName,
                        'last_name' => $enrolment->lastName,
                        'profile_source_updated_at' => $timestamp,
                    ]);
                }

                // Resolve the person ID. The person must already exist
                // if updatePerson is false.
                $findPerson->execute([
                    'email' => $enrolment->email,
                ]);

                $personId = $findPerson->fetchColumn();

                if ($personId === false) {
                    throw new RuntimeException(
                        'Unable to resolve person after profile processing.'
                    );
                }

                $courseStatement->execute([
                    'course_code' => $enrolment->courseCode,
                ]);

                $findCourse->execute([
                    'course_code' => $enrolment->courseCode,
                ]);

                $courseId = $findCourse->fetchColumn();

                if ($courseId === false) {
                    throw new RuntimeException(
                        'Unable to resolve course after course processing.'
                    );
                }

                // This also advances source_updated_at when the incoming
                // enrolment data is identical but its source timestamp
                // is newer. It prevents a later stale import overwriting it.
                $enrolmentStatement->execute([
                    'person_id' => $personId,
                    'course_id' => $courseId,
                    'role' => $enrolment->role,
                    'starts_at' => $this->formatUtc(
                        $enrolment->startsAtUtc
                    ),
                    'ends_at' => $this->formatUtc(
                        $enrolment->endsAtUtc
                    ),
                    'status' => $enrolment->status,
                    'source_updated_at' => $timestamp,
                ]);

                yield $result;
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    private function formatUtc(DateTimeImmutable $value): string
    {
        return $value
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.uP');
    }
}
