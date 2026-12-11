<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$runnerPath = $root . '/database/users-detail-payload-qa.php';
$runner = file_get_contents($runnerPath);

if ($runner === false) {
    fwrite(STDERR, "USERS_DETAIL_PAYLOAD_QA_RUNNER_DB_FREE_PASS=FAIL file_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) {
        $failures[] = $name;
    }
};

$expect(str_contains($runner, "'db:test'"), 'db_test_command_guard');
$expect(str_contains($runner, "const QA_DATABASE = 'r_erp_db_core_0_test'"), 'fixed_qa_database');
$expect(str_contains($runner, "const QA_CURRENT_USER = 'r_erp_qa_write@localhost'"), 'fixed_qa_identity');
$expect(str_contains($runner, '$database !== QA_DATABASE || $confirmed !== QA_DATABASE'), 'double_database_guard');
$expect(str_contains($runner, "getenv('APP_ENV')") && str_contains($runner, "'production'"), 'production_guard');
$expect(str_contains($runner, "SELECT CURRENT_USER()") && str_contains($runner, "DATABASE()"), 'identity_select');
$expect(str_contains($runner, 'function assertSelectOnly'), 'select_guard');
$expect(str_contains($runner, 'FOR\\s+UPDATE'), 'select_for_update_guard');
$expect(!preg_match('/[\'\"]\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|CALL|LOCK|GRANT|REVOKE|START\s+TRANSACTION|COMMIT|ROLLBACK)\s+/i', $runner), 'runner_has_no_dml_ddl_transaction');
$expect(str_contains($runner, 'SELECT entidad_id') && str_contains($runner, 'LIMIT 1'), 'dynamic_user_selection');
$expect(!preg_match('/(?:user|usuario)[ _-]?id\s*[:=]\s*\d+/i', $runner), 'no_hardcoded_user_ids');
$expect(str_contains($runner, 'SKIP_DATA_NOT_AVAILABLE'), 'pass_skip_fail_model');
$expect(str_contains($runner, 'historyForUser'), 'history_source_reused');
$expect(str_contains($runner, 'per_page' . "' => 5"), 'recent_activity_limit_five');
$expect(!preg_match('/echo\s+\$[^;]*(password_hash|token_hash|session_id|secret|password)/i', $runner), 'no_secret_output');
$expect(str_contains($runner, 'security_updated_at_fake_source_used') && str_contains($runner, 'false'), 'security_updated_at_fallback_guard');
$expect(str_contains($runner, 'JSON_PRETTY_PRINT'), 'json_output');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_PAYLOAD_QA_RUNNER_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_PAYLOAD_QA_RUNNER_DB_FREE_PASS=PASS\n";
