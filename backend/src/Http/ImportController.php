<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\CsvFileTypeValidator;
use App\Core\ImportServiceFactory;
use App\Core\RejectsCsv;
use PDO;

final class ImportController
{
    public function __construct(
        private readonly PreviewStore $previewStore,
    ) {
    }

    /**
     * @throws \Throwable
     * @throws \JsonException
     */
    public function preview(PDO $pdo, array $upload): void
    {
        if (!isset($upload['error'], $upload['tmp_name'])) {
            JsonResponse::send(
                ['error' => 'Please upload a CSV file using the file field.'],
                400
            );
            return;
        }

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            JsonResponse::send(
                ['error' => $this->uploadErrorMessage((int) $upload['error'])],
                400
            );
            return;
        }

        if (
            !is_string($upload['tmp_name'])
            || !is_uploaded_file($upload['tmp_name'])
        ) {
            JsonResponse::send(
                ['error' => 'Invalid uploaded file.'],
                400
            );
            return;
        }

        if (($upload['size'] ?? 0) <= 0) {
            JsonResponse::send(
                ['error' => 'The uploaded CSV file is empty.'],
                400
            );
            return;
        }

        if (!(new CsvFileTypeValidator())->isValid($upload['tmp_name'])) {
            JsonResponse::send(
                ['error' => 'The uploaded file must be a CSV file.'],
                400
            );
            return;
        }

        $stored = $this->previewStore->storeUploadedFile(
            $upload['tmp_name']
        );

        try {
            $service = ImportServiceFactory::create();

            $results = $service->preview(
                $pdo,
                $stored['path']
            );

            JsonResponse::sendPreview(
                $stored['token'],
                $stored['expires_at'],
                $results
            );
        } catch (\Throwable $exception) {
            $this->previewStore->delete($stored['token']);

            throw $exception;
        }
    }

    public function apply(PDO $pdo, string $token): void
    {
        $claim = $this->previewStore->claim($token);

        try {
            $service = ImportServiceFactory::create();

            $results = $service->import(
                $pdo,
                $claim['path']
            );

            JsonResponse::sendApply(
                $token,
                $results,
                function () use ($token, $claim): void {
                    $this->previewStore->markApplied(
                        $token,
                        $claim['lock']
                    );
                }
            );
        } finally {
            $this->previewStore->release($claim['lock']);
        }
    }

    public function rejects(PDO $pdo, string $token): void
    {
        $stored = $this->previewStore->load($token);
        $service = ImportServiceFactory::create();
        $results = $service->preview($pdo, $stored['path']);

        JsonResponse::sendCsv(
            'rejects.csv',
            static function ($output) use ($results): void {
                RejectsCsv::write($results, $output);
            }
        );
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the allowed size.',
            UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially received.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server temporary directory is missing.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
            default => 'Unknown file upload error.',
        };
    }
}