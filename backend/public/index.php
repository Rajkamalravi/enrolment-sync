<?php

declare(strict_types=1);

use App\Core\CsvException;
use App\Database\ConnectionFactory;
use App\Http\ImportController;
use App\Http\JsonResponse;
use App\Http\PreviewException;
use App\Http\PreviewStore;

require dirname(__DIR__) . '/vendor/autoload.php';

header('Cache-Control: no-store');

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

    if ($method === 'GET' && $path === '/api/health') {
        $pdo = ConnectionFactory::create();
        $pdo->query('SELECT 1');

        JsonResponse::send([
            'status' => 'ok',
            'database' => 'connected',
        ]);

        return;
    }

    $previewStore = new PreviewStore(
        dirname(__DIR__) . '/storage/previews'
    );

    $controller = new ImportController($previewStore);

    if ($method === 'POST' && $path === '/api/imports/preview') {
        $pdo = ConnectionFactory::create();

        $controller->preview(
            $pdo,
            $_FILES['file'] ?? []
        );

        return;
    }

    if (
        $method === 'GET'
        && is_string($path)
        && preg_match(
            '#\A/api/imports/([a-f0-9]{64})/rejects\z#',
            $path,
            $matches
        ) === 1
    ) {
        $pdo = ConnectionFactory::create();

        $controller->rejects(
            $pdo,
            $matches[1]
        );

        return;
    }

    if (
        $method === 'POST'
        && is_string($path)
        && preg_match(
            '#\A/api/imports/([a-f0-9]{64})/apply\z#',
            $path,
            $matches
        ) === 1
    ) {
        $pdo = ConnectionFactory::create();

        $controller->apply(
            $pdo,
            $matches[1]
        );

        return;
    }

    JsonResponse::send([
        'error' => 'Endpoint not found.',
    ], 404);
} catch (PreviewException $exception) {
    JsonResponse::send([
        'error' => $exception->getMessage(),
    ], $exception->statusCode);
} catch (CsvException $exception) {
    JsonResponse::send([
        'error' => 'Invalid CSV file.',
        'message' => $exception->getMessage(),
        'line' => $exception->csvLine,
    ], 422);
} catch (Throwable $exception) {
    error_log($exception->__toString());

    JsonResponse::send([
        'error' => 'An internal server error occurred.',
    ], 500);
}