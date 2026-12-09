<?php
declare(strict_types=1);
$values = is_array($values ?? null) ? $values : [];
$errors = is_array($errors ?? null) ? $errors : [];
$editing = ($editing ?? false) === true;
$userId = (int) ($userId ?? 0);
$selectedRoles = array_map('intval', is_array($values['roles'] ?? null) ? $values['roles'] : []);
$scope = is_array($values['scope_assignments'] ?? null) ? $values['scope_assignments'] : [];
$value = static fn (string $key): string => (string) ($values[$key] ?? '');
$error = static fn (string $key): string => (string) ($errors[$key] ?? '');
$action = $editing ? '/admin/usuarios/' . $userId : '/admin/usuarios';
$deleted = ($values['eliminado_en'] ?? null) !== null;
$active = (int) ($values['activo'] ?? 0) === 1 && !$deleted;
$statusLabel = $deleted ? 'Eliminado' : ($active ? 'Activo' : 'Inactivo');
$statusClass = $deleted ? 'badge--danger' : ($active ? 'badge--success' : 'badge--warning');
$assignedCompanyCount = 0;
$assignedWarehouseCount = 0;
foreach ($scope as $assignedWarehouseIds) {
    $assignedWarehouseIds = is_array($assignedWarehouseIds) ? array_filter(array_map('intval', $assignedWarehouseIds)) : [];
    if ($assignedWarehouseIds !== []) {
        $assignedCompanyCount++;
        $assignedWarehouseCount += count($assignedWarehouseIds);
    }
}
$securityHref = '/admin/usuarios/' . $userId . '#seguridad';
?>
<section class="admin-users-page admin-users-form-page<?= $editing ? ' admin-users-form-page--edit' : ' admin-users-form-page--create' ?>">
    <header class="admin-users-page__header admin-users-form-page__header">
        <?php if (!$editing): ?>
        <div class="users-form-page-header">
            <div class="users-form-page-header__content">
                <p class="eyebrow">Administración de acceso</p>
                <h1>Nuevo usuario</h1>
                <p>Cada persona posee una única cuenta en R-ERP con acceso configurable a múltiples roles, empresas y almacenes.</p>
            </div>
            <div class="users-form-page-header__actions">
                <a class="admin-users-back-link" href="/admin/usuarios">← Volver a Usuarios</a>
            </div>
        </div>
        <?php else: ?>
        <div class="users-form-page-header users-edit-header">
            <div class="users-form-page-header__content users-edit-header__content">
                <div class="users-edit-header__heading">
                    <div class="users-edit-header__title"><p class="eyebrow">Administración de acceso</p><div class="users-edit-header__title-line"><h1>Editar usuario</h1><span class="badge <?= e($statusClass) ?>"><?= e($statusLabel) ?></span></div><p>Las reglas de identidad, roles y alcance se validan en el servicio de usuarios.</p></div>
                    <span class="users-edit-header__identity">@<?= e($value('username')) ?></span>
                </div>
            </div>
            <div class="users-form-page-header__actions users-edit-header__actions">
                <a class="admin-users-back-link" href="/admin/usuarios">← Volver a Usuarios</a>
            </div>
        </div>
        <?php endif; ?>
    </header>
    <?php if ($errors !== []): ?><div class="alert alert--danger"><?= e($errors['general'] ?? 'Corrige los campos marcados.') ?></div><?php endif; ?>
    <form class="admin-user-form" method="post" action="<?= e($action) ?>">
        <?= csrf_field($csrf) ?>
        <fieldset class="admin-user-card admin-user-card--general<?= $editing ? ' admin-user-edit-card' : '' ?>"><legend>Datos generales</legend><p class="admin-user-card__description"><?= $editing ? 'Información principal de la cuenta.' : 'Información de identificación de la cuenta.' ?></p><div class="<?= $editing ? 'admin-users-edit-general-grid' : 'users-form-grid' ?>">
            <label class="field"><span>Username *</span><input name="username" required minlength="3" maxlength="50" pattern="[a-z0-9._-]{3,50}" autocomplete="username" value="<?= e($value('username')) ?>"><small>3–50 caracteres: a-z, 0-9, punto, guion y guion bajo.</small><?php if ($error('username') !== ''): ?><small class="field-error"><?= e($error('username')) ?></small><?php endif; ?></label>
            <label class="field"><span>Correo electrónico *</span><input type="email" name="email" required maxlength="254" autocomplete="email" placeholder="nombre@empresa.com" value="<?= e($value('email')) ?>"><?php if ($error('email') !== ''): ?><small class="field-error"><?= e($error('email')) ?></small><?php endif; ?></label>
        </div></fieldset>
        <?php if (!$editing): ?><fieldset class="admin-user-card admin-user-card--access"><legend>Acceso</legend><p class="admin-user-card__description">Credenciales iniciales de acceso al sistema.</p><div class="admin-user-access-grid"><label class="field"><span>Contraseña *</span><input type="password" name="password" required minlength="12" maxlength="255" autocomplete="new-password"><small>Mínimo 12 caracteres, máximo 255 caracteres.</small><?php if ($error('password') !== ''): ?><small class="field-error"><?= e($error('password')) ?></small><?php endif; ?></label><label class="field"><span>Confirmar contraseña *</span><input type="password" name="password_confirmation" required minlength="12" maxlength="255" autocomplete="new-password"><small>Debe coincidir con la contraseña ingresada.</small><?php if ($error('password_confirmation') !== ''): ?><small class="field-error"><?= e($error('password_confirmation')) ?></small><?php endif; ?></label></div></fieldset><?php endif; ?>
        <fieldset class="admin-user-card admin-user-card--roles<?= $editing ? ' admin-user-edit-card' : '' ?>"><legend>Roles</legend><?php if ($editing): ?><div class="admin-users-edit-section-heading"><div><p class="admin-user-card__description">Roles actuales asignados. Los permisos provienen exclusivamente de estos roles.</p></div><span class="admin-users-section-count"><?= e((string) count($selectedRoles)) ?> <?= count($selectedRoles) === 1 ? 'rol' : 'roles' ?> asignados</span></div><?php else: ?><p class="admin-user-card__description">Seleccione uno o varios roles para el usuario.</p><?php endif; ?><p class="admin-user-info-notice">Los permisos no se asignan directamente al usuario. Los permisos efectivos provienen exclusivamente de los roles seleccionados.</p><div class="admin-users-role-grid"><?php foreach ((array) ($roles ?? []) as $role): ?><?php $roleId = (int) ($role['id'] ?? 0); $roleCode = (string) ($role['codigo'] ?? $role['code'] ?? ''); $roleDescription = (string) ($role['descripcion'] ?? $role['description'] ?? ''); $roleSelected = in_array($roleId, $selectedRoles, true); ?><label class="admin-users-role-option<?= $editing && $roleSelected ? ' is-selected' : '' ?>"><input type="checkbox" name="roles[]" value="<?= e($roleId) ?>" <?= $roleSelected ? 'checked' : '' ?>><span class="admin-users-role-option__body"><span class="admin-users-role-option__heading"><strong><?= e($role['nombre'] ?? $role['name'] ?? '') ?></strong><?php if ($editing && strtoupper($roleCode) === 'ADMIN'): ?><span class="badge badge--warning">Rol sensible</span><?php endif; ?></span><small><?= e($roleCode) ?><?= $roleDescription !== '' ? ' · ' . e($roleDescription) : '' ?></small></span></label><?php endforeach; ?></div><?php if ($error('roles') !== ''): ?><small class="field-error"><?= e($error('roles')) ?></small><?php endif; ?></fieldset>
        <fieldset class="admin-user-card admin-user-card--scope<?= $editing ? ' admin-user-edit-card' : '' ?>"><legend>Empresas y almacenes</legend><?php if ($editing): ?><div class="admin-users-edit-section-heading"><div><p class="admin-user-card__description">Agregue o retire empresas y sus almacenes autorizados.</p></div><span class="admin-users-section-count"><?= e((string) $assignedCompanyCount) ?> empresas · <?= e((string) $assignedWarehouseCount) ?> almacenes</span></div><?php else: ?><p class="admin-user-card__description">Asigne las empresas autorizadas y seleccione únicamente los almacenes correspondientes dentro de cada empresa.</p><?php endif; ?><p class="admin-user-info-notice">Un usuario activo necesita al menos una empresa y un almacén asignado.</p><div class="users-scope-tree">
            <?php foreach ((array) ($companies ?? []) as $company): ?><?php $companyId = (int) $company['id']; $selectedWarehouses = array_map('intval', is_array($scope[$companyId] ?? null) ? $scope[$companyId] : []); $companyWarehouseCount = 0; foreach ((array) ($warehouses ?? []) as $warehouse) { if ((int) ($warehouse['empresa_id'] ?? $warehouse['company_id'] ?? 0) === $companyId) { $companyWarehouseCount++; } } ?><section class="users-scope-company" data-scope-company-block>
                <div class="users-scope-company__header"><label class="users-scope-company__label"><input type="checkbox" data-scope-company value="<?= e($companyId) ?>" <?= $selectedWarehouses !== [] ? 'checked' : '' ?>><strong><?= e($company['nombre'] ?? $company['name'] ?? '') ?></strong></label><span class="users-scope-company__count" data-scope-company-count>0 de <?= e($companyWarehouseCount) ?> asignados</span></div>
                <div class="users-scope-warehouses"><?php foreach ((array) ($warehouses ?? []) as $warehouse): ?><?php if ((int) ($warehouse['empresa_id'] ?? $warehouse['company_id'] ?? 0) !== $companyId) { continue; } ?><?php $warehouseId = (int) $warehouse['id']; ?><label class="users-scope-warehouse"><input type="checkbox" name="scope_assignments[<?= e($companyId) ?>][]" value="<?= e($warehouseId) ?>" data-scope-warehouse data-company-id="<?= e($companyId) ?>" <?= in_array($warehouseId, $selectedWarehouses, true) ? 'checked' : '' ?>><span><?= e($warehouse['nombre'] ?? $warehouse['name'] ?? '') ?></span></label><?php endforeach; ?></div>
            </section><?php endforeach; ?>
        </div><?php if ($error('scope') !== ''): ?><small class="field-error"><?= e($error('scope')) ?></small><?php endif; ?></fieldset>
        <?php if (!$editing): ?><label class="admin-user-active-control"><input type="checkbox" name="activo" value="1" checked><span>Crear usuario activo</span></label><?php else: ?><p class="admin-users-audit-note">Todos los cambios quedan registrados en el historial de auditoría.</p><?php endif; ?>
        <div class="form-actions admin-user-form__actions"><a class="button button--secondary" href="/admin/usuarios">Cancelar</a><button class="button" type="submit"><?= $editing ? 'Guardar cambios' : 'Crear usuario' ?></button></div>
    </form>
    <?php if ($editing): ?><section class="admin-users-security-card" aria-labelledby="admin-users-security-title"><div><h2 id="admin-users-security-title">Seguridad y acciones sensibles</h2><p>El restablecimiento de contraseña, la suspensión y la eliminación se gestionan por separado con sus controles y permisos correspondientes.</p></div><a class="button button--secondary" href="<?= e($securityHref) ?>">Ir a Seguridad</a></section><?php endif; ?>
</section>
