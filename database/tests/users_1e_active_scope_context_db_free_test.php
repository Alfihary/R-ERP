<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
define('BASE_PATH', $root);
require $root . '/bootstrap/autoload.php';
$read = static fn (string $path): string => file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$contextService = $read('app/Domain/Scope/ScopeContextService.php');
$context = $read('app/Domain/Scope/ScopeContext.php');
$effective = $read('app/Domain/Scope/EffectiveScope.php');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($contextService, "active_company_id"), 'Active company session key is missing.');
$assert(str_contains($contextService, "active_warehouse_id"), 'Active warehouse session key is missing.');
$assert(str_contains($contextService, 'changeCompanyForUser'), 'Company context switching is missing.');
$assert(str_contains($contextService, 'positiveSessionId'), 'Session IDs are not strictly normalized.');
$assert(str_contains($contextService, 'defaultWarehouse'), 'Deterministic context initialization is missing.');
$assert(str_contains($contextService, 'findPair'), 'Company/warehouse relation guard is missing.');
$assert(str_contains($contextService, 'readModelForUser'), 'Active scope read model is missing.');
$assert(str_contains($context, 'available_warehouses_for_active_company'), 'Filtered warehouse read model is missing.');
$assert(str_contains($effective, "company_id"), 'Effective scope must retain company relationships.');
$assert(!str_contains($contextService, 'INSERT INTO'), 'Context switching must not write DB.');
$assert(!str_contains($contextService, 'UPDATE '), 'Context switching must not update DB.');
$assert(!str_contains($contextService, 'MigrationConnectionProvider'), 'Migration provider must not reach context runtime.');

$records = [
    'companies' => [
        ['id' => 1, 'code' => 'A', 'name' => 'Empresa A'],
        ['id' => 2, 'code' => 'B', 'name' => 'Empresa B'],
    ],
    'warehouses' => [
        ['id' => 10, 'company_id' => 1, 'code' => 'A1', 'name' => 'Almacén A1'],
        ['id' => 11, 'company_id' => 1, 'code' => 'A2', 'name' => 'Almacén A2'],
        ['id' => 20, 'company_id' => 2, 'code' => 'B1', 'name' => 'Almacén B1'],
    ],
];
$repository = new class ($records) implements App\Domain\Scope\ScopeRepositoryInterface {
    public function __construct(private array &$records) { }
    public function companiesForUser(int $userId): array { return $this->records['companies']; }
    public function warehousesForUser(int $userId): array { return $this->records['warehouses']; }
};
$sessionPath = sys_get_temp_dir();
ini_set('session.use_cookies', '0');
session_save_path($sessionPath);
session_name('r_erp_1e_' . getmypid());
session_start();
$session = new App\Core\Session([]);
$service = new App\Domain\Scope\ScopeContextService(
    new App\Domain\Scope\UserScopeService($repository),
    $session
);
$initial = $service->resolveForUser(1);
$assert($initial->hasActiveContext(), 'A valid initial context must be selected.');
$assert($initial->activeCompany()['id'] === 1 && $initial->activeWarehouse()['id'] === 10, 'Initial context must be deterministic.');
$assert($service->changeForUser(1, 2, 20), 'Valid warehouse switch must pass.');
$assert(!$service->changeForUser(1, 1, 20), 'Cross-company warehouse switch must fail.');
$assert($service->changeCompanyForUser(1, 1), 'Company switch must select a compatible warehouse.');
$records['warehouses'] = [$records['warehouses'][0], $records['warehouses'][1]];
$revalidated = $service->resolveForUser(1);
$assert($revalidated->activeCompany()['id'] === 1 && $revalidated->activeWarehouse()['id'] === 10, 'Invalidated context must recover.');
$records['companies'] = [];
$records['warehouses'] = [];
$empty = $service->resolveForUser(1);
$assert(!$empty->hasActiveContext() && !$empty->hasScope(), 'Zero operational scope must fail closed.');
session_destroy();

echo "USERS_1E_ACTIVE_SCOPE_CONTEXT_DB_FREE_PASS\n";
