<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class PreviewStore
{
    public function __construct(
        private readonly string $storageDirectory,
        private readonly int $lifetimeSeconds = 3600,
    ) {
    }

    /**
     * @return array{
     *     token: string,
     *     path: string,
     *     expires_at: string,
     *     sha256: string
     * }
     */
    public function storeUploadedFile(string $temporaryPath): array
    {
        if (!is_uploaded_file($temporaryPath)) {
            throw new RuntimeException('Invalid uploaded file.');
        }

        if (!is_dir($this->storageDirectory)) {
            if (
                !mkdir($this->storageDirectory, 0700, true)
                && !is_dir($this->storageDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create preview storage directory.'
                );
            }
        }

        $token = bin2hex(random_bytes(32));
        $csvPath = $this->csvPath($token);
        $metadataPath = $this->metadataPath($token);

        if (!move_uploaded_file($temporaryPath, $csvPath)) {
            throw new RuntimeException('Unable to store uploaded CSV.');
        }

        try {
            $hash = hash_file('sha256', $csvPath);

            if ($hash === false) {
                throw new RuntimeException(
                    'Unable to calculate uploaded file hash.'
                );
            }

            $expiresAt = new \DateTimeImmutable(
                '+' . $this->lifetimeSeconds . ' seconds',
                new \DateTimeZone('UTC')
            );

            $metadata = [
                'created_at' => gmdate('c'),
                'expires_at' => $expiresAt->format(DATE_ATOM),
                'sha256' => $hash,
                'status' => 'pending',
            ];

            $this->writeMetadata($token, $metadata);

            return [
                'token' => $token,
                'path' => $csvPath,
                'expires_at' => $expiresAt->format(DATE_ATOM),
                'sha256' => $hash,
            ];
        } catch (\Throwable $exception) {
            $this->delete($token);
            throw $exception;
        }
    }

    /**
     * Store CSV content received through an MCP request.
     *
     * @return array{
     *     token: string,
     *     path: string,
     *     expires_at: string,
     *     sha256: string
     * }
     */
    public function storeCsvContent(string $csvContent): array
    {
        if ($csvContent === '') {
            throw new RuntimeException('The CSV content is empty.');
        }

        if (!is_dir($this->storageDirectory)) {
            if (
                !mkdir($this->storageDirectory, 0700, true)
                && !is_dir($this->storageDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create preview storage directory.'
                );
            }
        }

        $token = bin2hex(random_bytes(32));
        $csvPath = $this->csvPath($token);
        $temporaryPath = $csvPath . '.tmp';

        try {
            $written = file_put_contents(
                $temporaryPath,
                $csvContent,
                LOCK_EX
            );

            if ($written !== strlen($csvContent)) {
                throw new RuntimeException(
                    'Unable to write MCP CSV content.'
                );
            }

            if (!rename($temporaryPath, $csvPath)) {
                throw new RuntimeException(
                    'Unable to store MCP CSV content.'
                );
            }

            $hash = hash_file('sha256', $csvPath);

            if ($hash === false) {
                throw new RuntimeException(
                    'Unable to calculate CSV file hash.'
                );
            }

            $expiresAt = new \DateTimeImmutable(
                '+' . $this->lifetimeSeconds . ' seconds',
                new \DateTimeZone('UTC')
            );

            $metadata = [
                'created_at' => gmdate('c'),
                'expires_at' => $expiresAt->format(DATE_ATOM),
                'sha256' => $hash,
                'status' => 'pending',
            ];

            $this->writeMetadata($token, $metadata);

            return [
                'token' => $token,
                'path' => $csvPath,
                'expires_at' => $expiresAt->format(DATE_ATOM),
                'sha256' => $hash,
            ];
        } catch (\Throwable $exception) {
            $this->delete($token);

            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            throw $exception;
        }
    }

    /**
     * Claim a preview for exclusive application.
     *
     * The caller MUST release the returned lock in a finally block.
     *
     * @return array{
     *     path: string,
     *     metadata: array<string, mixed>,
     *     lock: resource
     * }
     */
    public function claim(string $token): array
    {
        $this->validateToken($token);

        if (!is_file($this->metadataPath($token))) {
            throw new PreviewException(
                'Preview token was not found.',
                404
            );
        }

        $lockPath = $this->lockPath($token);
        $lock = fopen($lockPath, 'c');

        if ($lock === false) {
            throw new RuntimeException(
                'Unable to open preview lock.'
            );
        }

        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            throw new PreviewException(
                'This preview is currently being applied.',
                409
            );
        }

        try {
            $metadata = $this->readMetadata($token);

            $expiresAt = new \DateTimeImmutable(
                $metadata['expires_at']
            );

            if ($expiresAt <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
                throw new PreviewException(
                    'This preview has expired. Upload the CSV again.',
                    410
                );
            }

            if (($metadata['status'] ?? 'pending') === 'applied') {
                throw new PreviewException(
                    'This preview has already been applied.',
                    409
                );
            }

            if (($metadata['status'] ?? 'pending') !== 'pending') {
                throw new PreviewException(
                    'This preview cannot be applied in its current state.',
                    409
                );
            }

            $csvPath = $this->csvPath($token);

            if (!is_file($csvPath) || !is_readable($csvPath)) {
                throw new PreviewException(
                    'The preview CSV file is missing.',
                    404
                );
            }

            $actualHash = hash_file('sha256', $csvPath);

            if (
                $actualHash === false
                || !hash_equals($metadata['sha256'], $actualHash)
            ) {
                throw new PreviewException(
                    'The preview CSV file has changed. Upload it again.',
                    409
                );
            }

            return [
                'path' => $csvPath,
                'metadata' => $metadata,
                'lock' => $lock,
            ];
        } catch (\Throwable $exception) {
            flock($lock, LOCK_UN);
            fclose($lock);

            throw $exception;
        }
    }

    /**
     * Load a stored preview for read-only access.
     *
     * @return array{
     *     path: string,
     *     metadata: array<string, mixed>
     * }
     */
    public function load(string $token): array
    {
        $this->validateToken($token);
        $metadata = $this->readMetadata($token);

        $expiresAt = new \DateTimeImmutable($metadata['expires_at']);

        if ($expiresAt <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            throw new PreviewException(
                'This preview has expired. Upload the CSV again.',
                410
            );
        }

        $csvPath = $this->csvPath($token);

        if (!is_file($csvPath) || !is_readable($csvPath)) {
            throw new PreviewException(
                'The preview CSV file is missing.',
                404
            );
        }

        $actualHash = hash_file('sha256', $csvPath);

        if (
            $actualHash === false
            || !hash_equals($metadata['sha256'], $actualHash)
        ) {
            throw new PreviewException(
                'The preview CSV file has changed. Upload it again.',
                409
            );
        }

        return [
            'path' => $csvPath,
            'metadata' => $metadata,
        ];
    }

    /**
     * Mark a successfully applied preview.
     *
     * @param resource $lock
     */
    public function markApplied(string $token, $lock): void
    {
        if (!is_resource($lock)) {
            throw new RuntimeException('Invalid preview lock.');
        }

        $metadata = $this->readMetadata($token);

        $metadata['status'] = 'applied';
        $metadata['applied_at'] = gmdate('c');

        $this->writeMetadata($token, $metadata);
    }

    /**
     * @param resource $lock
     */
    public function release($lock): void
    {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function delete(string $token): void
    {
        if (!$this->isValidToken($token)) {
            return;
        }

        foreach ([
                     $this->csvPath($token),
                     $this->csvPath($token) . '.tmp',
                     $this->metadataPath($token),
                     $this->metadataPath($token) . '.tmp',
                 ] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(string $token): array
    {
        $path = $this->metadataPath($token);

        if (!is_file($path)) {
            throw new PreviewException(
                'Preview token was not found.',
                404
            );
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException(
                'Unable to read preview metadata.'
            );
        }

        $metadata = json_decode(
            $contents,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (
            !is_array($metadata)
            || !isset(
                $metadata['expires_at'],
                $metadata['sha256']
            )
            || !is_string($metadata['expires_at'])
            || !is_string($metadata['sha256'])
            || preg_match('/\A[a-f0-9]{64}\z/', $metadata['sha256']) !== 1
        ) {
            throw new PreviewException(
                'Preview metadata is invalid.',
                409
            );
        }

        return $metadata;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function writeMetadata(string $token, array $metadata): void
    {
        $metadataPath = $this->metadataPath($token);
        $temporaryPath = $metadataPath . '.tmp';

        $json = json_encode($metadata, JSON_THROW_ON_ERROR);

        $written = file_put_contents(
            $temporaryPath,
            $json,
            LOCK_EX
        );

        if (
            $written === false
            || !rename($temporaryPath, $metadataPath)
        ) {
            throw new RuntimeException(
                'Unable to save preview metadata.'
            );
        }
    }

    private function validateToken(string $token): void
    {
        if (!$this->isValidToken($token)) {
            throw new PreviewException(
                'Invalid preview token.',
                400
            );
        }
    }

    private function csvPath(string $token): string
    {
        return $this->storageDirectory
            . DIRECTORY_SEPARATOR
            . $token
            . '.csv';
    }

    private function metadataPath(string $token): string
    {
        return $this->storageDirectory
            . DIRECTORY_SEPARATOR
            . $token
            . '.json';
    }

    private function lockPath(string $token): string
    {
        return $this->storageDirectory
            . DIRECTORY_SEPARATOR
            . $token
            . '.lock';
    }

    private function isValidToken(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
    }
}