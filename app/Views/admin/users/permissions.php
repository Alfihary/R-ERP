<?php
declare(strict_types=1);
$detail = is_array($detail ?? null) ? $detail : [];
$permissions = is_array($permissions ?? null) ? $permissions : [];
$userId = (int) ($detail['id'] ?? $user_id ?? 0);
?>
<section class="admin-users-page"><header class="admin-users-page__header"><div><p class="eyebrow">Acceso efectivo</p><h1>Permisos de <?= e($detail['username'] ?? '') ?></h1><p>Los permisos se heredan de los roles y se muestran sólo como consulta.</p></div><a class="button button--secondary" href="/admin/usuarios/<?= e($userId) ?>">Volver a la ficha</a></header>
    <?php if ($permissions === []): ?><div class="users-empty-state"><strong>Sin permisos efectivos</strong><span>No hay permisos activos derivados de los roles actuales.</span></div><?php else: ?><div class="table-scroll" role="region" aria-label="Permisos efectivos" tabindex="0"><table class="data-table"><thead><tr><th>Módulo</th><th>Permiso</th><th>Descripción</th><th>Roles que lo conceden</th></tr></thead><tbody><?php foreach ($permissions as $permission): ?><tr><td><?= e($permission['module'] ?? $permission['permission_module'] ?? '—') ?></td><td><strong><?= e($permission['code'] ?? $permission['permission_code'] ?? '') ?></strong></td><td><?= e($permission['name'] ?? $permission['description'] ?? '') ?></td><td><?= e(implode(', ', array_map(static fn (mixed $role): string => is_array($role) ? (string) ($role['name'] ?? $role['nombre'] ?? $role['code'] ?? '') : (string) $role, (array) ($permission['granting_roles'] ?? [])))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
