<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$scope = $read('app/Infrastructure/Repositories/ScopeRepository.php');
$admin = $read('app/Domain/Users/UserAdminService.php');
$controller = $read('app/Http/Controllers/AdminUserController.php');
$test = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$test(str_contains($scope, 'normalizeUserScopeAssignments'), 'Scope normalization is missing.');
$test(str_contains($scope, 'filter_var($rawCompanyId'), 'Company IDs must be strictly validated.');
$test(str_contains($scope, 'filter_var($rawWarehouseId'), 'Warehouse IDs must be strictly validated.');
$test(str_contains($scope, 'empresa_id = :company_id'), 'Warehouse/company relation guard is missing.');
$test(str_contains($scope, 'currentUserScopeForWrite'), 'Current scope snapshot is missing.');
$test(str_contains($scope, 'scopeDiff'), 'Scope diff calculation is missing.');
$test(str_contains($scope, 'FOR UPDATE'), 'Scope writes must lock current assignments.');
$test(str_contains($scope, 'companies_added'), 'Company addition audit diff is missing.');
$test(str_contains($scope, 'warehouses_removed'), 'Warehouse removal audit diff is missing.');
$test(str_contains($admin, 'recordScopeAudit'), 'Scope audit helper is missing.');
$test(str_contains($admin, "'scope_assignments'"), 'Multi-scope request contract is missing.');
$test(str_contains($admin, 'array_key_exists(\'scope_assignments\''), 'Legacy and explicit scope inputs are not distinguished.');
$test(str_contains($admin, 'scope_explicit'), 'Scope compatibility flag is missing.');
$test(str_contains($controller, "'scope_assignments'"), 'Controller does not pass multi-scope input.');
$test(!str_contains($scope, 'DROP '), 'Scope repository must not drop data.');
$test(!str_contains($scope, 'TRUNCATE '), 'Scope repository must not truncate data.');
$test(!str_contains($scope, 'MigrationConnectionProvider'), 'Migration provider must not reach scope runtime.');

echo "USERS_1D_ADMIN_MULTISCOPE_DB_FREE_PASS\n";
