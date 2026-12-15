<?php

declare(strict_types=1);

namespace App\Core;

final class CsvFileTypeValidator
{
    private const ALLOWED_MIME_TYPES = [
        'text/csv',
        'text/plain',
        'text/comma-separated-values',
        'text/x-csv',
        'application/csv',
        'application/x-csv',
        'application/vnd.ms-excel',
    ];

    public function isValid(string $filePath): bool
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return false;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($filePath);

        if (
            !is_string($mimeType)
            || !in_array(
                strtolower(trim($mimeType)),
                self::ALLOWED_MIME_TYPES,
                true
            )
        ) {
            return false;
        }

        $sample = file_get_contents($filePath, false, null, 0, 8192);

        if ($sample === false || str_contains($sample, "\0")) {
            return false;
        }

        return true;
    }
}
