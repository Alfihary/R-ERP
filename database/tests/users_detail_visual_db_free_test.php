<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$view = $read('app/Views/admin/users/detail.php');
$style = $read('public/css/modules/admin-users.css');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($view, 'users-detail-page--reference'), 'Detail reference scope is missing.');
$assert(str_contains($view, '← Volver a Usuarios') && str_contains($view, 'href="/admin/usuarios"'), 'Detail back link is missing.');
$assert(str_contains($view, 'users-detail-avatar') && str_contains($view, 'users-detail-identity-card'), 'Detail identity card is missing.');
$assert(str_contains($view, 'displayName') && str_contains($view, '$username !== \'\' ? $username'), 'Visible name must fall back to username before the final placeholder.');
$assert(str_contains($view, 'users-detail-metrics') && str_contains($view, 'Roles') && str_contains($view, 'Empresas asignadas') && str_contains($view, 'Almacenes asignados') && str_contains($view, 'Último acceso'), 'Summary metrics are incomplete.');
foreach (['Resumen', 'Roles', 'Permisos efectivos', 'Empresas y almacenes', 'Seguridad', 'Historial'] as $tab) {
    $assert(str_contains($view, $tab), 'Missing detail tab: ' . $tab);
}
$assert(str_contains($view, 'Información general') && str_contains($view, 'Actividad reciente'), 'Summary content is incomplete.');
$assert(str_contains($view, 'effective_permissions') && str_contains($view, 'Concedido por:'), 'Effective permissions grouping contract is missing.');
$assert(str_contains($view, 'users-detail-company-card') && str_contains($view, 'almacenes'), 'Company scope cards are missing.');
$assert(str_contains($view, 'Estado y acceso de la cuenta') && str_contains($view, 'Acciones administrativas') && str_contains($view, 'Zona de riesgo'), 'Security blocks are incomplete.');
$assert(str_contains($view, 'Restablecer contraseña') && str_contains($view, 'Eliminar usuario') && str_contains($view, 'csrf_field'), 'Existing sensitive actions and CSRF must remain.');
$assert(str_contains($style, '.users-detail-page--reference') && str_contains($style, '.users-detail-identity-card') && str_contains($style, '.users-detail-metrics'), 'Detail reference styles are missing.');
$assert(str_contains($style, '.users-detail-role-grid') && str_contains($style, '.users-detail-company-grid') && str_contains($style, '.users-security-main-card') && str_contains($style, '.users-security-danger-card'), 'Detail structured sections are missing.');
$assert(str_contains($style, '@media (max-width: 48rem)') && str_contains($style, 'users-detail-grid--reference'), 'Detail responsive styles are missing.');
$assert(!preg_match('/fonts\.googleapis|fontawesome|cdn\.|tailwindcss\.com/i', $view . $style), 'External visual dependencies are forbidden.');
$assert(!preg_match('/\b(PDO|AuthMiddleware|PermissionMiddleware|UserScopeService)\b/i', $view . $style), 'Detail visual files must not contain backend or security implementation logic.');

echo "USERS_DETAIL_VISUAL_DB_FREE_PASS\n";
