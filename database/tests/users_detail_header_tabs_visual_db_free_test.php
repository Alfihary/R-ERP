<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');
$js = file_get_contents($root . '/public/js/modules/admin-users.js');

if ($view === false || $css === false || $js === false) {
    fwrite(STDERR, "USERS_DETAIL_HEADER_TABS_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$expect(strpos($view, 'users-detail-identity-summary') !== false, 'identity_metrics_wrapper');
$expect(strpos($view, 'users-detail-identity-card') !== false, 'identity_card_present');
$expect(strpos($view, 'users-detail-identity-card__actions') !== false, 'header_actions_group');
$expect(strpos($view, 'users-detail-identity-card__actions') < strpos($view, 'users-detail-identity-card__action"'), 'back_and_edit_actions_grouped');
$expect(strpos($view, 'users-detail-identity-card__action"') < strpos($view, 'admin-users-back-link'), 'edit_before_back_order');
$expect(strpos($css, '.users-detail-identity-summary {') !== false, 'identity_summary_surface');
$expect(strpos($css, 'background: var(--color-bg);') !== false, 'identity_white_theme_surface');
$expect(strpos($css, '.users-detail-metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); width: 100%; border-top: 1px solid var(--color-line); }') !== false, 'metrics_integrated');
$expect(strpos($css, '.users-detail-metric:not(:last-child) { border-right: 1px solid var(--color-line); }') !== false, 'metrics_internal_dividers');
$expect(strpos($css, '.users-detail-tabs--reference {') !== false, 'tabs_card_present');
$expect(strpos($css, '.users-detail-tabs--reference {') !== false && strpos($css, 'background: var(--color-bg);') !== false, 'tabs_white_theme_surface');
$expect(strpos($css, 'width: auto; min-width: 0; min-height: 2.5rem;') !== false, 'header_actions_content_width_same_height');
$expect(strpos($css, 'width: 9.5rem; min-width: 9.5rem;') === false, 'header_actions_no_fixed_shared_width');
$expect(strpos($css, 'align-items: center; justify-content: center;') !== false, 'header_actions_aligned');
$expect(strpos($css, 'border-bottom-color: var(--color-primary)') !== false, 'active_tab_indicator');
$expect(strpos($view, 'users-detail-identity-summary') < strpos($view, 'users-detail-tabs--reference'), 'header_before_tabs');
$expect(substr_count($view, 'role="tab"') === 6 && substr_count($view, 'role="tabpanel"') === 6, 'tab_markup_preserved');
$expect(strpos($js, 'panel.hidden =') !== false && strpos($js, 'hashchange') !== false, 'tab_behavior_preserved');
$expect(strpos($view, 'admin-users-back-link') !== false, 'back_link_preserved');
$expect(!preg_match('/(?:Tailwind|Bootstrap CDN|googleapis\.com|fontawesome\.com)/i', $view . $css . $js), 'no_external_dependencies');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_HEADER_TABS_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_HEADER_TABS_VISUAL_DB_FREE_PASS=PASS\n";
