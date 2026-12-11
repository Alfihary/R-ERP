<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');

if ($view === false || $css === false) {
    fwrite(STDERR, "USERS_DETAIL_EFFECTIVE_PERMISSIONS_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$start = strpos($view, 'id="detail-panel-permissions"');
$end = strpos($view, 'id="detail-panel-scope"');
$panel = ($start !== false && $end !== false) ? substr($view, $start, $end - $start) : '';

$expect($panel !== '', 'permissions_panel_extractable');
$expect(strpos($panel, '<p class="eyebrow">Solo consulta</p>') !== false, 'permissions_kicker');
$expect(strpos($panel, '<h2>Permisos efectivos</h2>') !== false, 'permissions_title');
$expect(strpos($panel, 'Los permisos no se asignan directamente al usuario.') !== false, 'permissions_subtitle');
$expect(strpos($panel, 'Abrir vista completa') !== false, 'permissions_full_view_action');
$expect(strpos($panel, 'href="<?= e($tabBase) ?>/permisos"') !== false, 'permissions_real_route');
$expect(strpos($panel, 'users-permission-groups') !== false, 'permission_module_grouping');
$expect(strpos($panel, 'users-permission-group') !== false, 'permission_module_cards');
$expect(strpos($panel, '$permissionGroups as $module') !== false, 'grouping_uses_real_data');
$expect(strpos($panel, '<section class="users-permission-group"><div class="users-permission-group__header"><h3><?= e($module) ?>') !== false, 'module_is_direct_card_unit');
$expect(strpos($panel, '<span>Módulo</span>') !== false, 'module_type_label');
$expect(strpos($panel, '<span>Módulo</span>') !== false, 'module_type_label_visible');
$expect(strpos($panel, '$permission[\'code\']') !== false || strpos($panel, '$permission[\'permission_code\']') !== false, 'permission_code_rendered');
$expect(strpos($panel, '$permission[\'name\']') !== false || strpos($panel, '$permission[\'description\']') !== false, 'permission_description_rendered');
$expect(strpos($panel, 'Concedido por:') !== false, 'permission_granted_by_rendered');
$expect(strpos($panel, 'granting_roles') !== false, 'granted_by_real_roles');
$expect(strpos($panel, '✓') === false, 'permission_check_icon_removed');
$expect(strpos($css, '.users-permission-groups { column-count: 2;') !== false, 'desktop_two_column_modules');
$expect(strpos($css, '.users-permission-groups { column-count: 2; column-gap:') !== false, 'module_grid_natural_flow');
$expect(strpos($css, 'break-inside: avoid') !== false, 'module_cards_content_height');
$expect(strpos($css, '.users-permission-group li {') !== false && strpos($css, 'border-top: 1px solid var(--color-line)') !== false, 'permission_row_dividers');
$expect(strpos($css, '.users-permission-groups { column-count: 1; }') !== false, 'mobile_one_column_modules');
$expect(strpos($panel, 'admin-user-info-notice') === false, 'info_banner_removed');
$expect(strpos($panel, 'Vista exclusivamente de consulta') === false, 'old_permissions_info_banner_removed');
$expect(strpos($panel, 'type="checkbox"') === false, 'permission_checklist_removed');
$expect(!preg_match('/Ver productos|Editar productos|Consultar existencias/i', $panel), 'no_demo_permission_copy');
$expect(!preg_match('/(?:Tailwind|Bootstrap CDN|googleapis\.com|fontawesome\.com)/i', $panel . $css), 'no_external_dependencies');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_EFFECTIVE_PERMISSIONS_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_EFFECTIVE_PERMISSIONS_VISUAL_DB_FREE_PASS=PASS\n";
