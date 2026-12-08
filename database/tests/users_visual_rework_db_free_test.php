<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$view = $read('app/Views/admin/users/index.php');
$style = $read('public/css/modules/admin-users.css');
$script = $read('public/js/modules/admin-users.js');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

foreach (['Usuarios', 'Administración centralizada de cuentas', 'Nuevo usuario', 'Nombre, usuario o correo', 'name="status"', 'name="role_id"', 'name="company_id"', 'name="warehouse_id"'] as $text) {
    $assert(str_contains($view, $text), 'Missing users visual contract: ' . $text);
}
$assert(str_contains($view, 'admin-users-filters') && str_contains($view, 'Aplicar filtros'), 'Compact filter toolbar is missing.');
$assert(str_contains($view, 'admin-users-page-size'), 'Page size must live in the table footer.');
$assert(str_contains($view, 'admin-users-avatar'), 'User identity cell is missing.');
$assert(str_contains($view, 'badge badge--neutral'), 'Role badges are missing.');
$assert(str_contains($view, 'admin-users-badge--deleted'), 'Status badge contract is missing.');
$assert(str_contains($view, 'data-user-actions-trigger') && str_contains($view, 'data-user-actions-panel'), 'Contextual actions menu is missing.');
$assert(str_contains($view, 'Historial') && str_contains($view, 'Restablecer contraseña') && str_contains($view, 'Eliminar'), 'Secondary actions are not in the menu.');
$assert(str_contains($view, 'Mostrando') && str_contains($view, 'admin-users-pagination'), 'Compact pagination footer is missing.');
$assert(str_contains($view, 'No se encontraron usuarios con los filtros actuales.'), 'Empty state is missing.');
$assert(str_contains($script, 'aria-expanded') && str_contains($script, 'Escape') && str_contains($script, 'click'), 'Accessible menu behavior is missing.');
$assert(str_contains($style, 'var(--color-') && !preg_match('/https?:\/\//i', $view . $style . $script), 'Theme tokens or external-resource safety failed.');
$assert(!preg_match('/tailwindcss\.com|fonts\.googleapis\.com|fontawesome|cdn\./i', $view . $style . $script), 'External visual dependencies are forbidden.');
$assert(!preg_match('/Carlos Mendoza|Sofía Ramírez|Sofia Ramirez/i', $view . $style . $script), 'Demo users must not be hardcoded.');
$assert(!preg_match('/\bon(click|change|submit)\s*=/i', $view), 'Inline handlers are forbidden.');
$assert(str_contains($view, 'csrf_field'), 'Destructive actions must preserve CSRF.');

echo "USERS_VISUAL_REWORK_DB_FREE_PASS\n";
