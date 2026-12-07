<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static function (string $path) use ($root): string {
    $contents = file_get_contents($root . '/' . $path);
    if (!is_string($contents)) {
        throw new RuntimeException('Cannot read ' . $path);
    }
    return $contents;
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$product = $read('database/crud-productos.php');
$inventory = $read('database/inventario-service.php');
$inventoryTest = $read('database/tests/inventario_service_1_test.php');
$credential = $read('database/credencial-hardening.php');

$assert(str_contains($product, 'use App\\Infrastructure\\Database\\WriteConnectionProvider;'), 'Product harness lacks write provider');
$assert(str_contains($product, 'new ProductRepository($connection, $writeConnection)'), 'Product harness constructor wiring is stale');
$assert(str_contains($product, 'new AuditRepository($connection, $writeConnection)'), 'Product harness audit write wiring is stale');
$assert(str_contains($inventoryTest, 'new InventoryRepository(new WriteConnectionProvider($databaseConfig))'), 'Inventory harness must use write provider');

foreach ([$product, $inventory, $credential] as $source) {
    $assert(str_contains($source, "['database']"), 'Runner database guard missing');
    $assert(str_contains($source, "['confirm-database']"), 'Runner database confirmation missing');
    $assert(str_contains($source, 'production'), 'Runner production guard missing');
}

$assert(!preg_match('/APP_DB_PASSWORD\s*=\s*[^<\s]+/', $product . $inventory . $credential), 'Harness contains a password assignment');
$assert(!str_contains($product . $inventory . $inventoryTest . $credential, 'MigrationConnectionProvider'), 'Migration provider leaked into harness');

echo "TEST_HARNESS_ISOLATION_DB_FREE_TEST=PASS\n";
