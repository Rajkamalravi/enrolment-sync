<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Core\ImportServiceFactory;
use App\Database\ConnectionFactory;
use App\Http\PreviewException;
use App\Http\PreviewStore;
use Mcp\Server\Exception\ToolCallException;
use PDO;
use Throwable;
use InvalidArgumentException;

final class EnrolmentSyncMcpHandlers
{
    public function __construct(
        private readonly PreviewStore $previewStore,
    ) {
    }

    public function healthCheck(): string
    {
        return 'Enrolment Sync MCP server is running.';
    }

    public function previewImport(string $csvContent): string
    {
        if (trim($csvContent) === '') {
            throw new InvalidArgumentException(
                'CSV content cannot be empty.'
            );
        }

        $stored = null;

        try {
            $stored = $this->previewStore->storeCsvContent($csvContent);

            $pdo = ConnectionFactory::create();
            $service = ImportServiceFactory::create();

            $results = $service->preview(
                $pdo,
                $stored['path']
            );

            $rows = [];
            $actionCounts = [
                'create' => 0,
                'update' => 0,
                'unchanged' => 0,
                'skip' => 0,
                'conflict' => 0,
            ];

            $totalRows = 0;
            $previewLimit = 100;

            foreach ($results as $result) {
                $totalRows++;

                $actionCounts[$result->action] =
                    ($actionCounts[$result->action] ?? 0) + 1;

                if (count($rows) < $previewLimit) {
                    $rows[] = [
                        'line' => $result->inFileResult->validation->line,
                        'action' => $result->action,
                        'reason' => $result->reason,
                        'message' => $result->message,
                    ];
                }
            }

            return json_encode([
                'token' => $stored['token'],
                'expires_at' => $stored['expires_at'],
                'total_rows' => $totalRows,
                'action_counts' => $actionCounts,
                'preview_rows' => $rows,
                'truncated' => $totalRows > $previewLimit,
            ], JSON_THROW_ON_ERROR);

        } catch (Throwable $exception) {
            if ($stored !== null) {
                $this->previewStore->delete($stored['token']);
            }

            fwrite(
                STDERR,
                sprintf(
                    "preview_import failed: %s in %s:%d\n%s\n",
                    $exception->getMessage(),
                    $exception->getFile(),
                    $exception->getLine(),
                    $exception->getTraceAsString()
                )
            );

            throw $exception;
        }
    }

    public function applyImport(string $token): string
    {
        $lock = null;

        try {
            $claimed = $this->previewStore->claim($token);
            $lock = $claimed['lock'];

            $pdo = ConnectionFactory::create();
            $service = ImportServiceFactory::create();

            $results = $service->import(
                $pdo,
                $claimed['path']
            );

            $actionCounts = [
                'create' => 0,
                'update' => 0,
                'unchanged' => 0,
                'skip' => 0,
                'conflict' => 0,
            ];

            $rows = [];
            $totalRows = 0;
            $resultLimit = 100;

            foreach ($results as $result) {
                $totalRows++;

                $actionCounts[$result->action] =
                    ($actionCounts[$result->action] ?? 0) + 1;

                if (count($rows) < $resultLimit) {
                    $rows[] = [
                        'line' => $result->inFileResult->validation->line,
                        'action' => $result->action,
                        'reason' => $result->reason,
                        'message' => $result->message,
                    ];
                }
            }

            $this->previewStore->markApplied($token, $lock);

            return json_encode([
                'success' => true,
                'token' => $token,
                'total_rows' => $totalRows,
                'action_counts' => $actionCounts,
                'result_rows' => $rows,
                'truncated' => $totalRows > $resultLimit,
            ], JSON_THROW_ON_ERROR);

        } catch (PreviewException $exception) {
            throw new ToolCallException(
                sprintf(
                    'Preview error (%d): %s',
                    $exception->statusCode,
                    $exception->getMessage()
                )
            );

        } catch (Throwable $exception) {
            fwrite(
                STDERR,
                sprintf(
                    "apply_import failed: %s in %s:%d\n%s\n",
                    $exception->getMessage(),
                    $exception->getFile(),
                    $exception->getLine(),
                    $exception->getTraceAsString()
                )
            );

            throw $exception;

        } finally {
            if (is_resource($lock)) {
                $this->previewStore->release($lock);
            }
        }
    }
}