<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$service = file_get_contents($root . '/app/Domain/Users/UserReadService.php');
$repository = file_get_contents($root . '/app/Infrastructure/Repositories/UserRepository.php');
$controller = file_get_contents($root . '/app/Http/Controllers/AdminUserController.php');
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$audit = file_get_contents($root . '/app/Infrastructure/Repositories/AuditQueryRepository.php');

if ($service === false || $repository === false || $controller === false || $view === false || $audit === false) {
    fwrite(STDERR, "USERS_DETAIL_PAYLOAD_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) {
        $failures[] = $name;
    }
};

$expect(strpos($service, "'full_name' =>") !== false, 'full_name_payload');
$expect(strpos($service, 'private function fullName') !== false, 'full_name_single_composer');
$expect(strpos($service, '\'created_at\' => $user[\'creado_en\']') !== false, 'created_at_real_source');
$expect(strpos($view, "'full_name'") !== false && strpos($view, "'No disponible'") !== false, 'summary_full_name_contract');
$expect(strpos($view, 'recent_activity') !== false, 'recent_activity_payload');
$expect(strpos($service, 'historyForUser($userId, $historyFilters)') !== false, 'history_source_reused');
$expect(strpos($service, "['page' => 1, 'per_page' => 5]") !== false, 'recent_activity_limit');
$expect(strpos($controller, "'auditoria.ver'") !== false && strpos($controller, '$canSeeHistory') !== false, 'history_permission_preserved');
$expect(strpos($audit, "WHEN a.actor_usuario_id IS NULL THEN 'Sistema'") !== false, 'actor_system_policy');
$expect(strpos($audit, "WHEN u.id IS NULL THEN 'Usuario eliminado'") !== false, 'actor_deleted_policy');
$expect(strpos($repository, 'u.creado_en') !== false, 'repository_created_at');
$expect(strpos($service, 'WriteConnectionProvider') === false, 'read_service_no_write_provider');
$expect(strpos($service, 'password_hash') === false && strpos($service, 'security_stamp') === false, 'payload_no_secret_material');
$expect(strpos($view, 'password_hash') === false && strpos($view, 'security_stamp') === false, 'view_no_secret_material');
$detailService = strstr($service, 'public function list(', true) ?: $service;
$expect(substr_count($detailService, 'historyForUser(') === 2, 'bounded_history_queries');
$expect(strpos($service, 'foreach ($roles') === false && strpos($service, 'foreach ($companies') === false, 'no_n_plus_one_loops');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_PAYLOAD_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_PAYLOAD_DB_FREE_PASS=PASS\n";
