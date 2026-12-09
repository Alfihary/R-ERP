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
?>
<section class="admin-users-page admin-users-form-page<?= $editing ? '' : ' admin-users-form-page--create' ?>">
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
        <div class="admin-users-page__title">
            <a class="admin-users-back-link" href="/admin/usuarios">← Volver a Usuarios</a>
            <p class="eyebrow">Administración de acceso</p>
            <h1>Editar usuario</h1>
            <p>Las reglas de identidad, roles y alcance se validan en el servicio de usuarios.</p>
        </div>
        <?php endif; ?>
    </header>
    <?php if ($errors !== []): ?><div class="alert alert--danger"><?= e($errors['general'] ?? 'Corrige los campos marcados.') ?></div><?php endif; ?>
    <form class="admin-user-form" method="post" action="<?= e($action) ?>">
        <?= csrf_field($csrf) ?>
        <fieldset class="admin-user-card admin-user-card--general"><legend>Datos generales</legend><p class="admin-user-card__description">Información de identificación de la cuenta.</p><div class="users-form-grid">
            <label class="field"><span>Username *</span><input name="username" required minlength="3" maxlength="50" pattern="[a-z0-9._-]{3,50}" autocomplete="username" value="<?= e($value('username')) ?>"><small>3–50 caracteres: a-z, 0-9, punto, guion y guion bajo.</small><?php if ($error('username') !== ''): ?><small class="field-error"><?= e($error('username')) ?></small><?php endif; ?></label>
            <label class="field"><span>Correo electrónico *</span><input type="email" name="email" required maxlength="254" autocomplete="email" placeholder="nombre@empresa.com" value="<?= e($value('email')) ?>"><?php if ($error('email') !== ''): ?><small class="field-error"><?= e($error('email')) ?></small><?php endif; ?></label>
        </div></fieldset>
        <?php if (!$editing): ?><fieldset class="admin-user-card admin-user-card--access"><legend>Acceso</legend><p class="admin-user-card__description">Credenciales iniciales de acceso al sistema.</p><div class="admin-user-access-grid"><label class="field"><span>Contraseña *</span><input type="password" name="password" required minlength="12" maxlength="255" autocomplete="new-password"><small>Mínimo 12 caracteres, máximo 255 caracteres.</small><?php if ($error('password') !== ''): ?><small class="field-error"><?= e($error('password')) ?></small><?php endif; ?></label><label class="field"><span>Confirmar contraseña *</span><input type="password" name="password_confirmation" required minlength="12" maxlength="255" autocomplete="new-password"><small>Debe coincidir con la contraseña ingresada.</small><?php if ($error('password_confirmation') !== ''): ?><small class="field-error"><?= e($error('password_confirmation')) ?></small><?php endif; ?></label></div></fieldset><?php endif; ?>
        <fieldset class="admin-user-card admin-user-card--roles"><legend>Roles</legend><p class="admin-user-card__description">Seleccione uno o varios roles para el usuario.</p><p class="admin-user-info-notice">Los permisos no se asignan directamente al usuario. Los permisos efectivos provienen exclusivamente de los roles seleccionados.</p><div class="admin-users-role-grid"><?php foreach ((array) ($roles ?? []) as $role): ?><?php $roleDescription = (string) ($role['descripcion'] ?? $role['description'] ?? ''); ?><label class="admin-users-role-option"><input type="checkbox" name="roles[]" value="<?= e($role['id']) ?>" <?= in_array((int) $role['id'], $selectedRoles, true) ? 'checked' : '' ?>><span class="admin-users-role-option__body"><strong><?= e($role['nombre'] ?? $role['name'] ?? '') ?></strong><small><?= e($role['codigo'] ?? $role['code'] ?? '') ?><?= $roleDescription !== '' ? ' · ' . e($roleDescription) : '' ?></small></span></label><?php endforeach; ?></div><?php if ($error('roles') !== ''): ?><small class="field-error"><?= e($error('roles')) ?></small><?php endif; ?></fieldset>
        <fieldset class="admin-user-card admin-user-card--scope"><legend>Empresas y almacenes</legend><p class="admin-user-card__description">Asigne las empresas autorizadas y seleccione únicamente los almacenes correspondientes dentro de cada empresa.</p><p class="admin-user-info-notice">Un usuario activo necesita al menos una empresa y un almacén asignado.</p><div class="users-scope-tree">
            <?php foreach ((array) ($companies ?? []) as $company): ?><?php $companyId = (int) $company['id']; $selectedWarehouses = array_map('intval', is_array($scope[$companyId] ?? null) ? $scope[$companyId] : []); $companyWarehouseCount = 0; foreach ((array) ($warehouses ?? []) as $warehouse) { if ((int) ($warehouse['empresa_id'] ?? $warehouse['company_id'] ?? 0) === $companyId) { $companyWarehouseCount++; } } ?><section class="users-scope-company" data-scope-company-block>
                <div class="users-scope-company__header"><label class="users-scope-company__label"><input type="checkbox" data-scope-company value="<?= e($companyId) ?>" <?= $selectedWarehouses !== [] ? 'checked' : '' ?>><strong><?= e($company['nombre'] ?? $company['name'] ?? '') ?></strong></label><span class="users-scope-company__count" data-scope-company-count>0 de <?= e($companyWarehouseCount) ?> asignados</span></div>
                <div class="users-scope-warehouses"><?php foreach ((array) ($warehouses ?? []) as $warehouse): ?><?php if ((int) ($warehouse['empresa_id'] ?? $warehouse['company_id'] ?? 0) !== $companyId) { continue; } ?><?php $warehouseId = (int) $warehouse['id']; ?><label class="users-scope-warehouse"><input type="checkbox" name="scope_assignments[<?= e($companyId) ?>][]" value="<?= e($warehouseId) ?>" data-scope-warehouse data-company-id="<?= e($companyId) ?>" <?= in_array($warehouseId, $selectedWarehouses, true) ? 'checked' : '' ?>><span><?= e($warehouse['nombre'] ?? $warehouse['name'] ?? '') ?></span></label><?php endforeach; ?></div>
            </section><?php endforeach; ?>
        </div><?php if ($error('scope') !== ''): ?><small class="field-error"><?= e($error('scope')) ?></small><?php endif; ?></fieldset>
        <?php if (!$editing): ?><label class="admin-user-active-control"><input type="checkbox" name="activo" value="1" checked><span>Crear usuario activo</span></label><?php endif; ?>
        <div class="form-actions admin-user-form__actions"><a class="button button--secondary" href="/admin/usuarios">Cancelar</a><button class="button" type="submit"><?= $editing ? 'Guardar cambios' : 'Crear usuario' ?></button></div>
    </form>
</section>
