<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\DatabaseDiffResult;
use App\DTO\InFileResult;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use PDO;
use RuntimeException;

final class DatabaseDiffer
{
    /**
     * @param iterable<InFileResult> $results
     * @return Generator<int, DatabaseDiffResult>
     */
    public function compare(
        PDO $pdo,
        iterable $results
    ): Generator {
        $lookup = $pdo->prepare(
            'SELECT
                p.id AS person_id,
                p.first_name,
                p.last_name,
                p.profile_source_updated_at,
                c.id AS course_id,
                e.id AS enrolment_id,
                e.role,
                e.starts_at,
                e.ends_at,
                e.status,
                e.source_updated_at
            FROM people p
            LEFT JOIN courses c
                ON c.course_code = :course_code
            LEFT JOIN enrolments e
                ON e.person_id = p.id
                AND e.course_id = c.id
            WHERE p.email = :email'
        );

        foreach ($results as $result) {
            if ($result->action !== 'candidate') {
                yield new DatabaseDiffResult(
                    inFileResult: $result,
                    action: $result->action,
                    reason: $result->reason,
                    message: $result->message,
                    updatePerson: false
                );

                continue;
            }

            $enrolment = $result->validation->enrolment;

            if ($enrolment === null) {
                throw new RuntimeException(
                    'Candidate row has no validated enrolment.'
                );
            }

            $lookup->execute([
                'email' => $enrolment->email,
                'course_code' => $enrolment->courseCode,
            ]);

            $existing = $lookup->fetch(PDO::FETCH_ASSOC);

            // No person exists, or the person exists but this course
            // enrolment does not. Both cases need a new enrolment.
            if (
                $existing === false ||
                $existing['enrolment_id'] === null
            ) {
                $updatePerson = $existing === false
                    || $this->profileIsNewer(
                        $enrolment->sourceUpdatedAtUtc,
                        $existing['profile_source_updated_at'] ?? null
                    );

                yield new DatabaseDiffResult(
                    inFileResult: $result,
                    action: 'create',
                    reason: 'ok',
                    message: 'New enrolment.',
                    updatePerson: $updatePerson
                );

                continue;
            }

            // Never overwrite an enrolment using an older source record.
            if (
                $this->toUtc($enrolment->sourceUpdatedAtUtc)
                < $this->databaseDateToUtc($existing['source_updated_at'])
            ) {
                yield new DatabaseDiffResult(
                    inFileResult: $result,
                    action: 'skip',
                    reason: 'stale_source',
                    message: 'Incoming source timestamp is older than the stored enrolment.',
                    updatePerson: false
                );

                continue;
            }

            $enrolmentChanged = (
                $enrolment->role !== $existing['role']
                || $this->toUtc($enrolment->startsAtUtc)
                !== $this->databaseDateToUtc($existing['starts_at'])
                || $this->toUtc($enrolment->endsAtUtc)
                !== $this->databaseDateToUtc($existing['ends_at'])
                || $enrolment->status !== $existing['status']
            );

            $updatePerson = $this->profileIsNewer(
                $enrolment->sourceUpdatedAtUtc,
                $existing['profile_source_updated_at']
            );

            $personChanged = $updatePerson && (
                    $enrolment->firstName !== $existing['first_name']
                    || $enrolment->lastName !== $existing['last_name']
                );

            $action = ($enrolmentChanged || $personChanged)
                ? 'update'
                : 'unchanged';

            yield new DatabaseDiffResult(
                inFileResult: $result,
                action: $action,
                reason: 'ok',
                message: $action === 'update'
                    ? 'Existing enrolment or person profile needs updating.'
                    : 'Stored enrolment and applicable person profile already match.',
                updatePerson: $updatePerson
            );
        }
    }

    private function profileIsNewer(
        DateTimeImmutable $incoming,
        ?string $stored
    ): bool {
        if ($stored === null) {
            return true;
        }

        return $this->toUtc($incoming)
            > $this->databaseDateToUtc($stored);
    }

    private function toUtc(DateTimeImmutable $date): string
    {
        return $date
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }

    private function databaseDateToUtc(string $value): string
    {
        return (new DateTimeImmutable(
            $value,
            new DateTimeZone('UTC')
        ))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }
}
