<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');
$historyView = file_get_contents($root . '/app/Views/admin/users/history.php');

if ($view === false || $css === false || $historyView === false) {
    fwrite(STDERR, "USERS_DETAIL_HISTORY_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$start = strpos($view, 'id="detail-panel-history"');
$end = strlen($view);
$panel = $start !== false ? substr($view, $start, $end - $start) : '';

$expect($panel !== '', 'history_panel_extractable');
$expect(strpos($panel, 'Trazabilidad') === false, 'history_placeholder_kicker_removed');
$expect(strpos($panel, 'Consulta el Historial para ver filtros y eventos reales.') === false, 'history_placeholder_removed');
$expect(strpos($panel, 'users-history-detail-filters') !== false, 'history_filters');
$expect(strpos($panel, 'name="date_from"') !== false && strpos($panel, 'name="action"') !== false && strpos($panel, 'name="actor"') !== false, 'history_filter_contract');
$expect(strpos($panel, 'users-history-detail-table-card') !== false, 'history_table_card');
$expect(strpos($panel, '<th>Fecha y hora</th>') !== false && strpos($panel, '<th>Acción</th>') !== false && strpos($panel, '<th>Actor</th>') !== false && strpos($panel, '<th>Descripción</th>') !== false, 'history_table_columns');
$expect(strpos($panel, 'users-history-detail-pagination') !== false && strpos($panel, 'Anterior') !== false && strpos($panel, 'Siguiente') !== false, 'history_pagination');
$expect(strpos($panel, 'Abrir vista completa') !== false, 'history_external_action');
$expect(strpos($panel, 'historyForUser') === false && strpos($panel, 'auditoria_eventos') === false, 'no_duplicate_history_query');
$expect(strpos($panel, '18 eventos') === false && strpos($panel, 'Ver roles') === false, 'no_demo_history_rows');
$expect(strpos($css, '.users-history-detail-filters { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr));') !== false, 'desktop_history_filters');
$expect(strpos($css, '.users-history-detail-filters { grid-template-columns: 1fr; }') !== false || strpos($css, 'users-security-state-grid, .users-security-form, .users-history-detail-filters { grid-template-columns: 1fr; }') !== false, 'mobile_history_filters');
$expect(strpos($css, '.users-history-detail-table-card {') !== false && strpos($css, '.users-history-detail-pagination {') !== false, 'history_surfaces_and_footer');
$expect(strpos($historyView, 'history') !== false && strpos($historyView, 'date_from') !== false && strpos($historyView, 'actor') !== false, 'existing_history_source_detected');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_HISTORY_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_HISTORY_VISUAL_DB_FREE_PASS=PASS\n";
