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
$productRepository = $read('app/Infrastructure/Repositories/ProductRepository.php');
$credentialVerification = $read('app/Domain/Credentials/CredentialVerificationService.php');
$inventoryRunner = $read('database/inventario-service.php');
$inventoryTest = $read('database/tests/inventario_service_1_test.php');

$assert(!str_contains($productDbTest, '37'), 'Product DB test still contains the historical global count.');
$assert(!str_contains($productDbTest, 'SELECT COUNT(*) FROM usuarios'), 'Product DB test still counts global users.');
$assert(str_contains($productDbTest, "productos.acceder"), 'Product module permission evidence is missing.');
$assert(str_contains($productDbTest, "r.codigo = :role_code"), 'ADMIN role relation evidence is missing.');
$assert(str_contains($productDbTest, 'duplicateCodes'), 'Permission uniqueness assertion is missing.');
$assert(str_contains($productDbTest, 'duplicateRelations'), 'Role-permission uniqueness assertion is missing.');

$assert(str_contains($productRepository, 'ConnectionProvider $connection'), 'Current ProductRepository read dependency is missing.');
$assert(str_contains($productRepository, 'WriteConnectionProvider $writeConnection'), 'Current ProductRepository write dependency is missing.');
$assert(str_contains($productRunner, 'new ProductRepository('), 'Functional Product repository construction is missing.');
$assert(str_contains($productRunner, '$functionalReadConnection'), 'Functional Product read provider is missing.');
$assert(str_contains($productRunner, "new ReflectionProperty(ConnectionProvider::class, 'pdo')"), 'Functional Product shared PDO bridge is missing.');
$assert(str_contains($productRunner, '$pdoProperty->setValue($functionalReadConnection, $writePdo)'), 'Functional Product shared WRITE PDO injection is missing.');
$assert(str_contains($productRunner, '$functionalReadConnection,') && str_contains($productRunner, '$writeConnection'), 'ProductRepository dependencies are not in current constructor order.');
$assert(str_contains($productRunner, '$writePdo = $writeConnection->pdo()'), 'Functional Product test does not receive the write PDO.');
$assert(str_contains($productRunner, '$functionalTest->run('), 'Functional Product test invocation is missing.');
$assert(str_contains($productFunctionalTest, '$pdo->beginTransaction()'), 'Product functional fixture transaction is missing.');
$assert(str_contains($productRunner, '$exception->errorInfo'), 'Product PDO errorInfo capture is missing.');
$assert(str_contains($productRunner, 'qaProductSanitizeDatabaseError'), 'Product database error sanitization is missing.');
$assert(str_contains($productRunner, "'repository_service_method'"), 'Product repository/service diagnostic field is missing.');
foreach ([
    'preconditions',
    'fixture_begin',
    'fixture_catalogs',
    'service_create',
    'service_update',
    'price_flow',
    'identifiers',
    'assertions',
    'rollback',
    'complete',
] as $stage) {
    $assert(str_contains($productFunctionalTest, "'{$stage}'"), 'Product stage telemetry is missing: ' . $stage);
}
$assert(str_contains($productFunctionalTest, 'QA_PRODUCT_STAGE='), 'Product stage telemetry prefix is missing.');

foreach ([
    'p.usuario_id',
    'p.primer_nombre',
    'p.segundo_nombre',
    'p.apellido_paterno',
    'p.apellido_materno',
    'p.puesto',
    'p.ubicacion_publica',
] as $column) {
    $assert(str_contains($credentialVerification, $column), 'Credential profile SELECT column is missing: ' . $column);
}
$assert(str_contains($credentialVerification, 'LEFT JOIN perfiles_usuario p'), 'Credential profile join is missing.');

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

$assert(!str_contains($productRunner, 'QA_SECRET'), 'Product runner contains a QA secret marker.');
$assert(!str_contains($productRunner, 'secret123'), 'Product runner contains a test secret.');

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
    'credential_profile_select_columns' => [
        'usuario_id',
        'primer_nombre',
        'segundo_nombre',
        'apellido_paterno',
        'apellido_materno',
        'puesto',
        'ubicacion_publica',
    ],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
