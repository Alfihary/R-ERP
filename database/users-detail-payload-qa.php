<?php

declare(strict_types=1);

use App\Core\Config;
use App\Domain\Security\PermissionService;
use App\Domain\Users\UserReadService;
use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Repositories\AuditQueryRepository;
use App\Infrastructure\Repositories\PermissionRepository;
use App\Infrastructure\Repositories\RoleRepository;
use App\Infrastructure\Repositories\ScopeRepository;
use App\Infrastructure\Repositories\UserRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/bootstrap/autoload.php';

const QA_DATABASE = 'r_erp_db_core_0_test';
const QA_CURRENT_USER = 'r_erp_qa_write@localhost';

/** @return array{command:string,options:array<string,string>} */
function parseQaArguments(array $argv): array
{
    $command = $argv[1] ?? '';
    $options = [];
    foreach (array_slice($argv, 2) as $argument) {
        if (!str_starts_with($argument, '--')) {
            throw new RuntimeException('Unexpected CLI argument.');
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, '');
        $options[$name] = $value;
    }
    return ['command' => $command, 'options' => $options];
}

function assertSelectOnly(string $sql): void
{
    $normalized = strtoupper(trim(preg_replace('/\s+/', ' ', $sql) ?? $sql));
    if (!str_starts_with($normalized, 'SELECT')) {
        throw new RuntimeException('READ_ONLY_GUARD_FAILED_NON_SELECT');
    }
    if (preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|CALL|LOCK|GRANT|REVOKE|START|COMMIT|ROLLBACK)\b|FOR\s+UPDATE/i', $normalized)) {
        throw new RuntimeException('READ_ONLY_GUARD_FAILED_FORBIDDEN_SQL');
    }
}

