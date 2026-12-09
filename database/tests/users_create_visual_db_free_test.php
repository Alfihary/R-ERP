<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$view = $read('app/Views/admin/users/form.php');
$style = $read('public/css/modules/admin-users.css');
$script = $read('public/js/modules/admin-users.js');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($view, 'admin-users-form-page--create'), 'Create form must have an isolated visual scope.');
$assert(str_contains($view, '← Volver a Usuarios') && str_contains($view, 'Nuevo usuario'), 'Create header and back link are missing.');
$assert(str_contains($view, 'users-form-page-header') && str_contains($view, 'users-form-page-header__content') && str_contains($view, 'users-form-page-header__actions'), 'Create header must expose separate content and action siblings.');
$assert(str_contains($style, '.users-form-page-header { display: grid;') && str_contains($style, 'grid-template-columns: minmax(0, 1fr) auto;'), 'Create header must use a two-column layout.');
$assert(str_contains($style, '.admin-users-form-page--create { width: 100%;') && str_contains($style, '.admin-users-form-page--create .admin-users-form-page__header { display: block; width: 100%;') && str_contains($style, '.users-form-page-header { display: grid; width: 100%;'), 'Create header wrapper must use the full form width.');
$assert(str_contains($style, '.admin-users-form-page--create .admin-user-form { width: 100%;'), 'Create form and header must share the same useful width.');
$assert((bool) preg_match('/<div class="users-form-page-header">\s*<div class="users-form-page-header__content">.*?<\/div>\s*<div class="users-form-page-header__actions">.*?<a class="admin-users-back-link"/s', $view), 'Back link must be a sibling of the header content block.');
$assert(!preg_match('/position:\s*absolute|margin-left:\s*[^0]/i', $style), 'Create header must not use positional or fixed-offset alignment.');
$assert(str_contains($view, 'users-form-page-header__content') && str_contains($view, '<h1>Nuevo usuario</h1>'), 'Title must remain in the left content block.');
$assert(str_contains($style, '@media (max-width: 48rem)') && str_contains($style, '.users-form-page-header { grid-template-columns: minmax(0, 1fr);'), 'Create header must remain responsive.');
$assert(str_contains($style, '.admin-users-back-link') && str_contains($style, 'padding: .34rem .58rem') && str_contains($style, 'border: 1px solid var(--color-line)'), 'Back link must be a compact, theme-compatible secondary action.');
$assert(str_contains($style, '.admin-users-back-link:focus-visible') && str_contains($view, '<a class="admin-users-back-link"'), 'Back link must remain a real accessible link with visible focus.');
$assert(str_contains($view, 'Cada persona posee una única cuenta en R-ERP'), 'Create description is missing.');
$assert(str_contains($view, 'Datos generales') && str_contains($view, 'Acceso') && str_contains($view, 'Roles') && str_contains($view, 'Empresas y almacenes'), 'Create cards are incomplete.');
$assert(str_contains($view, 'admin-user-card__description'), 'Create cards must expose compact descriptions.');
$assert(str_contains($view, 'name="username"') && str_contains($view, 'name="email"') && str_contains($view, 'name="password"') && str_contains($view, 'name="password_confirmation"'), 'Existing create field names must be preserved.');
$assert(str_contains($view, 'admin-user-access-grid'), 'Password fields must have a compact two-column layout hook.');
$assert(str_contains($view, 'admin-users-role-grid') && str_contains($view, 'admin-users-role-option'), 'Roles must render as compact options.');
$assert(str_contains($view, 'admin-user-info-notice') && str_contains($view, 'Los permisos no se asignan directamente'), 'Role permissions notice is missing.');
$assert(str_contains($view, 'data-scope-company') && str_contains($view, 'data-scope-warehouse') && str_contains($view, 'data-company-id'), 'Company/warehouse hierarchy must remain data-driven.');
$assert(str_contains($view, 'data-scope-company-count') && str_contains($script, 'data-scope-company-count'), 'Company warehouse counters must use existing frontend assignments.');
$assert(str_contains($view, 'users-scope-company__header') && str_contains($view, 'users-scope-warehouses'), 'Company and warehouse hierarchy is missing.');
$assert(str_contains($view, 'name="activo"') && str_contains($view, 'Crear usuario activo'), 'Active user control must remain present.');
$assert(str_contains($view, 'admin-user-form__actions') && str_contains($view, 'Cancelar') && str_contains($view, 'Crear usuario'), 'Create action footer is missing.');
$assert(str_contains($style, '.admin-users-form-page--create') && str_contains($style, '.admin-user-access-grid') && str_contains($style, '.admin-users-role-grid'), 'Create visual styles are scoped and complete.');
$assert(str_contains($style, 'width: 1rem; height: 1rem;') && str_contains($style, 'accent-color: var(--color-primary)'), 'Create checkboxes must remain compact and theme-compatible.');
$assert(str_contains($style, ':focus-within') && !str_contains($style, 'border-left:'), 'Create notices and options must use accessible, theme-compatible focus styling.');
$assert(str_contains($style, '.field > small:not(.field-error)') && str_contains($style, '.field-error'), 'Normal help and real errors must have distinct visual treatments.');
$assert(str_contains($style, 'grid-template-columns: repeat(2, minmax(0, 1fr));') && str_contains($style, '@media (max-width: 48rem)'), 'Create responsive grids are present.');
$assert(!preg_match('/Carlos Mendoza|Sofía Ramírez|Sofia Ramirez|ADMIN\s+Control total/i', $view . $style), 'Demo users or invented role descriptions must not be hardcoded.');
$assert(!preg_match('/fonts\.googleapis|fontawesome|cdn\.|tailwindcss\.com/i', $view . $style . $script), 'External visual dependencies are forbidden.');
$assert(!preg_match('/\b(PDO|AuthMiddleware|PermissionMiddleware|UserScopeService)\b/i', $view . $style . $script), 'Create visual files must not contain backend, security, or database logic.');

echo "USERS_CREATE_VISUAL_DB_FREE_PASS\n";
