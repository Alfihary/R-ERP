<?php

declare(strict_types=1);

use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\DatabaseTest;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/app/Support/Security/helpers.php';

try {
    $command = $argv[1] ?? '';
    $options = [];

    foreach (array_slice($argv, 2) as $argument) {
        if (!str_starts_with($argument, '--')) {
            throw new RuntimeException('Unexpected CLI argument.');
        }

        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, '');
        $options[$name] = $value;
    }

    if ($command !== 'functional:test') {
        throw new RuntimeException('Unknown CREDENCIAL-HARDENING-1 CLI command.');
    }

    $expectedDatabase = trim($options['database'] ?? '');
    $confirmedDatabase = trim($options['confirm-database'] ?? '');

    if ($expectedDatabase === '' || $expectedDatabase !== $confirmedDatabase) {
        throw new RuntimeException('The database name must be confirmed twice.');
    }

    $config = require BASE_PATH . '/bootstrap/database.php';

    if (strtolower((string) $config->get('app.env', 'production')) === 'production') {
        throw new RuntimeException('CREDENCIAL-HARDENING-1 CLI commands are disabled in production.');
    }

    $databaseConfig = $config->get('database', []);

    if (!is_array($databaseConfig) || ($databaseConfig['name'] ?? '') !== $expectedDatabase) {
        throw new RuntimeException(
            'CREDENCIAL-HARDENING-1 configuration does not match the confirmed database.'
        );
    }

    $connection = new ConnectionProvider($databaseConfig);
    $GLOBALS['credencial_hardening_connection'] = $connection;
    $GLOBALS['credencial_hardening_config'] = $config;
    $test = require BASE_PATH . '/database/tests/credencial_hardening_1_test.php';

    if (!$test instanceof DatabaseTest) {
        throw new RuntimeException('CREDENCIAL-HARDENING-1 test has an invalid contract.');
    }

    $result = $test->run($connection->pdo(), $expectedDatabase);

    echo json_encode(
        ['command' => $command, 'result' => $result],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ) . PHP_EOL;
} catch (PDOException $exception) {
    $info = $exception->errorInfo;
    $sqlState = (string) ($info[0] ?? $exception->getCode());
    $driverCode = (string) ($info[1] ?? '');
    $message = qaSanitizeDatabaseError((string) ($info[2] ?? $exception->getMessage()));
    $operation = qaDatabaseOperation($message);
    $table = qaDatabaseTable($message);

    fwrite(STDERR, json_encode([
        'error' => 'CREDENCIAL-HARDENING-1 database operation failed',
        'sqlstate' => $sqlState,
        'driver_code' => $driverCode,
        'message' => $message,
        'stage' => 'database_test_run',
        'operation' => $operation,
        'table' => $table,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}

function qaSanitizeDatabaseError(string $message): string
{
    $message = preg_replace('/(password|passwd)\s*[=:]\s*[^\s,;]+/i', '$1=[REDACTED]', $message) ?? $message;
    $message = preg_replace('/mysql:\S+/i', 'mysql:[REDACTED]', $message) ?? $message;
    $message = preg_replace('/\b(?:APP_DB_)?(?:READ_)?(?:WRITE_)?PASSWORD\b\s*[=:]\s*[^\s,;]+/i', '[REDACTED]', $message) ?? $message;

    return trim($message);
}

function qaDatabaseOperation(string $message): string
{
    if (preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP)\b/i', $message, $matches) === 1) {
        return strtoupper($matches[1]);
    }

    return 'unknown';
}

function qaDatabaseTable(string $message): string
{
    foreach ([
        '/table\s+[\'`]?([A-Za-z0-9_]+)[\'`]?/i',
        '/for table\s+[\'`]?([A-Za-z0-9_]+)[\'`]?/i',
        '/into\s+[\'`]?([A-Za-z0-9_]+)[\'`]?/i',
    ] as $pattern) {
        if (preg_match($pattern, $message, $matches) === 1) {
            return $matches[1];
        }
    }

    return 'unknown';
}
