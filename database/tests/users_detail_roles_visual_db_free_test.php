<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');

if ($view === false || $css === false) {
    fwrite(STDERR, "USERS_DETAIL_ROLES_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$rolesStart = strpos($view, 'id="detail-panel-roles"');
$permissionsStart = strpos($view, 'id="detail-panel-permissions"');
$rolesMarkup = ($rolesStart !== false && $permissionsStart !== false)
    ? substr($view, $rolesStart, $permissionsStart - $rolesStart)
    : '';

$expect($rolesMarkup !== '', 'roles_panel_extractable');
$expect(strpos($rolesMarkup, 'users-detail-section--roles') !== false, 'roles_main_card');
$expect(strpos($rolesMarkup, '<p class="eyebrow">Acceso</p>') === false, 'roles_eyebrow_hidden');
$expect(strpos($rolesMarkup, 'Roles asignados') !== false, 'roles_title');
$expect(strpos($rolesMarkup, 'Los permisos efectivos del usuario se heredan exclusivamente de estos roles.') !== false, 'roles_description');
$expect(strpos($rolesMarkup, 'users-detail-section-count') !== false, 'role_counter');
$expect(strpos($rolesMarkup, 'Modificar roles') !== false, 'modify_roles_action');
$expect(strpos($rolesMarkup, 'href="<?= e($tabBase) ?>/editar"') !== false, 'modify_roles_real_route');
$expect(strpos($rolesMarkup, 'users-detail-role-grid') !== false, 'roles_grid');
$expect(strpos($rolesMarkup, 'users-detail-role-card') !== false, 'role_cards');
$expect(strpos($rolesMarkup, 'foreach ($roles as $role)') !== false, 'roles_from_real_data');
$expect(strpos($rolesMarkup, '$roleDescription') !== false, 'role_description_from_payload');
$expect(strpos($rolesMarkup, 'if ($roleDescription !== \'\')') !== false, 'role_description_conditional');
$expect(strpos($rolesMarkup, 'strtoupper($roleCode) === \'ADMIN\'') !== false, 'sensitive_role_contract');
$expect(strpos($rolesMarkup, '$roleCode !== \'\' ? $roleCode : $roleName') !== false, 'role_code_primary_label');
$expect(strpos($rolesMarkup, 'min-height: 5.1rem') === false, 'no_inline_role_sizing');
$expect(strpos($rolesMarkup, 'Operativo') === false, 'no_unverified_operativo_label');
$expect(strpos($rolesMarkup, 'badge badge--warning">Rol sensible') !== false, 'sensitive_role_badge');
$expect(strpos($rolesMarkup, 'badge badge--neutral">Operativo') === false, 'no_invented_operativo_badge');
$expect(strpos($css, '.users-detail-role-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));') !== false, 'desktop_two_column_grid');
$expect(strpos($css, '.users-detail-role-card {') !== false, 'role_card_styling');
$expect(strpos($css, 'background: var(--color-surface);') !== false, 'neutral_role_card_background');
$expect(strpos($css, 'min-height: 5.1rem') !== false, 'consistent_role_card_height');
$expect(strpos($css, 'background: var(--color-primary)') === false, 'no_selected_role_background');
$expect(strpos($css, '.users-detail-section--roles {') !== false, 'main_card_styling');
$expect(strpos($css, '.users-detail-section--roles > .users-detail-section-heading {') !== false, 'roles_header_divider');
$expect(strpos($css, 'padding-bottom: .8rem; border-bottom: 1px solid var(--color-line);') !== false, 'roles_divider_spacing_and_token');
$expect(strpos($css, 'width: 100%; padding-bottom: .8rem; border-bottom: 1px solid var(--color-line);') !== false, 'roles_divider_full_width');
$expect(strpos($css, '.users-detail-section { display: grid; gap: .8rem;') !== false, 'role_grid_spacing_after_divider');
$expect(strpos($css, 'var(--color-') !== false, 'theme_tokens_used');
$expect(!preg_match('/(?:Tailwind|Bootstrap CDN|googleapis\.com|fontawesome\.com)/i', $view . $css), 'no_external_dependencies');
$expect(strpos($rolesMarkup, 'admin') === false || strpos($rolesMarkup, 'ADMIN') !== false, 'no_demo_role_names');

foreach (['summary', 'permissions', 'scope', 'security', 'history'] as $panel) {
    $expect(strpos($view, 'id="detail-panel-' . $panel . '"') !== false, 'other_tab_' . $panel . '_preserved');
}

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_ROLES_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_ROLES_VISUAL_DB_FREE_PASS=PASS\n";
