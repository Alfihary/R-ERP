<?php

declare(strict_types=1);

$base = dirname(__DIR__, 2);
$console = (string) file_get_contents($base . '/database/console.php');
$provider = (string) file_get_contents($base . '/app/Infrastructure/Database/MigrationConnectionProvider.php');
$config = (string) file_get_contents($base . '/config/database.php');

$checks = [
    'migration_config_keys' => str_contains($config, 'APP_DB_MIGRATION_USER')
        && str_contains($config, 'APP_DB_MIGRATION_PASSWORD'),
    'dedicated_provider' => str_contains($provider, 'MigrationConnectionProvider')
        && str_contains($provider, "['migration']")
        && str_contains($provider, 'Connection::create'),
    'console_uses_provider' => str_contains($console, 'new MigrationConnectionProvider')
        && str_contains($console, '$migrationProvider->pdo()')
        && !str_contains($console, 'Connection::create($databaseConfig)'),
    'no_application_provider_for_ddl' => !str_contains($console, 'new ConnectionProvider')
        && !str_contains($console, 'new WriteConnectionProvider'),
    'identity_guard' => str_contains($console, 'CURRENT_USER()')
        && str_contains($console, 'consulta')
        && str_contains($console, 'r_erp_tickets_write'),
    'target_guard' => str_contains($console, 'APP_ENV')
        && str_contains($console, 'production')
        && str_contains($console, 'APP_DB_NAME'),
    'privilege_preflight' => str_contains($console, 'SHOW GRANTS')
        && str_contains($console, 'REFERENCES')
        && str_contains($console, 'ALL PRIVILEGES'),
    'no_secret_output' => !str_contains($console, 'APP_DB_MIGRATION_PASSWORD')
        && !str_contains($console, 'password'),
    'no_targeted_runner_dependency' => !str_contains($console, 'migrateTargeted'),
];

$failed = array_keys(array_filter($checks, static fn (bool $passed): bool => !$passed));
if ($failed !== []) {
    echo json_encode(['status' => 'FAIL', 'failed' => $failed], JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(1);
}

echo json_encode([
    'status' => 'PASS',
    'checks' => count($checks),
    'passed' => count($checks),
    'database_connections' => 0,
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
