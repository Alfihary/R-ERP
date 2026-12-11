<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');

if ($view === false || $css === false) {
    fwrite(STDERR, "USERS_DETAIL_COMPANIES_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$start = strpos($view, 'id="detail-panel-scope"');
$end = strpos($view, 'id="detail-panel-security"');
$panel = ($start !== false && $end !== false) ? substr($view, $start, $end - $start) : '';

$expect($panel !== '', 'companies_panel_extractable');
$expect(strpos($panel, '<p class="eyebrow">Alcance operativo</p>') === false, 'companies_eyebrow_removed');
$expect(strpos($panel, 'Cada almacén pertenece estrictamente a una empresa específica.') !== false, 'companies_header_description');
$expect(strpos($panel, 'Editar asignaciones') !== false, 'edit_assignments_action');
$expect(strpos($panel, 'href="<?= e($tabBase) ?>/editar"') !== false, 'edit_assignments_real_route');
$expect(strpos($panel, 'users-detail-company-grid') !== false, 'company_grid');
$expect(strpos($panel, 'foreach ($companies as $company)') !== false, 'companies_real_data');
$expect(strpos($panel, 'users-detail-company-card') !== false, 'company_cards');
$expect(strpos($panel, 'users-detail-company-card__indicator') !== false, 'company_indicator');
$expect(strpos($panel, 'count($companyWarehouses) === 1 ? \'almacén\' : \'almacenes\'') !== false, 'warehouse_count_grammar');
$expect(strpos($panel, 'type="checkbox"') === false, 'no_scope_checkboxes');
$expect(strpos($css, '.users-detail-company-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr));') !== false, 'desktop_three_columns');
$expect(strpos($css, '.users-detail-company-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }') !== false, 'tablet_two_columns');
$expect(strpos($css, '.users-detail-company-grid { grid-template-columns: 1fr; }') !== false, 'mobile_one_column');
$expect(strpos($css, '.users-detail-company-card { display: grid; align-self: start;') !== false, 'company_natural_height');
$expect(strpos($css, 'background: var(--color-bg);') !== false, 'company_white_theme_surface');
$expect(strpos($css, '.users-detail-company-card__heading {') !== false && strpos($css, 'border-bottom: 1px solid var(--color-line)') !== false, 'company_header_divider');
$expect(strpos($css, '.users-detail-company-card li::before { content: \'↳\';') !== false, 'compact_warehouse_rows');
$expect(!preg_match('/Empresa Tlalnepantla|Empresa Cuautitlán|Empresa Guadalajara/i', $panel), 'no_hardcoded_companies');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_COMPANIES_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_COMPANIES_VISUAL_DB_FREE_PASS=PASS\n";
