<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$view = $read('app/Views/admin/users/index.php');
$layout = $read('app/Views/layouts/app.php');
$style = $read('public/css/modules/admin-users.css');
$usersUiStyle = $read('public/css/modules/users-ui.css');
$script = $read('public/js/modules/admin-users.js');
$repository = $read('app/Infrastructure/Repositories/UserRepository.php');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

foreach (['Usuarios', 'Administración centralizada de cuentas', 'Nuevo usuario', 'Nombre, usuario o correo', 'name="status"', 'name="role_id"', 'name="company_id"', 'name="warehouse_id"'] as $text) {
    $assert(str_contains($view, $text), 'Missing users visual contract: ' . $text);
}
$assert(str_contains($style, '.admin-users-page__title { min-width: 0; padding-top: .25rem; overflow: visible; }'), 'Users page title needs explicit top spacing and visible overflow.');
$assert(str_contains($style, '.admin-users-page__title h1 { display: block; min-height: 2.1875rem;') && str_contains($style, 'overflow: visible;') && str_contains($style, 'line-height: 1.25;'), 'Users page title needs a non-clipping line box.');
$assert(!preg_match('/\.admin-users-page__title(?: h1)?\s*\{[^}]*max-height\s*:/i', $style), 'Users page title must not have a restrictive max-height.');
$assert(!preg_match('/\.admin-users-page__title(?: h1)?\s*\{[^}]*transform\s*:/i', $style), 'Users page title must not use a transform offset.');
$assert(!preg_match('/\.admin-users-page__title(?: h1)?\s*\{[^}]*margin-top\s*:\s*-/i', $style), 'Users page title must not use a negative top margin.');
$assert(str_contains($style, '.admin-users-table { display: table; width: 100%;'), 'The title test must preserve the existing table contract.');
$assert(str_contains($usersUiStyle, '.app-topbar:has(> .app-context-switcher) { grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); height: auto; min-height: var(--topbar-height); overflow: visible; }'), 'Context header must use three structural zones without clipping its contents.');
$assert(str_contains($usersUiStyle, '> .app-topbar__lead { grid-column: 1; grid-row: 1; justify-self: start; }') && str_contains($usersUiStyle, '> .app-context-switcher { grid-column: 2; grid-row: 1; justify-self: center; }') && str_contains($usersUiStyle, '> .app-topbar__account { grid-column: 3; grid-row: 1; justify-self: end; }'), 'Desktop header zones must be start, center and end aligned.');
$assert(!str_contains($usersUiStyle, 'margin-left: 40%') && !str_contains($usersUiStyle, 'left: 40%') && !str_contains($usersUiStyle, 'transform: translateX'), 'Context centering must not use viewport-specific magic offsets.');
$assert(str_contains($usersUiStyle, '--topbar-offset: calc(var(--topbar-height) + var(--space-4));'), 'Main content needs deliberate spacing below the global header.');
$assert(!preg_match('/\.app-topbar:has\([^}]+\)\s*\{[^}]*height\s*:\s*(?:[0-9.]+(?:px|rem)|0)/i', $usersUiStyle), 'Context header must not use a restrictive fixed height.');
$assert(str_contains($layout, 'class="app-context-switcher"') && str_contains($layout, 'action="/app/contexto"'), 'Context switcher form contract is missing.');
$assert(str_contains($layout, 'class="app-context-switcher__icon"') && str_contains($layout, 'class="app-context-switcher__label"'), 'Context controls must expose integrated icon and label elements.');
$assert(substr_count($layout, 'data-context-company') === 1 && substr_count($layout, 'data-context-warehouse') === 1, 'Context switcher must preserve its two native selects.');
$assert(str_contains($usersUiStyle, '.app-context-switcher__control { display: inline-flex;') && str_contains($usersUiStyle, '.app-context-switcher__control select {'), 'Context controls must use a compact horizontal composition.');
$assert(!str_contains($usersUiStyle, '.app-context-switcher label { display: grid;'), 'A generic label grid rule must not re-stack the inline context controls.');
$assert(str_contains($usersUiStyle, '.app-context-switcher > .button { min-height: 2.25rem; white-space: nowrap; }'), 'Context submit button must remain aligned with the compact controls.');
$assert(str_contains($usersUiStyle, 'var(--color-line)') && str_contains($usersUiStyle, 'var(--color-surface)'), 'Context switcher must preserve theme tokens.');
$assert(!preg_match('/fonts\.googleapis|fontawesome|cdn\./i', $layout . $usersUiStyle), 'Context switcher must not add external visual dependencies.');
$assert(str_contains($layout, '<button class="button button--sm button--secondary" type="submit">Cambiar</button>'), 'Explicit context submission button must remain available.');
$assert(str_contains($view, 'admin-users-filters') && str_contains($view, 'Aplicar filtros'), 'Compact filter toolbar is missing.');
$assert(str_contains($view, 'admin-users-page-size'), 'Page size must live in the table footer.');
$assert(str_contains($view, 'admin-users-avatar'), 'User identity cell is missing.');
$assert(str_contains($view, 'admin-users-identity__text') && str_contains($view, 'admin-users-identity__name') && str_contains($view, 'admin-users-identity__username'), 'Identity text wrapper is missing.');
$assert(str_contains($style, '.admin-users-table td.admin-users-identity { display: flex; flex-direction: row; flex-wrap: nowrap;'), 'Identity must override the table-cell display rule.');
$assert(str_contains($view, 'class="admin-users-identity"') && str_contains($style, '.admin-users-table td.admin-users-identity'), 'Identity selector must match the rendered markup.');
$assert(str_contains($style, '.admin-users-identity__text { display: flex;') && str_contains($style, 'flex-direction: column;'), 'Identity text must stack name above username beside avatar.');
$assert(!str_contains($style, '.admin-users-table td.admin-users-identity { display: grid') && !str_contains($style, '.admin-users-table td.admin-users-identity { flex-direction: column'), 'Identity must not stack avatar above text.');
$assert(!preg_match('/@media[^}]*admin-users-identity[^}]*flex-direction:\s*column/i', $style), 'Desktop identity layout must not be overridden by a column media rule.');
$assert(str_contains($style, 'border-radius: .5rem') && !str_contains($style, '.admin-users-avatar { display: inline-flex; flex: 0 0 2.25rem'), 'Avatar must be a compact rounded square.');
$assert(str_contains($style, '.admin-users-page { display: grid; width: 100%;') && str_contains($style, '.admin-users-table-scroll { width: 100%; max-width: none;'), 'Users table wrapper must use the full available width.');
$assert(str_contains($style, '.admin-users-table { display: table; width: 100%;'), 'Users table must fill its wrapper.');
$assert(str_contains($view, '<colgroup>') && substr_count($view, '<col ') === 7, 'Users table must define one shared seven-column layout.');
$assert(str_contains($style, 'table-layout: fixed'), 'Users table must keep one deterministic desktop column layout.');
$assert(str_contains($style, '.admin-users-col-user') && str_contains($style, '.admin-users-col-last-login'), 'Users table column distribution is incomplete.');
$assert(str_contains($style, '.admin-users-table th, .admin-users-table td { display: table-cell; box-sizing: border-box; padding-left: .75rem; padding-right: .75rem; }'), 'Header and body cells must share display, box sizing and horizontal padding.');
$assert(str_contains($style, 'tbody tr { border-bottom: 1px solid var(--color-line); }') && str_contains($style, 'tbody td { border-bottom: 0; }'), 'Row separator must be one coherent line.');
$assert(str_contains($style, 'min-width: 7rem') && str_contains($style, 'white-space: nowrap'), 'Last access must retain enough width for Nunca.');
$assert(str_contains($style, '.admin-users-table thead { display: table-header-group; }') && str_contains($style, '.admin-users-table tbody { display: table-row-group; }') && str_contains($style, '.admin-users-table tr { display: table-row; }'), 'Table rows and groups must keep native table semantics.');
$assert(!str_contains($style, '.admin-users-table { max-width:') && !str_contains($style, '.admin-users-table-scroll { max-width: 72rem'), 'Users table must not have a restrictive module max-width.');
$assert(str_contains($view, 'badge badge--neutral'), 'Role badges are missing.');
$assert(str_contains($view, 'admin-users-badge--deleted'), 'Status badge contract is missing.');
$assert(str_contains($view, 'data-user-actions-trigger') && str_contains($view, 'data-user-actions-panel'), 'Contextual actions menu is missing.');
$assert(str_contains($view, 'Ver detalle') && str_contains($view, 'Editar') && str_contains($view, 'Historial') && str_contains($view, 'Cambiar contraseña') && str_contains($view, 'Eliminar'), 'Context menu actions are incomplete.');
$assert(str_contains($view, 'aria-label="Más acciones para') && !str_contains($view, 'class="sr-only"'), 'Actions trigger must be icon-only with an accessible label.');
$assert(str_contains($view, 'Mostrando') && str_contains($view, 'admin-users-pagination'), 'Compact pagination footer is missing.');
$assert(str_contains($view, 'No se encontraron usuarios con los filtros actuales.'), 'Empty state is missing.');
$assert(str_contains($script, 'aria-expanded') && str_contains($script, 'Escape') && str_contains($script, 'click'), 'Accessible menu behavior is missing.');
$assert(str_contains($style, 'var(--color-') && !preg_match('/https?:\/\//i', $view . $style . $script), 'Theme tokens or external-resource safety failed.');
$assert(!preg_match('/tailwindcss\.com|fonts\.googleapis\.com|fontawesome|cdn\./i', $view . $style . $script), 'External visual dependencies are forbidden.');
$assert(!preg_match('/Carlos Mendoza|Sofía Ramírez|Sofia Ramirez/i', $view . $style . $script), 'Demo users must not be hardcoded.');
$assert(!preg_match('/\bon(click|change|submit)\s*=/i', $view), 'Inline handlers are forbidden.');
$assert(str_contains($view, 'csrf_field'), 'Destructive actions must preserve CSRF.');

