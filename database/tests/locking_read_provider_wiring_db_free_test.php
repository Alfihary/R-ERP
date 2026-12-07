<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__, 2));

$read = static function (string $path): string {
    $contents = file_get_contents(BASE_PATH . '/' . $path);
    if ($contents === false) {
        throw new RuntimeException('Missing source file: ' . $path);
    }

    return $contents;
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$productDocuments = $read('app/Infrastructure/Repositories/ProductDocumentRepository.php');
$product = $read('app/Infrastructure/Repositories/ProductRepository.php');
$inventory = $read('app/Infrastructure/Repositories/InventoryRepository.php');
$idempotency = $read('app/Infrastructure/Repositories/InventoryIdempotencyRepository.php');
$productPrices = $read('app/Infrastructure/Repositories/ProductPriceRepository.php');
$folio = $read('app/Infrastructure/Repositories/FolioRepository.php');
$bootstrap = $read('bootstrap/app.php');

$assert(str_contains($productDocuments, 'WriteConnectionProvider $writeConnection'), 'Product documents lack a write provider.');
$assert(str_contains($productDocuments, '$this->writeConnection->pdo()->prepare('), 'Product document writes/locks do not use WRITE.');
$assert(str_contains($productDocuments, '$lock ? $this->writeConnection->pdo() : $this->connection->pdo()'), 'Product document normal/locking read split is missing.');
$assert(str_contains($productDocuments, '$pdo = $this->writeConnection->pdo();'), 'Product document transaction is not WRITE-bound.');

$assert(str_contains($product, 'WriteConnectionProvider $writeConnection'), 'Products lack a write provider.');
$assert(substr_count($product, '$this->writeConnection->pdo()') >= 8, 'Product mutations are not consistently WRITE-bound.');
$assert(str_contains($product, '$pdo = $this->writeConnection->pdo();'), 'Product transaction is not WRITE-bound.');

$assert(str_contains($inventory, 'WriteConnectionProvider $connection'), 'Inventory lacks a write provider.');
$assert(str_contains($inventory, 'FOR UPDATE'), 'Inventory locking read disappeared.');
$assert(str_contains($inventory, '$pdo = $this->connection->pdo();'), 'Inventory transaction boundary is missing.');
$assert(str_contains($idempotency, 'WriteConnectionProvider $connection'), 'Inventory idempotency lacks a write provider.');

$assert(str_contains($productPrices, '$this->writeConnection->pdo()->prepare('), 'Product price locking reads do not use WRITE.');
$assert(str_contains($folio, '$this->writeConnection->pdo()->prepare('), 'Folio locking reads do not use WRITE.');

$assert(str_contains($bootstrap, 'new ProductRepository($connection, $writeConnectionProvider)'), 'Application product repository wiring is not explicit READ/WRITE.');
$assert(str_contains($bootstrap, 'new ProductDocumentRepository($connection, $writeConnectionProvider)'), 'Application product document wiring is not explicit READ/WRITE.');
$assert(str_contains($bootstrap, 'new InventoryRepository($writeConnectionProvider)'), 'Application inventory wiring is not WRITE-bound.');
$assert(str_contains($bootstrap, 'new InventoryIdempotencyRepository($writeConnectionProvider)'), 'Application idempotency wiring is not WRITE-bound.');

$runtimeFiles = [
    'app/Infrastructure/Repositories/ProductDocumentRepository.php',
    'app/Infrastructure/Repositories/ProductPriceRepository.php',
    'app/Infrastructure/Repositories/InventoryRepository.php',
    'app/Infrastructure/Repositories/InventoryIdempotencyRepository.php',
    'app/Infrastructure/Repositories/FolioRepository.php',
];
foreach ($runtimeFiles as $path) {
    $source = $read($path);
    if (preg_match('/FOR UPDATE[\s\S]{0,120}\$this->connection->pdo\(\)/i', $source) === 1) {
        throw new RuntimeException('Locking read appears bound to READ: ' . $path);
    }
}

echo "LOCKING_READ_PROVIDER_WIRING_DB_FREE_TEST=PASS\n";
