<?php

declare(strict_types=1);

$base = dirname(__DIR__, 2);
$harness = $base . '/database/tp_flow_4b4m_functional_target_runtime.php';
$launcher = $base . '/database/manual/tp_flow_4b4j_run_target_runtime.ps1';

foreach ([$harness, $launcher] as $file) {
    if (!is_file($file)) { throw new RuntimeException('missing:' . $file); }
}
$source = file_get_contents($harness);
$launcherSource = file_get_contents($launcher);
foreach ([
    "'--preflight'", "'--grants'", "'--smoke'", "'--full'", 'ReadConnectionProvider',
    'WriteConnectionProvider', 'ResponsibleRecipientResolver',
    'ProductRequestTicketService', 'ProductTicketEmailNotificationService',
    'ProductTicketEmailOutboxService', 'try {', 'finally {',
    'tickets_productos_correos', 'series_documentales', 'DELETE FROM', 'r_erp_db_core_0_test',
    'consulta@localhost', 'r_erp_tickets_write@localhost',
    'smtp_connections', 'worker_runtime_executed',
    'TpFlow4b4nFailingOutboxRepository',
    'TPFLOW4B4O_INJECTED_OUTBOX_FAILURE',
    'comment_outbox_failure', 'attachment_outbox_failure',
    'FULL_OUTBOX_ASSERTION_FAILED',
    'FULL_OUTBOX_RECIPIENT_DEDUPE_ASSERTION_FAILED',
    'FULL_ATTACHMENT_FAILURE_NOT_OBSERVED',
] as $needle) {
    if (!str_contains($source, $needle)) { throw new RuntimeException('harness_contract_missing:' . $needle); }
}
foreach (['comment_responsible_to_requester', 'comment_requester_to_responsibles', 'comment_dedupe_occurrences', 'attachment_both_directions', 'comment_outbox_failure', 'attachment_outbox_failure', 'cancelled_terminal', 'zero_responsible', 'final_approval_single_outbox', 'final_rejection_single_outbox'] as $scenario) {
    if (!str_contains($source, $scenario)) { throw new RuntimeException('full_scenario_missing:' . $scenario); }
}
foreach (['transaction_started', 'transaction_rolled_back', 'rows_before_rollback', 'rows_after_rollback', 'persistent_rows_after'] as $ledgerField) {
    if (!str_contains($source, $ledgerField)) { throw new RuntimeException('rollback_ledger_missing:' . $ledgerField); }
}
foreach ([
    '[string]$RuntimeMode', "'--' + " . '$RuntimeMode', 'TARGET_DATABASE_CONFIRMATION_REQUIRED',
    'ROOT_RUNTIME_FORBIDDEN', 'QA_SETUP_RUNTIME_FORBIDDEN',
] as $needle) {
    if (!str_contains($launcherSource, $needle)) { throw new RuntimeException('launcher_guard_missing:' . $needle); }
}
foreach (preg_split('/\R/', $source) ?: [] as $line) {
    if (preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $line)
        && preg_match('/\b(4612|4613|1001|698|root|r_erp_tickets_qa_setup)\b/i', $line)) {
        throw new RuntimeException('unsafe_fixture_identity_usage');
    }
}
if (preg_match('/\b(TRUNCATE|MailOutboxProcessor|SMTP|mail\s*\(\s*)\b/i', $source)) {
    throw new RuntimeException('forbidden_runtime_operation');
}
echo "PASS\n";
