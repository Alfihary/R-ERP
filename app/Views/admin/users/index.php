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
$label = static function (array $row): string {
    return trim(implode(' ', array_filter([$row['primer_nombre'] ?? '', $row['segundo_nombre'] ?? '', $row['apellido_paterno'] ?? '', $row['apellido_materno'] ?? '']))) ?: 'Sin nombre visible';
};
$query = static function (int $targetPage) use ($filters, $perPage): string {
    return http_build_query(['q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? 'all', 'role_id' => $filters['role_id'] ?? null, 'company_id' => $filters['company_id'] ?? null, 'warehouse_id' => $filters['warehouse_id'] ?? null, 'page' => $targetPage, 'page_size' => $perPage]);
};
?>
<section class="admin-users-page">
    <header class="admin-users-page__header"><div><p class="eyebrow">Administración de acceso</p><h1>Usuarios</h1><p>Gestiona identidad, estado, alcance y roles con controles por acción.</p></div><?php if (($abilities['crear'] ?? false) === true): ?><a class="button" href="/admin/usuarios/crear">Nuevo usuario</a><?php endif; ?></header>
    <?php if (is_string($notice ?? null) && $notice !== ''): ?><div class="alert alert--success"><?= e($notice) ?></div><?php endif; ?>
    <form class="admin-users-filters" method="get" action="/admin/usuarios">
        <label class="field"><span>Buscar</span><input name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Usuario, correo o nombre"></label>
        <label class="field"><span>Estado</span><select name="status"><?php foreach (['all' => 'Activos e inactivos', 'active' => 'Activos', 'inactive' => 'Inactivos', 'deleted' => 'Eliminados'] as $value => $text): ?><option value="<?= e($value) ?>" <?= ($filters['status'] ?? 'all') === $value ? 'selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Rol</span><select name="role_id"><option value="">Todos</option><?php foreach ((array) ($roles ?? []) as $role): ?><option value="<?= e($role['id']) ?>" <?= (int) ($filters['role_id'] ?? 0) === (int) $role['id'] ? 'selected' : '' ?>><?= e($role['nombre'] ?? $role['name'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Empresa</span><select name="company_id"><option value="">Todas</option><?php foreach ((array) ($companies ?? []) as $company): ?><option value="<?= e($company['id']) ?>" <?= (int) ($filters['company_id'] ?? 0) === (int) $company['id'] ? 'selected' : '' ?>><?= e($company['nombre'] ?? $company['name'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Almacén</span><select name="warehouse_id"><option value="">Todos</option><?php foreach ((array) ($warehouses ?? []) as $warehouse): ?><option value="<?= e($warehouse['id']) ?>" <?= (int) ($filters['warehouse_id'] ?? 0) === (int) $warehouse['id'] ? 'selected' : '' ?>><?= e($warehouse['nombre'] ?? $warehouse['name'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Por página</span><select name="page_size"><?php foreach ([20, 50, 100] as $size): ?><option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?></select></label>
        <button class="button button--secondary" type="submit">Filtrar</button>
    </form>
    <div class="table-scroll" role="region" aria-label="Usuarios administrativos" tabindex="0"><table class="data-table admin-users-table"><thead><tr><th>Usuario</th><th>Correo</th><th>Roles</th><th>Empresas</th><th>Estado</th><th>Último acceso</th><th>Acciones</th></tr></thead><tbody>
    <?php if ($rows === []): ?><tr><td colspan="7"><div class="users-empty-state"><strong>Sin usuarios para estos filtros</strong><span>Prueba otra búsqueda o cambia el estado seleccionado.</span></div></td></tr><?php endif; ?>
    <?php foreach ($rows as $row): ?><?php $deleted = ($row['eliminado_en'] ?? null) !== null; $active = (int) ($row['activo'] ?? 0) === 1 && !$deleted; ?><tr>
        <td><strong><?= e($row['username'] ?? '') ?></strong><small class="table-subtext"><?= e($label($row)) ?></small></td><td><?= e($row['email'] ?? '') ?></td><td><span class="admin-users-roles"><?= e($row['roles'] ?? 'Sin roles') ?></span></td>
        <td><span class="admin-users-scope-label"><?= e($row['empresa_nombre'] ?? 'Sin alcance visible') ?></span><?php if (!empty($row['almacen_nombre'])): ?><small class="table-subtext"><?= e($row['almacen_nombre']) ?></small><?php endif; ?></td>
        <td><span class="badge <?= $deleted ? 'badge--danger' : ($active ? 'badge--success' : 'badge--warning') ?>"><?= $deleted ? 'Eliminado' : ($active ? 'Activo' : 'Inactivo') ?></span></td><td><?= e($row['ultimo_acceso_en'] ?? 'Nunca') ?></td>
        <td class="actions admin-users-actions"><a class="button button--sm button--secondary" href="/admin/usuarios/<?= e($row['id']) ?>">Ver</a><?php if (($abilities['editar'] ?? false) === true && !$deleted): ?><a class="button button--sm button--secondary" href="/admin/usuarios/<?= e($row['id']) ?>/editar">Editar</a><?php endif; ?><?php if ($canSeeHistory): ?><a class="button button--sm button--ghost" href="/admin/usuarios/<?= e($row['id']) ?>/historial">Historial</a><?php endif; ?><?php if (($abilities['password'] ?? false) === true && !$deleted): ?><a class="button button--sm button--ghost" href="/admin/usuarios/<?= e($row['id']) ?>#seguridad">Contraseña</a><?php endif; ?><?php if (($abilities['estado'] ?? false) === true && !$deleted): ?><form method="post" action="/admin/usuarios/<?= e($row['id']) ?>/estado" data-confirm="<?= $active ? '¿Desactivar este usuario?' : '¿Activar este usuario?' ?>"><?= csrf_field($csrf) ?><input type="hidden" name="active" value="<?= $active ? '0' : '1' ?>"><button class="button button--sm button--ghost" type="submit"><?= $active ? 'Desactivar' : 'Activar' ?></button></form><form method="post" action="/admin/usuarios/<?= e($row['id']) ?>/eliminar" data-confirm="¿Marcar este usuario como eliminado?"><?= csrf_field($csrf) ?><button class="button button--sm button--danger" type="submit">Eliminar</button></form><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <footer class="pagination"><span>Total: <?= e($total) ?></span><span>Página <?= e($page) ?> de <?= e($pages) ?></span><?php if ($page > 1): ?><a href="/admin/usuarios?<?= e($query($page - 1)) ?>">Anterior</a><?php endif; ?><?php if ($page < $pages): ?><a href="/admin/usuarios?<?= e($query($page + 1)) ?>">Siguiente</a><?php endif; ?></footer>
</section>
