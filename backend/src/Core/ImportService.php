<?php

declare(strict_types=1);

namespace App\Core;

use App\DTO\DatabaseDiffResult;
use Generator;
use PDO;

final class ImportService
{
    public function __construct(
        private readonly CsvReader $csvReader,
        private readonly RowValidator $rowValidator,
        private readonly InFileDuplicateDetector $duplicateDetector,
        private readonly DatabaseDiffer $databaseDiffer,
        private readonly ImportApplier $importApplier,
    ) {
    }

    /**
     * Apply a complete CSV import.
     *
     * The returned generator must be consumed completely so that
     * the import transaction can commit.
     *
     * @return Generator<int, DatabaseDiffResult>
     */
    public function import(PDO $pdo, string $filePath): Generator
    {
        $validatedRows = (function () use ($filePath): Generator {
            foreach ($this->csvReader->read($filePath) as $row) {
                yield $this->rowValidator->validate($row);
            }
        })();

        $inFileResults = $this->duplicateDetector->detect(
            $validatedRows
        );

        // Both comparison and application are lazy. They execute
        // while ImportApplier owns the transaction and advisory lock.
        $databaseResults = $this->databaseDiffer->compare(
            $pdo,
            $inFileResults
        );

        yield from $this->importApplier->apply(
            $pdo,
            $databaseResults
        );
    }

    /**
     * Preview an import without writing application data.
     *
     * The transaction and advisory lock remain active until the
     * returned generator is fully consumed.
     *
     * @return Generator<int, DatabaseDiffResult>
     */
    public function preview(PDO $pdo, string $filePath): Generator
    {
        if ($pdo->inTransaction()) {
            throw new \RuntimeException(
                'Preview requires ownership of the transaction.'
            );
        }

        $pdo->beginTransaction();

        try {
            $lock = $pdo->prepare(
                'SELECT pg_advisory_xact_lock(6279, 1)'
            );
            $lock->execute();

            $validatedRows = (function () use ($filePath): Generator {
                foreach ($this->csvReader->read($filePath) as $row) {
                    yield $this->rowValidator->validate($row);
                }
            })();

            $inFileResults = $this->duplicateDetector->detect(
                $validatedRows
            );

            $databaseResults = $this->databaseDiffer->compare(
                $pdo,
                $inFileResults
            );

            foreach ($databaseResults as $result) {
                yield $result;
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
