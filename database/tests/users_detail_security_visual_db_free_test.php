<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');
$css = file_get_contents($root . '/public/css/modules/admin-users.css');
$js = file_get_contents($root . '/public/js/modules/admin-users.js');

if ($view === false || $css === false || $js === false) {
    fwrite(STDERR, "USERS_DETAIL_SECURITY_VISUAL_DB_FREE_PASS=FAIL files_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$start = strpos($view, 'id="detail-panel-security"');
$end = strpos($view, 'id="detail-panel-history"');
$panel = ($start !== false && $end !== false) ? substr($view, $start, $end - $start) : '';

$expect($panel !== '', 'security_panel_extractable');
$expect(strpos($panel, '<p class="eyebrow">Controles protegidos</p>') === false, 'security_kicker_removed');
$expect(strpos($panel, '<h2>Seguridad</h2>') !== false, 'security_title');
$expect(strpos($panel, 'users-security-main-card') !== false, 'security_main_card');
$expect(strpos($panel, 'users-security-danger-card') !== false, 'danger_separate_card');
$expect(strpos($panel, 'users-security-blocks') === false, 'security_three_card_grid_removed');
$expect(strpos($panel, 'Estado y acceso de la cuenta') !== false, 'security_state_card');
$expect(strpos($panel, 'Acciones administrativas') !== false, 'security_admin_actions_card');
$expect(strpos($panel, 'Zona de riesgo') !== false, 'security_danger_card');
$expect(strpos($panel, 'name="password"') !== false && strpos($panel, 'name="password_confirmation"') !== false, 'password_fields_present');
$expect(strpos($panel, 'Al restablecer la contraseña se invalidarán las sesiones activas del usuario.') !== false, 'password_help_preserved');
$expect(strpos($panel, 'Restablecer contraseña') !== false, 'reset_password_action');
$expect(strpos($panel, 'Desactivar cuenta') !== false, 'deactivate_action');
$expect(strpos($panel, 'Eliminar usuario') !== false, 'delete_action');
$expect(strpos($panel, 'csrf_field($csrf)') !== false, 'csrf_preserved');
$expect(strpos($panel, 'users-security-state-grid') !== false, 'security_state_three_columns');
$expect(strpos($css, '.users-security-main-card {') !== false && strpos($css, '.users-security-actions {') !== false, 'main_card_single_surface');
$expect(strpos($css, 'border-top: 1px solid var(--color-line)') !== false, 'state_actions_divider');
$expect(strpos($panel, 'dialog class="users-password-modal"') !== false, 'password_reset_modal');
$expect(strpos($panel, 'data-password-modal-open') !== false && strpos($panel, 'data-password-modal-close') !== false, 'password_modal_controls');
$expect(strpos($js, 'passwordModal.showModal') !== false && strpos($js, 'passwordModal.close') !== false, 'password_modal_behavior');
$expect(strpos($css, '.users-security-state-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr));') !== false, 'desktop_state_three_columns');
$expect(strpos($css, '.users-security-state-grid, .users-security-form') !== false && strpos($css, 'grid-template-columns: 1fr;') !== false, 'mobile_state_and_password_one_column');
$expect(strpos($css, '.users-security-danger-card {') !== false, 'danger_full_width_card');
$expect(strpos($css, '.users-security-state-grid .badge { display: inline-flex; width: fit-content;') !== false, 'status_badge_compact');
$expect(strpos($css, '.users-security-state > h3 { padding-bottom: .65rem; border-bottom: 1px solid var(--color-line); }') !== false, 'security_header_divider');
$expect(strpos($css, 'data-password-modal-open') !== false || strpos($css, '.users-security-action-row > button[data-password-modal-open]::before') !== false, 'security_action_icons');
$expect(strpos($css, '.users-security-danger-card form[action$="/eliminar"] button::before') !== false, 'danger_icon');
$expect(strpos($css, '.users-security-danger-card .button--danger { border-color: var(--color-danger);') !== false, 'delete_danger_red');
$expect(strpos($css, 'background: var(--color-bg);') !== false, 'security_surface_theme');
$expect(strpos($css, 'border: 1px solid var(--color-danger)') !== false, 'danger_theme_style');
$expect(strpos($panel, 'security rules') === false, 'no_security_logic_copy_change');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_SECURITY_VISUAL_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_SECURITY_VISUAL_DB_FREE_PASS=PASS\n";
