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

$classification = $read('app/Infrastructure/Repositories/ClassificationRepository.php');
$assert(str_contains($classification, 'WriteConnectionProvider'), 'classification write provider missing');
$assert(str_contains($classification, '$forUpdate ? $this->writeConnection->pdo() : $this->connection->pdo()'), 'classification read/lock split missing');
$assert(str_contains($classification, 'private readonly ConnectionProvider $connection'), 'classification read provider missing');
$assert(str_contains($classification, 'private readonly WriteConnectionProvider $writeConnection'), 'classification write dependency missing');
$assert(str_contains($classification, 'public function codeExistsForUpdate'), 'classification transaction read missing');

$repositories = [
    'ProductFamilyRepository.php' => ['producto_familias', 'producto_familia_atributos'],
    'ProductAttributeRepository.php' => ['atributos_producto', 'valores_atributo_producto'],
    'ProductVariantRepository.php' => ['producto_familia_miembros', 'producto_variante_valores'],
    'ProductKitRepository.php' => ['productos_kit_componentes'],
    'ProductSimilarRepository.php' => ['producto_similares'],
    'ProductImportRunRepository.php' => ['producto_importaciones'],
];
foreach ($repositories as $file => $tables) {
    $source = $read('app/Infrastructure/Repositories/' . $file);
    $assert(str_contains($source, 'WriteConnectionProvider'), $file . ' write provider missing');
    $assert(str_contains($source, '$this->connection->pdo()'), $file . ' read provider missing');
    $assert(str_contains($source, '$this->writeConnection->pdo()'), $file . ' write provider usage missing');
    foreach ($tables as $table) {
        $assert(str_contains($source, $table), $file . ' table evidence missing: ' . $table);
    }
}

$services = [
    'app/Domain/Products/ProductVariantService.php',
    'app/Domain/Products/ProductKitService.php',
    'app/Domain/Products/ProductSimilarService.php',
    'app/Domain/Products/Import/ProductImportBatchService.php',
];
foreach ($services as $path) {
    $source = $read($path);
    $assert(str_contains($source, 'WriteConnectionProvider'), $path . ' transaction provider missing');
    $assert(str_contains($source, 'beginTransaction'), $path . ' transaction evidence missing');
}

$bootstrap = $read('bootstrap/app.php');
$routes = $read('routes/web.php');
$assert(str_contains($bootstrap, 'new ClassificationRepository($connection, $writeConnectionProvider)'), 'classification composition root mismatch');
$assert(str_contains($bootstrap, 'new ProductFamilyRepository($connection, $writeConnectionProvider)'), 'family composition root mismatch');
$assert(str_contains($bootstrap, 'new ProductAttributeRepository($connection, $writeConnectionProvider)'), 'attribute composition root mismatch');
$assert(str_contains($bootstrap, 'new ProductVariantRepository($connection, $writeConnectionProvider)'), 'variant composition root mismatch');
$assert(str_contains($bootstrap, 'new ProductKitRepository($connection, $writeConnectionProvider)'), 'kit composition root mismatch');
$assert(str_contains($bootstrap, 'new ProductSimilarRepository($connection, $writeConnectionProvider)'), 'similar composition root mismatch');
$assert(str_contains($routes, 'new ProductImportRunRepository($productImportConnection, $productImportWriteConnection)'), 'import composition root mismatch');
$assert(!str_contains(implode("\n", array_map(static fn(string $file): string => $read('app/Infrastructure/Repositories/' . $file), array_keys($repositories))), 'MigrationConnectionProvider'), 'migration provider leaked into product runtime');
$assert(!str_contains($classification, 'new PDO('), 'direct PDO bypass in classification');

echo "PRODUCT_WRITE_PROVIDER_WIRING_DB_FREE_TEST=PASS\n";
