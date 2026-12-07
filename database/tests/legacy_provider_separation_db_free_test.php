<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$read = static function (string $relativePath) use ($root): string {
    $source = file_get_contents($root . '/' . $relativePath);

    if (!is_string($source)) {
        throw new RuntimeException('Could not read ' . $relativePath . '.');
    }

    return $source;
};

$repositories = [
    'FolioSeriesRepository' => 'app/Infrastructure/Repositories/FolioSeriesRepository.php',
    'FolioRepository' => 'app/Infrastructure/Repositories/FolioRepository.php',
    'PriceListRepository' => 'app/Infrastructure/Repositories/PriceListRepository.php',
    'ProductPriceRepository' => 'app/Infrastructure/Repositories/ProductPriceRepository.php',
    'ProductPriceHistoryRepository' => 'app/Infrastructure/Repositories/ProductPriceHistoryRepository.php',
    'ExchangeRateRepository' => 'app/Infrastructure/Repositories/ExchangeRateRepository.php',
    'PriceAuthorizationRepository' => 'app/Infrastructure/Repositories/PriceAuthorizationRepository.php',
    'MailConfigurationRepository' => 'app/Infrastructure/Repositories/MailConfigurationRepository.php',
];

$sources = [];
foreach ($repositories as $name => $path) {
    $sources[$name] = $read($path);
    $assert(str_contains($sources[$name], 'WriteConnectionProvider'), $name . ' lacks WRITE provider.');
    $assert(str_contains($sources[$name], 'private readonly ConnectionProvider $connection'), $name . ' lacks READ provider.');
}

$assert(
    str_contains($sources['FolioRepository'], '$this->writeConnection->pdo()->prepare('),
    'Folio lock/DML path is not WRITE-backed.'
);
$assert(
    str_contains($sources['ProductPriceRepository'], '$this->writeConnection->pdo()->commit()'),
    'Product price transaction is not WRITE-backed.'
);
$assert(
    str_contains($sources['ProductPriceHistoryRepository'], '$this->writeConnection->pdo()->lastInsertId()'),
    'Product price history INSERT is not WRITE-backed.'
);
$assert(
    !str_contains($sources['MailConfigurationRepository'], 'ConnectionProvider|WriteConnectionProvider'),
    'Mail configuration retains ambiguous provider contract.'
);

$bootstrap = $read('bootstrap/app.php');
$assert(
    str_contains($bootstrap, 'new ProductPriceRepository($connection, $writeConnectionProvider)'),
    'Product price READ/WRITE wiring is missing.'
);
$assert(
    str_contains($bootstrap, 'new ProductPriceHistoryRepository($connection, $writeConnectionProvider)'),
    'Product price history READ/WRITE wiring is missing.'
);
$assert(
    str_contains($bootstrap, 'new MailConfigurationRepository($connection, $writeConnectionProvider)'),
    'Mail configuration READ/WRITE wiring is missing.'
);
$assert(
    !str_contains($bootstrap, 'new MigrationConnectionProvider('),
    'Migration provider must not be constructed for application services.'
);

echo "LEGACY_PROVIDER_SEPARATION_DB_FREE_PASS\n";
