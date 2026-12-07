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
    'UserRepository' => 'app/Infrastructure/Repositories/UserRepository.php',
    'RoleRepository' => 'app/Infrastructure/Repositories/RoleRepository.php',
    'ScopeRepository' => 'app/Infrastructure/Repositories/ScopeRepository.php',
    'UserCredentialRepository' => 'app/Infrastructure/Repositories/UserCredentialRepository.php',
    'CredentialTokenRepository' => 'app/Infrastructure/Repositories/CredentialTokenRepository.php',
    'AuditRepository' => 'app/Infrastructure/Repositories/AuditRepository.php',
];

$sources = [];
foreach ($repositories as $name => $path) {
    $sources[$name] = $read($path);
    $assert(str_contains($sources[$name], 'WriteConnectionProvider'), $name . ' lacks WRITE provider.');
    $assert(str_contains($sources[$name], 'private readonly ConnectionProvider'), $name . ' lacks READ provider.');
}

$assert(str_contains($sources['UserRepository'], 'findByIdForUpdate'), 'User lock path missing.');
$assert(str_contains($sources['UserRepository'], '$this->writeConnection->pdo()->prepare('), 'User DML/lock path is not WRITE-backed.');
$assert(str_contains($sources['RoleRepository'], 'userHasActiveRoleCodeForWrite'), 'ADMIN authority guard support missing.');
$assert(str_contains($sources['RoleRepository'], 'activeRolesForUserForWrite'), 'Role transaction read support missing.');
$assert(str_contains($sources['ScopeRepository'], 'replaceUserScopeAssignments'), 'Multi-scope write path missing.');
$assert(str_contains($sources['ScopeRepository'], 'empresa_id = :company_id'), 'Company/warehouse relation guard missing.');
$assert(str_contains($sources['CredentialTokenRepository'], 'credentialIdByUserForWrite'), 'WRITE credential lookup missing.');

$users = $read('app/Domain/Users/UserAdminService.php');
$assert(str_contains($users, 'assertRoleAuthority'), 'ADMIN role authority guard missing.');
$assert(str_contains($users, 'assertNotSelf'), 'Self-modification guard missing.');
$assert(str_contains($users, 'usuario.scope_actualizado'), 'Scope audit event missing.');
$assert(str_contains($users, 'scope_assignments'), 'Multi-company/multi-warehouse input missing.');

$auth = $read('app/Domain/Auth/AuthService.php');
$assert(str_contains($auth, 'password_needs_rehash'), 'Password rehash policy missing.');
$assert(str_contains($auth, 'auth.login.exitoso'), 'Successful login audit missing.');
$assert(str_contains($auth, 'auth.login.fallido'), 'Failed login audit missing.');

$bootstrap = $read('bootstrap/app.php');
$assert(str_contains($bootstrap, 'new UserRepository($connection, $writeConnectionProvider)'), 'User READ/WRITE wiring missing.');
$assert(str_contains($bootstrap, 'new ScopeRepository($connection, $writeConnectionProvider)'), 'Scope READ/WRITE wiring missing.');
$assert(str_contains($bootstrap, 'new AuditRepository($connection, $writeConnectionProvider)'), 'Audit WRITE wiring missing.');
$assert(str_contains($bootstrap, 'new AuthService(new UserRepository($connection, $writeConnectionProvider), $session, $audit)'), 'Auth audit/WRITE wiring missing.');
$assert(!str_contains($bootstrap, 'MigrationConnectionProvider'), 'Migration provider must not reach application services.');

$routes = $read('routes/web.php');
$assert(str_contains($routes, "usuarios.roles"), 'Role permission route guard missing.');
$assert(str_contains($routes, "usuarios.password"), 'Password permission route guard missing.');

echo "USERS_PROVIDER_SECURITY_FOUNDATION_DB_FREE_PASS\n";
