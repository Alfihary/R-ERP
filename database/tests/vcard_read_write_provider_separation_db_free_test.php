<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

$readme = static function (string $path): string {
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Unable to read ' . $path);
    }

    return $contents;
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$userVcard = $readme($root . '/app/Infrastructure/Repositories/UserVcardRepository.php');
$privacy = $readme($root . '/app/Infrastructure/Repositories/VcardPrivacyRepository.php');
$products = $readme($root . '/app/Infrastructure/Repositories/VcardProductRepository.php');
$profile = $readme($root . '/app/Infrastructure/Repositories/ProfileRepository.php');
$photo = $readme($root . '/app/Infrastructure/Repositories/UserPhotoRepository.php');
$service = $readme($root . '/app/Domain/Vcards/VcardService.php');
$productService = $readme($root . '/app/Domain/Vcards/VcardProductService.php');
$bootstrap = $readme($root . '/bootstrap/app.php');

$assert(str_contains($userVcard, 'WriteConnectionProvider'), 'User vCard write provider missing.');
$assert(str_contains($userVcard, '($lock ? $this->writeConnection : $this->connection)'), 'vCard lock does not select write provider.');
$assert(str_contains($userVcard, '$pdo = $this->writeConnection->pdo();'), 'vCard transaction is not write-bound.');
$assert(str_contains($privacy, 'listByVcardWrite'), 'Privacy write read seam missing.');
$assert(str_contains($privacy, '$this->writeConnection->pdo()->prepare'), 'Privacy DML is not write-bound.');
$assert(str_contains($products, 'return $this->writeConnection->pdo();'), 'Product transaction PDO is not write-bound.');
$assert(str_contains($products, '$this->connection->pdo()->prepare'), 'Product read provider is not used.');
$assert(str_contains($profile, '$this->writeConnection->pdo()->prepare'), 'Profile DML is not write-bound.');
$assert(str_contains($photo, '($lock ? $this->writeConnection : $this->connection)'), 'Photo lock does not select write provider.');
$assert(str_contains($service, '$vcard = $this->vcards->findByUser($usuarioId, false);'), 'Private vCard read is not unlocked.');
$assert(!str_contains(substr($service, strpos($service, 'public function obtenerConfiguracionPrivada')), 'return $this->asegurarVcard'), 'Private vCard GET still auto-creates.');
$assert(str_contains($productService, '$vcard = $this->vcards->obtenerConfiguracionPrivada($usuarioId);'), 'Private product listing still ensures vCard.');
$assert(str_contains($bootstrap, 'new UserVcardRepository($connection, $writeConnectionProvider)'), 'Bootstrap does not wire vCard write provider.');
$assert(str_contains($bootstrap, 'new ProfileRepository($connection, $writeConnectionProvider)'), 'Bootstrap does not wire profile write provider.');
$assert(!str_contains($userVcard . $privacy . $products . $service, 'enqueueConfigured'), 'vCard code must not enqueue mail.');

echo "vcard_read_write_provider_separation_db_free_test=PASS\n";
