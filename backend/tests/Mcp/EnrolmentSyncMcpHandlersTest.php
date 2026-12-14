<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Http\PreviewStore;
use App\Mcp\EnrolmentSyncMcpHandlers;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

final class EnrolmentSyncMcpHandlersTest extends TestCase
{
    private string $storageDirectory;

    private PreviewStore $previewStore;

    private EnrolmentSyncMcpHandlers $handlers;

    protected function setUp(): void
    {
        $this->storageDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'enrolment-sync-mcp-'
            . bin2hex(random_bytes(8));

        $this->previewStore = new PreviewStore(
            $this->storageDirectory
        );

        $this->handlers = new EnrolmentSyncMcpHandlers(
            $this->previewStore
        );
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->storageDirectory)) {
            return;
        }

        foreach (
            glob($this->storageDirectory . DIRECTORY_SEPARATOR . '*') ?: []
            as $path
        ) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        rmdir($this->storageDirectory);
    }

    public function test_health_check_returns_success_message(): void
    {
        self::assertSame(
            'Enrolment Sync MCP server is running.',
            $this->handlers->healthCheck()
        );
    }

    public function test_preview_import_rejects_empty_csv(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'CSV content cannot be empty.'
        );

        $this->handlers->previewImport(" \n ");
    }

    public function test_apply_import_rejects_invalid_token(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage(
            'Preview error (400): Invalid preview token.'
        );

        $this->handlers->applyImport('invalid-token');
    }

    public function test_apply_import_rejects_already_applied_token(): void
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

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage(
            'Preview error (409): This preview has already been applied.'
        );

        $this->handlers->applyImport($stored['token']);
    }

    public function test_apply_import_rejects_expired_token(): void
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

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage(
            'Preview error (410): This preview has expired. Upload the CSV again.'
        );

        $this->handlers->applyImport($stored['token']);
    }
}
