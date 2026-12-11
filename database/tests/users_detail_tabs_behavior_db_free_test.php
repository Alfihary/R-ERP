<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$js = file_get_contents($root . '/public/js/modules/admin-users.js');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');

if ($view === false || $js === false || $css === false) {
    fwrite(STDERR, "DETAIL_TABS_FIX_TEST=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$tabIds = ['summary', 'roles', 'permissions', 'scope', 'security', 'history'];
$expect(substr_count($view, 'role="tab"') === 6, 'six_tabs_present');
$expect(substr_count($view, 'data-detail-tab="') === 6, 'six_tab_bindings');
$expect(substr_count($view, 'role="tabpanel"') === 6, 'six_panels_present');
$expect(substr_count($view, 'data-detail-tab-panel="') === 6, 'six_panel_bindings');
$expect(substr_count($view, 'aria-controls="detail-panel-') === 6, 'tab_controls_present');
$expect(substr_count($view, 'aria-labelledby="detail-tab-') === 6, 'panel_labels_present');
$expect(substr_count($view, 'hidden>') === 5, 'five_panels_hidden_by_default');
$expect(substr_count($view, 'aria-selected="true"') === 1, 'one_tab_selected_by_default');
$expect(strpos($view, 'data-detail-tabs') !== false, 'tab_root_present');
$expect(strpos($view, 'users-detail-identity-card') < strpos($view, 'role="tablist"'), 'common_identity_before_tabs');
$expect(strpos($view, 'users-detail-metrics') < strpos($view, 'role="tablist"'), 'common_metrics_before_tabs');
$expect(strpos($view, 'users-detail-role-card') !== false, 'roles_panel_content');
$expect(strpos($view, 'users-permission-groups') !== false, 'permissions_panel_content');
$expect(strpos($view, 'users-detail-company-card') !== false, 'scope_panel_content');
$expect(strpos($view, 'users-security-main-card') !== false && strpos($view, 'users-security-danger-card') !== false, 'security_panel_content');
$expect(strpos($view, 'users-detail-history') !== false || strpos($view, 'Historial') !== false, 'history_panel_content');
$summaryStart = strpos($view, 'id="detail-panel-summary"');
$rolesStart = strpos($view, 'id="detail-panel-roles"');
$summaryMarkup = ($summaryStart !== false && $rolesStart !== false) ? substr($view, $summaryStart, $rolesStart - $summaryStart) : '';
$expect($summaryMarkup !== '', 'summary_panel_extractable');
$expect(strpos($summaryMarkup, 'users-detail-role-card') === false, 'summary_excludes_full_roles');
$expect(strpos($summaryMarkup, 'users-permission-groups') === false, 'summary_excludes_full_permissions');
$expect(strpos($summaryMarkup, 'users-detail-company-card') === false, 'summary_excludes_full_companies');
$expect(strpos($summaryMarkup, 'Restablecer contraseña') === false, 'summary_excludes_security_controls');
$expect(strpos($js, '[data-detail-tabs]') !== false, 'js_tab_root');
$expect(strpos($js, 'panel.hidden =') !== false, 'js_hidden_toggle');
$expect(strpos($js, 'hashchange') !== false, 'hash_deep_link');
$expect(strpos($js, 'aria-selected') !== false, 'js_aria_selected');
$expect(strpos($css, '.users-detail-tab-panel[hidden]') !== false, 'hidden_panel_css');
$expect(strpos($view, 'position:absolute') === false && strpos($view, 'position: absolute') === false, 'no_absolute_positioning');
$expect(!preg_match('/(?:Tailwind|Bootstrap CDN|googleapis\.com|fontawesome\.com)/i', $view . $js . $css), 'no_external_dependencies');

foreach ($tabIds as $tabId) {
    $expect(strpos($view, 'id="detail-tab-' . $tabId . '"') !== false, 'tab_id_' . $tabId);
    $expect(strpos($view, 'id="detail-panel-' . $tabId . '"') !== false, 'panel_id_' . $tabId);
}

if ($failures !== []) {
    fwrite(STDERR, "DETAIL_TABS_FIX_TEST=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "DETAIL_TABS_FIX_TEST=PASS\n";