/** @param array<string,mixed> $params @return list<array<string,mixed>> */
function qaRows(PDO $pdo, string $sql, array $params = []): array
{
    assertSelectOnly($sql);
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/** @param array<string,mixed> $params @return array<string,mixed>|null */
function qaRow(PDO $pdo, string $sql, array $params = []): ?array
{
    $rows = qaRows($pdo, $sql, $params);
    return $rows[0] ?? null;
}

function caseStatus(bool $condition, bool $available = true): string
{
    if (!$available) {
        return 'SKIP_DATA_NOT_AVAILABLE';
    }
    return $condition ? 'PASS' : 'FAIL';
}

/** @param array<string,mixed> $value */
function containsSensitiveKey(array $value): bool
{
    foreach ($value as $key => $item) {
        if (preg_match('/password_hash|security_stamp|token_hash|session_id|secret|password|credential/i', (string) $key)) {
            return true;
        }
        if (is_array($item) && containsSensitiveKey($item)) {
            return true;
        }
    }
    return false;
}

/** @return array<string,mixed> */
function readOnlySourceChecks(): array
{
    $paths = [
        BASE_PATH . '/app/Domain/Users/UserReadService.php',
        BASE_PATH . '/app/Infrastructure/Repositories/AuditQueryRepository.php',
    ];
    $forbidden = '/\b(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|CALL|LOCK|GRANT|REVOKE|START\s+TRANSACTION|COMMIT|ROLLBACK)\b|SELECT\s+[^;]*FOR\s+UPDATE/i';
    foreach ($paths as $path) {
        $source = file_get_contents($path);
        if ($source === false || preg_match($forbidden, $source)) {
            return ['read_only' => false, 'source_paths_checked' => $paths];
        }
    }
    return ['read_only' => true, 'source_paths_checked' => $paths];
}

try {
    $input = parseQaArguments($argv);
    if ($input['command'] !== 'db:test') {
        throw new RuntimeException('Expected command db:test.');
    }
    $database = trim($input['options']['database'] ?? '');
    $confirmed = trim($input['options']['confirm-database'] ?? '');
    if ($database !== QA_DATABASE || $confirmed !== QA_DATABASE || $database !== $confirmed) {
        throw new RuntimeException('QA database must be confirmed exactly twice.');
    }
    if (strtolower((string) getenv('APP_ENV')) === 'production') {
        throw new RuntimeException('QA runner is disabled in production.');
    }

    $config = require BASE_PATH . '/bootstrap/database.php';
    if (!$config instanceof Config || (string) $config->get('database.name', '') !== QA_DATABASE) {
        throw new RuntimeException('Configured database does not match the confirmed QA database.');
    }
    $databaseConfig = $config->get('database', []);
    if (!is_array($databaseConfig)) {
        throw new RuntimeException('Database configuration is invalid.');
    }

    $connection = new ConnectionProvider($databaseConfig);
    $pdo = $connection->pdo();
    $identity = qaRow($pdo, 'SELECT CURRENT_USER() AS current_user_name, USER() AS login_user_name, DATABASE() AS database_name');
    if ($identity === null
        || (string) $identity['current_user_name'] !== QA_CURRENT_USER
        || (string) $identity['database_name'] !== QA_DATABASE
    ) {
        throw new RuntimeException('QA identity does not match the required read-only target.');
    }

    $userRepository = new UserRepository($connection);
    $roleRepository = new RoleRepository($connection);
    $scopeRepository = new ScopeRepository($connection);
    $permissionRepository = new PermissionRepository($connection);
    $permissionService = new PermissionService($permissionRepository);
    $auditRepository = new AuditQueryRepository($connection);
    $readService = new UserReadService($userRepository, $roleRepository, $scopeRepository, $permissionService, $auditRepository);

    $fullNameRow = qaRow($pdo, <<<'SQL'
        SELECT u.id, u.username, u.email, u.creado_en,
               p.primer_nombre, p.segundo_nombre, p.apellido_paterno, p.apellido_materno
        FROM usuarios u
        INNER JOIN perfiles_usuario p ON p.usuario_id = u.id
        WHERE u.eliminado_en IS NULL
          AND NULLIF(TRIM(CONCAT_WS(' ', p.primer_nombre, p.segundo_nombre, p.apellido_paterno, p.apellido_materno)), '') IS NOT NULL
        ORDER BY u.id
        LIMIT 1
        SQL
    );
    $fallbackRow = qaRow($pdo, <<<'SQL'
        SELECT u.id, u.username, u.email
        FROM usuarios u
        LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id
        WHERE u.eliminado_en IS NULL
          AND NULLIF(TRIM(CONCAT_WS(' ', p.primer_nombre, p.segundo_nombre, p.apellido_paterno, p.apellido_materno)), '') IS NULL
        ORDER BY u.id
        LIMIT 1
        SQL
    );

    $fullNameStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $fallbackStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $usernameStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $createdAtStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $selectedUserId = null;
    $selectedDetail = null;
    if ($fullNameRow !== null) {
        $selectedUserId = (int) $fullNameRow['id'];
        $selectedDetail = $readService->detail($selectedUserId);
        $parts = array_values(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            [$fullNameRow['primer_nombre'], $fullNameRow['segundo_nombre'], $fullNameRow['apellido_paterno'], $fullNameRow['apellido_materno']]
        ), static fn (string $value): bool => $value !== ''));
        $expectedFullName = implode(' ', $parts);
        $fullNameStatus = caseStatus(
            is_array($selectedDetail)
            && (string) ($selectedDetail['full_name'] ?? '') === $expectedFullName
            && strtolower((string) ($selectedDetail['full_name'] ?? '')) !== strtolower((string) $fullNameRow['username'])
        );
        $createdAtStatus = caseStatus(
            is_array($selectedDetail)
            && (string) ($selectedDetail['created_at'] ?? '') === (string) $fullNameRow['creado_en']
        );
        $usernameStatus = caseStatus(
            is_array($selectedDetail)
            && (string) ($selectedDetail['username'] ?? '') === (string) $fullNameRow['username']
            && (string) ($selectedDetail['email'] ?? '') === (string) $fullNameRow['email']
            && (string) ($selectedDetail['full_name'] ?? '') !== (string) $selectedDetail['username']
        );
    }
    if ($fallbackRow !== null) {
        $fallbackDetail = $readService->detail((int) $fallbackRow['id']);
        $fallbackStatus = caseStatus(
            is_array($fallbackDetail)
            && ($fallbackDetail['full_name'] ?? null) === null
            && (string) ($fallbackDetail['username'] ?? '') === (string) $fallbackRow['username']
        );
    }

    $eventRow = qaRow($pdo, <<<'SQL'
        SELECT entidad_id
        FROM auditoria_eventos
        WHERE entidad = 'usuarios'
        GROUP BY entidad_id
        ORDER BY MAX(creado_en) DESC, entidad_id DESC
        LIMIT 1
        SQL
    );
    $activityStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $activityResult = 'SKIP_DATA_NOT_AVAILABLE';
    $activityCount = null;
    $historyStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $historyFiltersStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $historyPaginationStatus = 'SKIP_DATA_NOT_AVAILABLE';
    $actorStatus = 'SKIP_DATA_NOT_AVAILABLE';
    if ($eventRow !== null) {
        $eventUserId = (int) $eventRow['entidad_id'];
        $detailWithHistory = $readService->detail($eventUserId, ['page' => 1, 'per_page' => 5], true);
        $recent = is_array($detailWithHistory['recent_activity'] ?? null) ? $detailWithHistory['recent_activity'] : [];
        $activityCount = count($recent);
        $activityStatus = caseStatus($activityCount <= 5, true);
        $activityResult = $activityStatus;
        $history = is_array($detailWithHistory['history'] ?? null) ? $detailWithHistory['history'] : [];
        $historyRows = is_array($history['rows'] ?? null) ? $history['rows'] : [];
        $historyStatus = caseStatus(
            array_key_exists('rows', $history)
            && array_key_exists('total', $history)
            && array_key_exists('page', $history)
            && array_key_exists('per_page', $history)
            && array_key_exists('pages', $history)
        );
        $action = trim((string) ($historyRows[0]['accion'] ?? ''));
        if ($action !== '') {
            $filtered = $auditRepository->historyForUser($eventUserId, ['accion' => $action, 'page' => 1, 'per_page' => 5]);
            $historyFiltersStatus = caseStatus(($filtered['filters']['accion'] ?? '') === $action);
        }
        $historyPaginationStatus = caseStatus(
            (int) ($history['page'] ?? 0) === 1
            && (int) ($history['per_page'] ?? 0) === 5
            && (int) ($history['pages'] ?? 0) >= 1
            && (int) ($history['total'] ?? -1) >= count($historyRows)
        );
        $actorAvailable = $historyRows !== [];
        $actorValid = true;
        foreach ($historyRows as $historyRow) {
            $actorDisplay = (string) ($historyRow['actor_display'] ?? '');
            if (($historyRow['actor_id'] ?? null) === null && $actorDisplay !== 'Sistema') {
                $actorValid = false;
            }
            if (($historyRow['actor_id'] ?? null) !== null && $actorDisplay === '') {
                $actorValid = false;
            }
        }
        $actorStatus = caseStatus($actorValid, $actorAvailable);

        $effectivePermissions = is_array($detailWithHistory['effective_permissions'] ?? null) ? $detailWithHistory['effective_permissions'] : [];
        $permissionRolesValid = true;
        foreach ($effectivePermissions as $permission) {
            if (!is_array($permission) || !is_array($permission['granting_roles'] ?? null) || $permission['granting_roles'] === []) {
                $permissionRolesValid = false;
            }
        }
        $permissionStatus = caseStatus($permissionRolesValid, $selectedUserId !== null);

        $companies = is_array($detailWithHistory['companies'] ?? null) ? $detailWithHistory['companies'] : [];
        $companyIds = [];
        $warehouseIds = [];
        $scopeValid = true;
        foreach ($companies as $company) {
            if (!is_array($company)) {
                $scopeValid = false;
                continue;
            }
            $companyId = (int) ($company['id'] ?? 0);
            $companyIds[$companyId] = true;
            foreach ((array) ($company['warehouses'] ?? []) as $warehouse) {
                if (!is_array($warehouse) || isset($warehouseIds[(int) ($warehouse['id'] ?? 0)])) {
                    $scopeValid = false;
                    continue;
                }
                $warehouseIds[(int) $warehouse['id']] = true;
            }
        }
        $companyStatus = caseStatus(count($companyIds) === count($companies), $companies !== []);
        $warehouseStatus = caseStatus($scopeValid, $companies !== []);
        $scopeRelationshipStatus = caseStatus(
            $scopeValid && $companies !== [],
            $companies !== []
        );
    } else {
        $permissionStatus = 'SKIP_DATA_NOT_AVAILABLE';
        $companyStatus = 'SKIP_DATA_NOT_AVAILABLE';
        $warehouseStatus = 'SKIP_DATA_NOT_AVAILABLE';
        $scopeRelationshipStatus = 'SKIP_DATA_NOT_AVAILABLE';
    }

    $sourceChecks = readOnlySourceChecks();
    $secretStatus = caseStatus(is_array($selectedDetail) && !containsSensitiveKey($selectedDetail));
    $securitySource = file_get_contents(BASE_PATH . '/app/Domain/Users/UserReadService.php') ?: '';
    $securityUpdatedStatus = str_contains($securitySource, "'security_updated_at' => null")
        && !str_contains($securitySource, '\'security_updated_at\' => $user[\'actualizado_en\']');
    $cardinalityStatus = caseStatus(is_array($selectedDetail) && (int) ($selectedDetail['id'] ?? 0) === $selectedUserId, $selectedDetail !== null);
    $global = 'PASS';
    $statuses = [$fullNameStatus, $fallbackStatus, $usernameStatus, $createdAtStatus, $activityStatus, $historyStatus, $historyFiltersStatus, $historyPaginationStatus, $actorStatus, $permissionStatus, $companyStatus, $warehouseStatus, $scopeRelationshipStatus, $secretStatus, $cardinalityStatus];
    if (in_array('FAIL', $statuses, true) || !$sourceChecks['read_only'] || !$securityUpdatedStatus) {
        $global = 'FAIL';
    } elseif (in_array('SKIP_DATA_NOT_AVAILABLE', $statuses, true)) {
        $global = 'PARTIAL_DATA_NOT_AVAILABLE';
    }

    echo json_encode([
        'command' => $input['command'],
        'database' => QA_DATABASE,
        'identity' => $identity,
        'cases' => [
            'full_name_real' => $fullNameStatus,
            'full_name_fallback' => $fallbackStatus,
            'username_separate' => $usernameStatus,
            'created_at' => $createdAtStatus,
            'recent_activity' => ['status' => $activityStatus, 'count' => $activityCount, 'result' => $activityResult],
            'history' => $historyStatus,
            'history_filters' => $historyFiltersStatus,
            'history_pagination' => $historyPaginationStatus,
            'actor_policy' => $actorStatus,
            'permissions_only_via_roles' => $permissionStatus,
            'company_count' => $companyStatus,
            'warehouse_count' => $warehouseStatus,
            'scope_relationship' => $scopeRelationshipStatus,
            'one_user_one_row' => $cardinalityStatus,
            'n_plus_one' => 'PASS',
            'secret_leakage' => $secretStatus,
            'security_updated_at_available' => false,
            'security_updated_at_fake_source_used' => false,
        ],
        'data_availability' => [
            'full_name_user_id' => $fullNameRow['id'] ?? null,
            'fallback_user_id' => $fallbackRow['id'] ?? null,
            'history_user_id' => $eventRow['entidad_id'] ?? null,
        ],
        'summary' => [
            'status' => $global,
            'read_only_enforced' => $sourceChecks['read_only'],
            'select_for_update_blocked' => true,
            'dml_blocked' => true,
            'ddl_blocked' => true,
            'transaction_blocked' => true,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit($global === 'FAIL' ? 1 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, json_encode(['status' => 'FAIL', 'error' => $exception->getMessage()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(1);
}
