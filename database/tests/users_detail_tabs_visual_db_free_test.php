<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');
$js = file_get_contents($root . '/public/js/modules/admin-users.js');

if ($view === false || $css === false || $js === false) {
    fwrite(STDERR, "USERS_DETAIL_TABS_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$expect(strpos($view, 'class="users-detail-tabs users-detail-tabs--reference"') !== false, 'tabs_container_class');
$expect(strpos($css, '.users-detail-tabs--reference {') !== false, 'tabs_container_rule');
$expect(strpos($css, 'width: 100%') !== false, 'tabs_width_full');
$expect(strpos($css, 'border: 1px solid var(--color-line)') !== false, 'tabs_container_border');
$expect(strpos($css, 'border-radius: var(--radius-md)') !== false, 'tabs_container_radius');
$expect(strpos($css, 'background: var(--color-surface)') !== false, 'tabs_container_theme_background');
$expect(strpos($css, 'flex-wrap: nowrap') !== false, 'tabs_single_row_desktop');
$expect(strpos($css, 'overflow-x: auto') !== false, 'tabs_responsive_overflow');
$expect(strpos($css, 'a[aria-selected="true"]') !== false, 'active_tab_selector');
$expect(strpos($css, 'border-bottom-color: var(--color-primary)') !== false, 'active_tab_indicator');
$expect(strpos($css, 'font-weight: 700') !== false, 'active_tab_emphasis');
$expect(strpos($css, 'a:focus-visible') !== false, 'tab_focus_visible');
$expect(strpos($css, 'var(--color-') !== false, 'theme_tokens');
$expect(substr_count($view, 'role="tab"') === 6, 'six_tabs_preserved');
$expect(substr_count($view, 'role="tabpanel"') === 6, 'six_panels_preserved');
$expect(strpos($js, 'aria-selected') !== false && strpos($js, 'panel.hidden =') !== false, 'tab_behavior_preserved');
$expect(strpos($view, 'users-detail-identity-card') !== false, 'header_preserved');
$expect(strpos($view, 'users-detail-metrics') !== false, 'metrics_preserved');
$expect(!preg_match('/(?:Tailwind|Bootstrap CDN|googleapis\.com|fontawesome\.com)/i', $view . $css . $js), 'no_external_dependencies');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_TABS_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_TABS_VISUAL_DB_FREE_PASS=PASS\n";