$tableStart = strpos($view, '<table class="data-table admin-users-table">');
$bodyStart = strpos($view, '<tbody>', $tableStart === false ? 0 : $tableStart);
$identityMarker = strpos($view, '<td class="admin-users-identity"', $bodyStart === false ? 0 : $bodyStart);
$rowStart = $identityMarker === false ? false : strrpos(substr($view, 0, $identityMarker), '<tr>');
$rowEnd = strpos($view, '</tr>', $rowStart === false ? 0 : $rowStart);
$rowTemplate = $rowStart !== false && $rowEnd !== false ? substr($view, $rowStart, $rowEnd - $rowStart) : '';
$assert($tableStart !== false && $bodyStart !== false && $rowTemplate !== '', 'Users row template is missing.');
$assert(substr_count($rowTemplate, '<td') === 7, 'Users data row must contain exactly seven cells.');
$cellOrder = [
    'admin-users-identity', 'admin-users-email', 'admin-users-role-list',
    'admin-users-company-summary', 'admin-users-badge--deleted',
    'admin-users-last-login', 'admin-users-actions',
];
$previous = -1;
foreach ($cellOrder as $marker) {
    $position = strpos($rowTemplate, $marker);
    $assert($position !== false && $position > $previous, 'Users cell order is invalid: ' . $marker);
    $previous = $position;
}
$identityEnd = strpos($rowTemplate, '</td>', strpos($rowTemplate, 'admin-users-identity'));
$emailPosition = strpos($rowTemplate, 'admin-users-email');
$assert($identityEnd !== false && $emailPosition > $identityEnd, 'Email must remain outside the identity cell.');
$assert(substr_count($view, '<th>') + substr_count($view, '<th ') === 7, 'Users table must contain exactly seven headers.');
$assert(str_contains($repository, 'INNER JOIN (') && str_contains($repository, 'page_users'), 'The repository query must page unique users before aggregating assignments.');
$assert(str_contains($repository, 'COUNT(DISTINCT u.id)'), 'The total counter is user-distinct while the paginated rows are assignment-expanded.');
$assert(substr_count($rowTemplate, '<tr') === 1, 'CSS must not be used to hide or split duplicate rows.');

echo "USERS_VISUAL_REWORK_DB_FREE_PASS\n";
