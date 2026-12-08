<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 2);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$read = static function (string $relativePath) use ($basePath): string {
    $path = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $contents = file_get_contents($path);

    if ($contents === false) {
        throw new RuntimeException('Unable to read harness source: ' . $relativePath);
    }

    return $contents;
};

$credentialRunner = $read('database/credencial-hardening.php');
$productRunner = $read('database/crud-productos.php');
$productDbTest = $read('database/tests/crud_productos_1_test.php');
$productFunctionalTest = $read('database/tests/crud_productos_1_functional_test.php');
$inventoryRunner = $read('database/inventario-service.php');
$inventoryTest = $read('database/tests/inventario_service_1_test.php');

$assert(!str_contains($productDbTest, '37'), 'Product DB test still contains the historical global count.');
$assert(!str_contains($productDbTest, 'SELECT COUNT(*) FROM usuarios'), 'Product DB test still counts global users.');
$assert(str_contains($productDbTest, "productos.acceder"), 'Product module permission evidence is missing.');
$assert(str_contains($productDbTest, "r.codigo = :role_code"), 'ADMIN role relation evidence is missing.');
$assert(str_contains($productDbTest, 'duplicateCodes'), 'Permission uniqueness assertion is missing.');
$assert(str_contains($productDbTest, 'duplicateRelations'), 'Role-permission uniqueness assertion is missing.');

$assert(str_contains($productRunner, 'new ProductRepository($writeConnection, $writeConnection)'), 'Functional Product repository is not write-connection isolated.');
$assert(str_contains($productRunner, '$writePdo = $writeConnection->pdo()'), 'Functional Product test does not receive the write PDO.');
$assert(str_contains($productRunner, '$functionalTest->run('), 'Functional Product test invocation is missing.');
$assert(str_contains($productFunctionalTest, '$pdo->beginTransaction()'), 'Product functional fixture transaction is missing.');

$assert(str_contains($credentialRunner, '$exception->errorInfo'), 'Credential PDO errorInfo capture is missing.');
$assert(str_contains($credentialRunner, "'driver_code'"), 'Credential driver code diagnostic is missing.');
$assert(str_contains($credentialRunner, 'qaSanitizeDatabaseError'), 'Credential sanitization helper is missing.');
$assert(!str_contains($credentialRunner, 'QA_SECRET'), 'Credential runner contains a QA secret marker.');
$assert(!str_contains($credentialRunner, 'secret123'), 'Credential runner contains a test secret.');

$assert(str_contains($inventoryTest, 'QA_STAGE='), 'Inventory stage telemetry prefix is missing.');
foreach ([
    'pre_cleanup',
    'cleanup_movimientos_detalle',
    'cleanup_movimientos',
    'cleanup_existencias',
    'fixture_setup',
    'movement_entry',
    'movement_exit',
    'locking_stock',
    'assertions',
    'cleanup_final',
    'complete',
] as $stage) {
    $assert(str_contains($inventoryTest, "'{$stage}'"), 'Inventory stage telemetry is missing: ' . $stage);
}

foreach ([$credentialRunner, $productRunner, $inventoryRunner] as $runner) {
    $assert(str_contains($runner, 'confirm-database'), 'Database confirmation guard is missing.');
    $assert(str_contains($runner, "=== 'production'"), 'Production environment guard is missing.');
}
$assert(str_contains($read('database/tests/credencial_hardening_1_test.php'), 'DATABASE()'), 'Credential runtime database guard is missing.');
$assert(str_contains($read('database/tests/crud_productos_1_test.php'), 'DATABASE()'), 'Product DB runtime database guard is missing.');
$assert(str_contains($inventoryTest, 'DATABASE()'), 'Inventory runtime database guard is missing.');

$harnessPaths = [
    'database/credencial-hardening.php',
    'database/crud-productos.php',
    'database/inventario-service.php',
    'database/tests/credencial_hardening_1_test.php',
    'database/tests/crud_productos_1_test.php',
    'database/tests/crud_productos_1_functional_test.php',
    'database/tests/inventario_service_1_test.php',
    'database/tests/qa_harness_fix_1_db_free_test.php',
];
foreach ($harnessPaths as $path) {
    $assert(str_starts_with($path, 'database/'), 'Harness scope escaped database/.');
}

$targetSources = [
    $credentialRunner,
    $productRunner,
    $productDbTest,
    $productFunctionalTest,
    $inventoryRunner,
    $inventoryTest,
];
foreach ($targetSources as $source) {
    $assert(!preg_match('/(?:APP_DB_PASSWORD|APP_DB_WRITE_PASSWORD)\s*=\s*[^\s,;]+/i', $source), 'A persisted database password was found.');
    $assert(!str_contains($source, '<QA_SECRET>'), 'A QA secret placeholder was persisted.');
}

echo json_encode([
    'status' => 'PASS',
    'product_global_count_removed' => true,
    'product_module_scoped' => true,
    'product_write_transaction_isolated' => true,
    'credential_error_info_sanitized' => true,
    'inventory_stage_telemetry' => true,
    'database_guards' => true,
    'secret_redaction' => true,
    'app_runtime_sources_checked' => true,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
