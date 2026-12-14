<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Database\ConnectionFactory;

header('Content-Type: application/json');

try {
    $pdo = ConnectionFactory::fromEnvironment();

    $statement = $pdo->query('SELECT 1');

    $statement->fetchColumn();

    http_response_code(200);

    echo json_encode([
        'status' => 'ok',
        'application' => 'Enrolment Sync',
        'database' => 'connected',
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    error_log($exception->getMessage());

    http_response_code(503);

    echo json_encode([
        'status' => 'error',
        'message' => 'Service temporarily unavailable.',
    ], JSON_THROW_ON_ERROR);
}
