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

$assert(str_contains($view, 'admin-users-form-page--edit'), 'Edit form must have an isolated visual scope.');
$assert(str_contains($view, 'users-edit-header') && str_contains($view, 'Editar usuario'), 'Edit header is missing.');
$editHeaderStart = strpos($view, '<div class="users-form-page-header users-edit-header">');
$editContentStart = strpos($view, '<div class="users-form-page-header__content users-edit-header__content">', $editHeaderStart === false ? 0 : $editHeaderStart);
$editActionsStart = strpos($view, '<div class="users-form-page-header__actions users-edit-header__actions">', $editContentStart === false ? 0 : $editContentStart);
$editBackLinkStart = strpos($view, '<a class="admin-users-back-link"', $editActionsStart === false ? 0 : $editActionsStart);
$assert($editHeaderStart !== false && $editContentStart > $editHeaderStart && $editActionsStart > $editContentStart && $editBackLinkStart > $editActionsStart, 'Edit back link must be a sibling action using the approved create header pattern.');
$assert(str_contains($style, '.users-form-page-header { display: grid; width: 100%; grid-template-columns: minmax(0, 1fr) auto;'), 'Edit header must reuse the full-width create header pattern.');
$assert(!str_contains($style, '.users-edit-header { display: grid;') && !str_contains($style, '.users-edit-header > .admin-users-back-link'), 'Edit must not duplicate the create header layout solution.');
$assert(str_contains($view, 'statusLabel') && str_contains($view, 'statusClass') && str_contains($view, 'badge <?= e($statusClass) ?>'), 'Edit status badge must derive from existing user state.');
$assert(str_contains($view, 'users-edit-header__identity') && str_contains($view, '@<?= e($value(\'username\')) ?>'), 'Edit identity must show the existing username.');
$assert(str_contains($view, 'admin-users-back-link') && str_contains($view, 'href="/admin/usuarios"'), 'Edit back link must preserve the real users route.');
$assert(str_contains($view, 'Información principal de la cuenta.') && str_contains($view, 'admin-users-edit-general-grid'), 'Edit general card must use compact real fields.');
$assert(str_contains($view, 'Roles actuales asignados. Los permisos provienen exclusivamente de estos roles.') && str_contains($view, 'admin-users-section-count'), 'Edit roles heading and counter are missing.');
$assert(str_contains($view, 'is-selected') && str_contains($view, 'Rol sensible'), 'Edit role options must expose selected state and derive ADMIN sensitivity.');
$assert(str_contains($view, 'Agregue o retire empresas y sus almacenes autorizados.') && str_contains($view, 'empresas ·') && str_contains($view, 'almacenes'), 'Edit scope heading and global counter are missing.');
$assert(str_contains($view, 'Todos los cambios quedan registrados en el historial de auditoría.'), 'Edit audit note is missing.');
$assert(str_contains($view, 'Seguridad y acciones sensibles') && str_contains($view, 'Ir a Seguridad') && str_contains($view, '<?= e($securityHref) ?>'), 'Edit security card must link to the existing detail security anchor.');
$assert(str_contains($view, 'name="roles[]"') && str_contains($view, 'name="scope_assignments['), 'Existing edit contracts must remain present.');
$assert(str_contains($script, 'data-scope-company-count'), 'Existing scope counter behavior must remain available.');
$assert(str_contains($style, '.admin-users-form-page--edit') && str_contains($style, '.users-edit-header__heading') && str_contains($style, '.admin-users-edit-general-grid'), 'Edit styles must be scoped and structured.');
$assert(str_contains($style, 'grid-template-columns: repeat(2, minmax(0, 1fr));') && str_contains($style, 'admin-users-security-card'), 'Edit desktop layout and security card styles are missing.');
$assert(str_contains($style, 'is-selected') && str_contains($style, ':focus-within'), 'Edit selected and keyboard focus states are missing.');
$assert(str_contains($style, '@media (max-width: 48rem)') && str_contains($style, 'users-edit-header__heading, .admin-users-edit-general-grid'), 'Edit responsive layout is missing.');
$assert(!preg_match('/fonts\.googleapis|fontawesome|cdn\.|tailwindcss\.com/i', $view . $style . $script), 'External visual dependencies are forbidden.');
$assert(!preg_match('/\b(PDO|AuthMiddleware|PermissionMiddleware|UserScopeService)\b/i', $view . $style . $script), 'Edit visual files must not contain backend, security, or database logic.');

echo "USERS_EDIT_VISUAL_DB_FREE_PASS\n";
