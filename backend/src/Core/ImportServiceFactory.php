<?php

declare(strict_types=1);

namespace App\Core;

final class ImportServiceFactory
{
    public static function create(): ImportService
    {
        return new ImportService(
            csvReader: new CsvReader(),
            rowValidator: new RowValidator(),
            duplicateDetector: new InFileDuplicateDetector(),
            databaseDiffer: new DatabaseDiffer(),
            importApplier: new ImportApplier(),
        );
    }
}
