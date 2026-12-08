<?php

declare(strict_types=1);

use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\DatabaseTest;
use App\Infrastructure\Database\WriteConnectionProvider;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));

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
        throw new RuntimeException('Unknown AUTH-REGRESSION-1 CLI command.');
    }

    $expectedDatabase = trim($options['database'] ?? '');
    $confirmedDatabase = trim($options['confirm-database'] ?? '');

    if ($expectedDatabase === '' || $expectedDatabase !== $confirmedDatabase) {
        throw new RuntimeException('The database name must be confirmed twice.');
    }

    $config = require BASE_PATH . '/bootstrap/database.php';

    if (strtolower((string) $config->get('app.env', 'production')) === 'production') {
        throw new RuntimeException('AUTH-REGRESSION-1 CLI commands are disabled in production.');
    }

    $databaseConfig = $config->get('database', []);
    if (!is_array($databaseConfig) || ($databaseConfig['name'] ?? '') !== $expectedDatabase) {
        throw new RuntimeException('AUTH-REGRESSION-1 configuration does not match the confirmed database.');
    }

    $readConnection = new ConnectionProvider($databaseConfig);
    $writeConnection = new WriteConnectionProvider($databaseConfig);

    $GLOBALS['auth_regression_read_connection'] = $readConnection;
    $GLOBALS['auth_regression_write_connection'] = $writeConnection;
    $test = require BASE_PATH . '/database/tests/auth_regression_1_test.php';

    if (!$test instanceof DatabaseTest) {
        throw new RuntimeException('AUTH-REGRESSION-1 test has an invalid contract.');
    }

    $result = $test->run($writeConnection->pdo(), $expectedDatabase);
    echo json_encode(['command' => $command, 'result' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (PDOException $exception) {
    $info = $exception->errorInfo;
    $message = authQaSanitizeDatabaseError((string) ($info[2] ?? $exception->getMessage()));
    fwrite(STDERR, json_encode([
        'error' => 'AUTH-REGRESSION-1 database operation failed',
        'sqlstate' => (string) ($info[0] ?? $exception->getCode()),
        'driver_code' => (string) ($info[1] ?? ''),
        'message' => $message,
        'stage' => 'database_test_run',
        'operation' => authQaDatabaseOperation($message),
        'table' => authQaDatabaseTable($message),
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}

function authQaSanitizeDatabaseError(string $message): string
{
    $message = preg_replace('/(password|passwd)\s*[=:]\s*[^\s,;]+/i', '$1=[REDACTED]', $message) ?? $message;
    $message = preg_replace('/mysql:\S+/i', 'mysql:[REDACTED]', $message) ?? $message;
    return trim(preg_replace('/\b(?:APP_DB_)?(?:READ_)?(?:WRITE_)?PASSWORD\b\s*[=:]\s*[^\s,;]+/i', '[REDACTED]', $message) ?? $message);
}

function authQaDatabaseOperation(string $message): string
{
    return preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP)\b/i', $message, $matches) === 1
        ? strtoupper($matches[1])
        : 'unknown';
}

function authQaDatabaseTable(string $message): string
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
