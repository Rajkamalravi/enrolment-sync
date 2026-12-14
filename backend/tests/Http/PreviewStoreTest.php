<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\PreviewException;
use App\Http\PreviewStore;
use PHPUnit\Framework\TestCase;

final class PreviewStoreTest extends TestCase
{
    private string $storageDirectory;

    private PreviewStore $previewStore;

    protected function setUp(): void
    {
        $this->storageDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'enrolment-sync-preview-'
            . bin2hex(random_bytes(8));

        $this->previewStore = new PreviewStore(
            $this->storageDirectory
        );
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->storageDirectory)) {
            return;
        }

        foreach (glob($this->storageDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        rmdir($this->storageDirectory);
    }

    public function test_it_stores_and_claims_csv_content(): void
    {
        $csvContent = "email,first_name\nuser@example.com,John\n";

        $stored = $this->previewStore->storeCsvContent($csvContent);

        self::assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $stored['token']
        );

        self::assertFileExists($stored['path']);

        self::assertSame(
            hash('sha256', $csvContent),
            $stored['sha256']
        );

        $claimed = $this->previewStore->claim($stored['token']);

        try {
            self::assertSame(
                $stored['path'],
                $claimed['path']
            );

            self::assertSame(
                'pending',
                $claimed['metadata']['status']
            );

            self::assertSame(
                $stored['sha256'],
                $claimed['metadata']['sha256']
            );
        } finally {
            $this->previewStore->release($claimed['lock']);
        }
    }

    public function test_it_rejects_empty_csv_content(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The CSV content is empty.');

        $this->previewStore->storeCsvContent('');
    }

    public function test_it_rejects_invalid_token(): void
    {
        $this->assertPreviewException(
            fn () => $this->previewStore->claim('invalid-token'),
            400
        );
    }

    public function test_it_rejects_token_that_does_not_exist(): void
    {
        $token = str_repeat('a', 64);

        $this->assertPreviewException(
            fn () => $this->previewStore->claim($token),
            404
        );
    }

    public function test_it_rejects_expired_preview(): void
    {
        $stored = $this->previewStore->storeCsvContent(
            "email,first_name\nuser@example.com,John\n"
        );

        $metadataPath = $this->storageDirectory
            . DIRECTORY_SEPARATOR
            . $stored['token']
            . '.json';

        $metadata = json_decode(
            file_get_contents($metadataPath),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $metadata['expires_at'] = '2020-01-01T00:00:00+00:00';

        file_put_contents(
            $metadataPath,
            json_encode($metadata, JSON_THROW_ON_ERROR)
        );

        $this->assertPreviewException(
            fn () => $this->previewStore->claim($stored['token']),
            410
        );
    }

    public function test_it_rejects_preview_that_has_already_been_applied(): void
    {
        $stored = $this->previewStore->storeCsvContent(
            "email,first_name\nuser@example.com,John\n"
        );

        $claimed = $this->previewStore->claim($stored['token']);

        try {
            $this->previewStore->markApplied(
                $stored['token'],
                $claimed['lock']
            );
        } finally {
            $this->previewStore->release($claimed['lock']);
        }

        $this->assertPreviewException(
            fn () => $this->previewStore->claim($stored['token']),
            409
        );
    }

    public function test_it_rejects_csv_modified_after_preview(): void
    {
        $stored = $this->previewStore->storeCsvContent(
            "email,first_name\nuser@example.com,John\n"
        );

        file_put_contents(
            $stored['path'],
            "email,first_name\nattacker@example.com,Changed\n"
        );

        $this->assertPreviewException(
            fn () => $this->previewStore->claim($stored['token']),
            409
        );
    }

    public function test_it_can_be_claimed_again_after_lock_is_released(): void
    {
        $stored = $this->previewStore->storeCsvContent(
            "email,first_name\nuser@example.com,John\n"
        );

        $firstClaim = $this->previewStore->claim($stored['token']);

        $this->previewStore->release($firstClaim['lock']);

        $secondClaim = $this->previewStore->claim($stored['token']);

        try {
            self::assertSame(
                $stored['path'],
                $secondClaim['path']
            );

            self::assertSame(
                'pending',
                $secondClaim['metadata']['status']
            );
        } finally {
            $this->previewStore->release($secondClaim['lock']);
        }
    }

    private function assertPreviewException(
        callable $operation,
        int $expectedStatusCode
    ): void {
        try {
            $operation();

            self::fail('Expected PreviewException was not thrown.');
        } catch (PreviewException $exception) {
            self::assertSame(
                $expectedStatusCode,
                $exception->statusCode
            );
        }
    }
}
