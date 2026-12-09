<?php
declare(strict_types=1);

$result = is_array($result ?? null) ? $result : [];
$rows = is_array($result['rows'] ?? null) ? $result['rows'] : [];
$filters = is_array($result['filters'] ?? null) ? $result['filters'] : [];
$abilities = is_array($abilities ?? null) ? $abilities : [];
$total = (int) ($result['total'] ?? 0);
$page = max(1, (int) ($result['page'] ?? 1));
$perPage = max(1, (int) ($result['per_page'] ?? 20));
$pages = max(1, (int) ceil($total / $perPage));
$canSeeHistory = ($canSeeHistory ?? false) === true;

$fullName = static function (array $row): string {
    return trim(implode(' ', array_filter([
        $row['primer_nombre'] ?? '', $row['segundo_nombre'] ?? '',
        $row['apellido_paterno'] ?? '', $row['apellido_materno'] ?? '',
    ])));
};
$initials = static function (string $name, string $fallback): string {
    $parts = preg_split('/\s+/', trim($name !== '' ? $name : $fallback)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= function_exists('mb_substr') ? mb_substr($part, 0, 1) : substr($part, 0, 1);
    }
    return function_exists('mb_strtoupper') ? mb_strtoupper($letters, 'UTF-8') : strtoupper($letters);
};
$roleNames = static function (string $value): array {
    $value = trim($value);
    return $value === '' || $value === 'Sin roles' ? [] : array_values(array_filter(array_map('trim', explode('|', $value))));
};
$query = static function (int $targetPage, ?int $targetPerPage = null) use ($filters, $perPage): string {
    return http_build_query([
        'q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? 'all',
        'role_id' => $filters['role_id'] ?? null, 'company_id' => $filters['company_id'] ?? null,
        'warehouse_id' => $filters['warehouse_id'] ?? null, 'page' => $targetPage,
        'page_size' => $targetPerPage ?? $perPage,
    ]);
};
$rangeStart = max(1, min($page - 2, $pages - 4));
$rangeEnd = min($pages, $rangeStart + 4);
?>
<section class="admin-users-page">
    <header class="admin-users-page__header">
        <div class="admin-users-page__title">
            <p class="eyebrow">Administración de acceso</p>
            <h1>Usuarios</h1>
            <p>Administración centralizada de cuentas, roles y asignaciones por empresa y almacén.</p>
        </div>
        <?php if (($abilities['crear'] ?? false) === true): ?><a class="button" href="/admin/usuarios/crear">Nuevo usuario</a><?php endif; ?>
    </header>

    <?php if (is_string($notice ?? null) && $notice !== ''): ?><div class="alert alert--success"><?= e($notice) ?></div><?php endif; ?>

    <form class="admin-users-filters" method="get" action="/admin/usuarios">
        <label class="field admin-users-filter-search"><span>Buscar</span><input name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Nombre, usuario o correo..."></label>
        <label class="field"><span>Estado</span><select name="status"><?php foreach (['all' => 'Todos', 'active' => 'Activos', 'inactive' => 'Inactivos', 'deleted' => 'Eliminados'] as $value => $text): ?><option value="<?= e($value) ?>" <?= ($filters['status'] ?? 'all') === $value ? 'selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Rol</span><select name="role_id"><option value="">Todos</option><?php foreach ((array) ($roles ?? []) as $role): ?><option value="<?= e($role['id']) ?>" <?= (int) ($filters['role_id'] ?? 0) === (int) $role['id'] ? 'selected' : '' ?>><?= e($role['nombre'] ?? $role['name'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Empresa</span><select name="company_id"><option value="">Todas</option><?php foreach ((array) ($companies ?? []) as $company): ?><option value="<?= e($company['id']) ?>" <?= (int) ($filters['company_id'] ?? 0) === (int) $company['id'] ? 'selected' : '' ?>><?= e($company['nombre'] ?? $company['name'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Almacén</span><select name="warehouse_id"><option value="">Todos</option><?php foreach ((array) ($warehouses ?? []) as $warehouse): ?><option value="<?= e($warehouse['id']) ?>" <?= (int) ($filters['warehouse_id'] ?? 0) === (int) $warehouse['id'] ? 'selected' : '' ?>><?= e($warehouse['nombre'] ?? $warehouse['name'] ?? '') ?></option><?php endforeach; ?></select></label>
        <button class="button button--sm button--secondary admin-users-filter-submit" type="submit">Aplicar filtros</button>
    </form>

    <div class="admin-users-table-heading"><div><strong>Directorio de usuarios</strong><span><?= e($total) ?> <?= $total === 1 ? 'registro' : 'registros' ?></span></div><span class="admin-users-context-note">El contexto activo se muestra en la barra superior.</span></div>

    <div class="table-scroll admin-users-table-scroll" role="region" aria-label="Usuarios administrativos" tabindex="0">
        <table class="data-table admin-users-table">
            <colgroup><col class="admin-users-col-user"><col class="admin-users-col-email"><col class="admin-users-col-roles"><col class="admin-users-col-company"><col class="admin-users-col-status"><col class="admin-users-col-last-login"><col class="admin-users-col-actions"></colgroup>
            <thead><tr><th>Usuario</th><th>Correo</th><th>Roles</th><th>Empresas</th><th>Estado</th><th>Último acceso</th><th class="admin-users-table__actions-heading">Acciones</th></tr></thead>
            <tbody>
            <?php if ($rows === []): ?><tr><td colspan="7"><div class="users-empty-state"><strong>No se encontraron usuarios con los filtros actuales.</strong><span>Prueba otra búsqueda o cambia el estado seleccionado.</span><a class="button button--sm button--secondary" href="/admin/usuarios">Limpiar filtros</a></div></td></tr><?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <?php
                $deleted = ($row['eliminado_en'] ?? null) !== null;
                $active = (int) ($row['activo'] ?? 0) === 1 && !$deleted;
                $name = $fullName($row);
                $username = (string) ($row['username'] ?? '');
                $rowRoles = $roleNames((string) ($row['roles'] ?? ''));
                $visibleRoles = array_slice($rowRoles, 0, 2);
                $extraRoles = max(0, count($rowRoles) - count($visibleRoles));
                $hasMoreActions = $canSeeHistory || (($abilities['password'] ?? false) === true && !$deleted) || (($abilities['estado'] ?? false) === true && !$deleted);
                ?>
                <tr>
                    <td class="admin-users-identity"><span class="admin-users-avatar" aria-hidden="true"><?= e($initials($name, $username)) ?></span><span class="admin-users-identity__text"><strong class="admin-users-identity__name"><?= e($name !== '' ? $name : $username) ?></strong><small class="admin-users-identity__username">@<?= e($username) ?></small></span></td>
                    <td class="admin-users-email" title="<?= e($row['email'] ?? '') ?>"><?= e($row['email'] ?? '') ?></td>
                    <td><div class="admin-users-role-list"><?php if ($visibleRoles === []): ?><span class="users-muted">Sin roles</span><?php else: ?><?php foreach ($visibleRoles as $role): ?><span class="badge badge--neutral"><?= e($role) ?></span><?php endforeach; ?><?php if ($extraRoles > 0): ?><span class="badge badge--neutral" title="Más roles asignados">+<?= e($extraRoles) ?></span><?php endif; ?><?php endif; ?></div></td>
                    <td><div class="admin-users-company-summary"><strong><?= e($row['empresa_nombre'] ?? 'Sin alcance visible') ?></strong><?php if (!empty($row['almacen_nombre'])): ?><small class="table-subtext"><?= e($row['almacen_nombre']) ?></small><?php endif; ?></div></td>
                    <td><span class="badge <?= $deleted ? 'admin-users-badge--deleted' : ($active ? 'badge--success' : 'badge--warning') ?>"><?= $deleted ? 'Eliminado' : ($active ? 'Activo' : 'Inactivo') ?></span></td>
                    <td class="admin-users-last-login"><?= e($row['ultimo_acceso_en'] ?? 'Nunca') ?></td>
                    <td class="admin-users-actions"><div class="admin-users-action-group" data-user-actions-menu>
                        <a class="button button--sm button--secondary" href="/admin/usuarios/<?= e($row['id']) ?>">Ver</a>
                        <?php if (($abilities['editar'] ?? false) === true && !$deleted): ?><a class="button button--sm button--secondary" href="/admin/usuarios/<?= e($row['id']) ?>/editar">Editar</a><?php endif; ?>
                        <?php if ($hasMoreActions): ?>
                            <button class="button button--sm button--ghost admin-users-action-trigger" type="button" aria-label="Más acciones para <?= e($username) ?>" aria-haspopup="true" aria-expanded="false" data-user-actions-trigger><span aria-hidden="true">⋮</span></button>
                            <div class="admin-users-action-menu" role="menu" hidden data-user-actions-panel>
                                <a role="menuitem" href="/admin/usuarios/<?= e($row['id']) ?>">Ver detalle</a>
                                <?php if (($abilities['editar'] ?? false) === true && !$deleted): ?><a role="menuitem" href="/admin/usuarios/<?= e($row['id']) ?>/editar">Editar</a><?php endif; ?>
                                <?php if ($canSeeHistory): ?><a role="menuitem" href="/admin/usuarios/<?= e($row['id']) ?>/historial">Historial</a><?php endif; ?>
                                <?php if (($abilities['password'] ?? false) === true && !$deleted): ?><a role="menuitem" href="/admin/usuarios/<?= e($row['id']) ?>#seguridad">Cambiar contraseña</a><?php endif; ?>
                                <?php if (($abilities['estado'] ?? false) === true && !$deleted): ?>
                                    <span class="admin-users-action-menu__separator" role="separator"></span>
                                    <form method="post" action="/admin/usuarios/<?= e($row['id']) ?>/estado" data-confirm="<?= $active ? '¿Desactivar este usuario?' : '¿Activar este usuario?' ?>"><?= csrf_field($csrf) ?><input type="hidden" name="active" value="<?= $active ? '0' : '1' ?>"><button role="menuitem" type="submit"><?= $active ? 'Desactivar' : 'Activar' ?></button></form>
                                    <form method="post" action="/admin/usuarios/<?= e($row['id']) ?>/eliminar" data-confirm="¿Marcar este usuario como eliminado?"><?= csrf_field($csrf) ?><button class="admin-users-action-menu__danger" role="menuitem" type="submit">Eliminar</button></form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <footer class="admin-users-table-footer"><span>Mostrando <?= e($total === 0 ? 0 : (($page - 1) * $perPage) + 1) ?>–<?= e(min($page * $perPage, $total)) ?> de <?= e($total) ?> usuarios</span><div class="admin-users-table-footer__controls">
        <form class="admin-users-page-size" method="get" action="/admin/usuarios" data-page-size-form><input type="hidden" name="q" value="<?= e($filters['q'] ?? '') ?>"><input type="hidden" name="status" value="<?= e($filters['status'] ?? 'all') ?>"><input type="hidden" name="role_id" value="<?= e($filters['role_id'] ?? '') ?>"><input type="hidden" name="company_id" value="<?= e($filters['company_id'] ?? '') ?>"><input type="hidden" name="warehouse_id" value="<?= e($filters['warehouse_id'] ?? '') ?>"><label><span>Por página</span><select name="page_size" data-page-size-select><?php foreach ([20, 50, 100] as $size): ?><option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?></select></label><button class="button button--sm button--ghost" type="submit">Aplicar</button></form>
        <nav class="admin-users-pagination" aria-label="Paginación de usuarios"><?php if ($page > 1): ?><a class="button button--sm button--secondary" href="/admin/usuarios?<?= e($query($page - 1)) ?>">Anterior</a><?php endif; ?><?php for ($number = $rangeStart; $number <= $rangeEnd; $number++): ?><a class="admin-users-pagination__page<?= $number === $page ? ' is-current' : '' ?>" href="/admin/usuarios?<?= e($query($number)) ?>" <?= $number === $page ? 'aria-current="page"' : '' ?>><?= e($number) ?></a><?php endfor; ?><?php if ($page < $pages): ?><a class="button button--sm button--secondary" href="/admin/usuarios?<?= e($query($page + 1)) ?>">Siguiente</a><?php endif; ?></nav>
    </div></footer>
</section>
