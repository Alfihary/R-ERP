<?php

declare(strict_types=1);

use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\WriteConnectionProvider;
use App\Infrastructure\Database\DatabaseTest;
use App\Infrastructure\Database\Seed;
use App\Domain\Audit\AuditService;
use App\Domain\Products\ProductService;
use App\Infrastructure\Repositories\AuditRepository;
use App\Infrastructure\Repositories\ProductRepository;
use Database\Tests\CrudProductos1FunctionalTest;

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

        [$name, $value] = array_pad(
            explode('=', substr($argument, 2), 2),
            2,
            ''
        );
        $options[$name] = $value;
    }

    if (!in_array(
        $command,
        ['seed', 'db:test', 'functional:test'],
        true
    )) {
        throw new RuntimeException(
            'Unknown CRUD-PRODUCTOS-1 CLI command.'
        );
    }

    $expectedDatabase = trim($options['database'] ?? '');
    $confirmedDatabase = trim($options['confirm-database'] ?? '');

    if (
        $expectedDatabase === ''
        || $expectedDatabase !== $confirmedDatabase
    ) {
        throw new RuntimeException(
            'The database name must be confirmed twice.'
        );
    }

    $config = require BASE_PATH . '/bootstrap/database.php';

    if (
        strtolower((string) $config->get('app.env', 'production'))
        === 'production'
    ) {
        throw new RuntimeException(
            'CRUD-PRODUCTOS-1 CLI commands are disabled in production.'
        );
    }

    $databaseConfig = $config->get('database', []);

    if (
        !is_array($databaseConfig)
        || ($databaseConfig['name'] ?? '') !== $expectedDatabase
    ) {
        throw new RuntimeException(
            'CRUD-PRODUCTOS-1 configuration does not match the confirmed database.'
        );
    }

    $connection = new ConnectionProvider($databaseConfig);
    $writeConnection = new WriteConnectionProvider($databaseConfig);
    $pdo = $connection->pdo();
    $audit = new AuditService(new AuditRepository($connection, $writeConnection));
    $productRepository = new ProductRepository($connection, $writeConnection);
    $seed = require BASE_PATH
        . '/database/seeds/crud_productos_1_seed_permissions.php';
    $test = require BASE_PATH
        . '/database/tests/crud_productos_1_test.php';
    require_once BASE_PATH
        . '/database/tests/crud_productos_1_functional_test.php';
    $functionalTest = new CrudProductos1FunctionalTest();

    if (!$seed instanceof Seed || !$test instanceof DatabaseTest) {
        throw new RuntimeException(
            'A CRUD-PRODUCTOS-1 database artifact has an invalid contract.'
        );
    }

    $result = match ($command) {
        'seed' => (static function () use ($seed, $pdo): array {
            $seed->run($pdo);
            return ['seed' => $seed->id(), 'result' => 'applied'];
        })(),
        'db:test' => $test->run($pdo, $expectedDatabase),
        'functional:test' => (static function () use ($databaseConfig, $writeConnection, $functionalTest): array {
            $writePdo = $writeConnection->pdo();
            $functionalReadConnection = new ConnectionProvider($databaseConfig);
            $pdoProperty = new ReflectionProperty(ConnectionProvider::class, 'pdo');
            $pdoProperty->setValue($functionalReadConnection, $writePdo);
            $functionalRepository = new ProductRepository(
                $functionalReadConnection,
                $writeConnection
            );
            $functionalAudit = new AuditService(
                new AuditRepository($functionalReadConnection, $writeConnection)
            );

            return $functionalTest->run(
                $writePdo,
                new ProductService($functionalRepository, $functionalAudit)
            );
        })(),
    };

    echo json_encode(
        ['command' => $command, 'result' => $result],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ) . PHP_EOL;
} catch (PDOException $exception) {
    $info = $exception->errorInfo;
    $message = qaProductSanitizeDatabaseError((string) ($info[2] ?? $exception->getMessage()));
    fwrite(STDERR, json_encode([
        'error' => 'CRUD-PRODUCTOS-1 database operation failed',
        'sqlstate' => (string) ($info[0] ?? $exception->getCode()),
        'driver_code' => (string) ($info[1] ?? ''),
        'message' => $message,
        'stage' => (string) ($GLOBALS['crud_productos_functional_stage'] ?? 'runner_bootstrap'),
        'operation' => qaProductDatabaseOperation($message),
        'table' => qaProductDatabaseTable($message),
        'repository_service_method' => (string) ($GLOBALS['crud_productos_functional_method'] ?? 'unknown'),
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}

function qaProductSanitizeDatabaseError(string $message): string
{
    $message = preg_replace('/(password|passwd)\s*[=:]\s*[^\s,;]+/i', '$1=[REDACTED]', $message) ?? $message;
    $message = preg_replace('/mysql:\S+/i', 'mysql:[REDACTED]', $message) ?? $message;
    $message = preg_replace('/\b(?:APP_DB_)?(?:READ_)?(?:WRITE_)?PASSWORD\b\s*[=:]\s*[^\s,;]+/i', '[REDACTED]', $message) ?? $message;

    return trim($message);
}

function qaProductDatabaseOperation(string $message): string
{
    if (preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP)\b/i', $message, $matches) === 1) {
        return strtoupper($matches[1]);
    }

    return 'unknown';
}

function qaProductDatabaseTable(string $message): string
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
