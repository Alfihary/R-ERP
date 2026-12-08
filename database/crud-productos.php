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
    fwrite(
        STDERR,
        'CRUD-PRODUCTOS-1 database operation failed with SQLSTATE['
        . $exception->getCode()
        . '].'
        . PHP_EOL
    );
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
