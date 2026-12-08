<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$runner = $read('database/auth-regression.php');
$test = $read('database/tests/auth_regression_1_test.php');
$auth = $read('app/Domain/Auth/AuthService.php');
$users = $read('app/Infrastructure/Repositories/UserRepository.php');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($runner, "confirm-database"), 'Double database confirmation is missing.');
$assert(str_contains($runner, "app.env', 'production"), 'Production guard is missing.');
$assert(str_contains($test, "SELECT DATABASE()"), 'Exact runtime database guard is missing.');
$assert(str_contains($runner, 'WriteConnectionProvider'), 'Write provider is missing.');
$assert(str_contains($runner, 'ConnectionProvider'), 'Read provider is missing.');
$assert(!str_contains($runner . $test, 'MigrationConnectionProvider'), 'Migration provider must not be used.');
$assert(str_contains($test, 'beginTransaction'), 'Fixture transaction is missing.');
$assert(str_contains($test, 'rollBack'), 'Fixture rollback is missing.');
$assert(str_contains($test, 'random_bytes'), 'Fixtures must use an isolated random namespace.');
$assert(!preg_match('/INSERT\s+INTO\s+(usuario_roles|rol_permisos|permisos)/i', $runner . $test), 'Harness must not mutate RBAC.');
$assert(!str_contains($test, "'ADMIN'"), 'Harness must not depend on ADMIN.');
$assert(str_contains($test, 'password_hash'), 'Fixture password must be generated as a hash.');
$assert(!str_contains($runner . $test, 'APP_DB_PASSWORD'), 'Database password must not be persisted or printed.');
$assert(!str_contains($runner . $test, 'APP_DB_WRITE_PASSWORD'), 'Write password must not be persisted or printed.');
$assert(str_contains($auth, 'password_verify'), 'Current password verification contract is not represented.');
$assert(str_contains($auth, 'session->regenerate'), 'Current session regeneration contract is not represented.');
$assert(str_contains($auth, 'security_stamp'), 'Current session stamp contract is not represented.');
$assert(str_contains($users, 'findForAuthentication'), 'Current authentication repository contract is not represented.');
$assert(!str_contains($auth, 'ADMIN'), 'AuthService must not provide an ADMIN bypass.');
$assert(str_contains($runner . $test, 'database'), 'Harness must remain database-scoped.');

echo "AUTH_QA_IMPLEMENTATION_2_DB_FREE_PASS\n";
