<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static function (string $path) use ($root): string {
    $source = file_get_contents($root . '/' . $path);
    if (!is_string($source)) {
        throw new RuntimeException('Could not read ' . $path . '.');
    }
    return $source;
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$permissionRepository = $read('app/Infrastructure/Repositories/PermissionRepository.php');
$permissionService = $read('app/Domain/Security/PermissionService.php');
$auditQuery = $read('app/Infrastructure/Repositories/AuditQueryRepository.php');
$scopeRepository = $read('app/Infrastructure/Repositories/ScopeRepository.php');
$roleRepository = $read('app/Infrastructure/Repositories/RoleRepository.php');
$userReadService = $read('app/Domain/Users/UserReadService.php');

$assert(str_contains($permissionRepository, 'effectivePermissionsForUser'), 'Effective permission repository contract missing.');
$assert(str_contains($permissionRepository, 'GROUP BY') === false, 'Permission grouping must be deduplicated in the read model, not by unsafe SQL aggregation.');
$assert(str_contains($permissionRepository, 'u.activo = 1'), 'Inactive users must not receive effective permissions.');
$assert(str_contains($permissionRepository, 'r.activo = 1'), 'Inactive roles must be ignored.');
$assert(str_contains($permissionRepository, 'rp.activo = 1'), 'Inactive role assignments must be ignored.');
$assert(str_contains($permissionRepository, 'p.activo = 1'), 'Inactive permissions must be ignored.');
$assert(str_contains($permissionService, 'effectivePermissionsForUser'), 'Effective permission service contract missing.');
$assert(str_contains($permissionService, 'return []'), 'Invalid users must receive no effective permissions.');
$assert(str_contains($auditQuery, 'historyForUser'), 'User history query missing.');
$assert(str_contains($auditQuery, 'a.entidad = :entidad'), 'History must be scoped to the target user entity.');
$assert(str_contains($auditQuery, 'ORDER BY a.creado_en DESC, a.id DESC'), 'History ordering is not stable and newest-first.');
$assert(str_contains($auditQuery, 'Usuario eliminado'), 'Deleted actor fallback missing.');
$assert(str_contains($auditQuery, 'Sistema'), 'System actor fallback missing.');
$assert(str_contains($scopeRepository, 'groupedScopeForAdmin'), 'Grouped administrative scope read model missing.');
$assert(str_contains($roleRepository, 'activeRoleDetailsForUser'), 'Role detail read model missing.');
$assert(str_contains($userReadService, "'ACTIVE'"), 'ACTIVE lifecycle missing.');
$assert(str_contains($userReadService, "'INACTIVE'"), 'INACTIVE lifecycle missing.');
$assert(str_contains($userReadService, "'DELETED'"), 'DELETED lifecycle missing.');
$assert(str_contains($userReadService, "'effective_permissions'"), 'User detail effective permissions missing.');
$assert(str_contains($userReadService, "'granting_roles'" ) === false, 'User service must consume the permission contract, not duplicate role grouping.');
$assert(!str_contains($userReadService, 'WriteConnectionProvider'), 'User read service must not use WRITE provider.');

echo "USERS_1C_PERMISSIONS_HISTORY_LIFECYCLE_DB_FREE_PASS\n";
