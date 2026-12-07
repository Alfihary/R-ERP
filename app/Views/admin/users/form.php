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
<section class="admin-users-page">
    <header class="admin-users-page__header"><div><p class="eyebrow">Administración de acceso</p><h1><?= $editing ? 'Editar usuario' : 'Nuevo usuario' ?></h1><p>Las reglas de identidad, roles y alcance se validan en el servicio de usuarios.</p></div><a class="button button--secondary" href="/admin/usuarios">Volver</a></header>
    <?php if ($errors !== []): ?><div class="alert alert--danger"><?= e($errors['general'] ?? 'Corrige los campos marcados.') ?></div><?php endif; ?>
    <form class="admin-user-form" method="post" action="<?= e($action) ?>">
        <?= csrf_field($csrf) ?>
        <fieldset><legend>Datos generales</legend><div class="users-form-grid">
            <label class="field"><span>Username *</span><input name="username" required minlength="3" maxlength="50" pattern="[a-z0-9._-]{3,50}" autocomplete="username" value="<?= e($value('username')) ?>"><small>3–50 caracteres: a-z, 0-9, punto, guion y guion bajo.</small><?php if ($error('username') !== ''): ?><small class="field-error"><?= e($error('username')) ?></small><?php endif; ?></label>
            <label class="field"><span>Correo *</span><input type="email" name="email" required maxlength="254" autocomplete="email" value="<?= e($value('email')) ?>"><?php if ($error('email') !== ''): ?><small class="field-error"><?= e($error('email')) ?></small><?php endif; ?></label>
        </div></fieldset>
        <?php if (!$editing): ?><fieldset><legend>Acceso inicial</legend><label class="field"><span>Contraseña *</span><input type="password" name="password" required minlength="12" maxlength="255" autocomplete="new-password"><small>Mínimo 12 caracteres. Nunca se conserva tras un error.</small></label><label class="field"><span>Confirmar contraseña *</span><input type="password" name="password_confirmation" required minlength="12" maxlength="255" autocomplete="new-password"></label></fieldset><?php endif; ?>
        <fieldset><legend>Roles</legend><p class="form-help">Los permisos efectivos se heredan exclusivamente de los roles asignados.</p><div class="admin-users-role-grid"><?php foreach ((array) ($roles ?? []) as $role): ?><label class="field field--inline"><input type="checkbox" name="roles[]" value="<?= e($role['id']) ?>" <?= in_array((int) $role['id'], $selectedRoles, true) ? 'checked' : '' ?>><span><?= e($role['nombre'] ?? $role['name'] ?? '') ?> <small>(<?= e($role['codigo'] ?? $role['code'] ?? '') ?>)</small></span></label><?php endforeach; ?></div><?php if ($error('roles') !== ''): ?><small class="field-error"><?= e($error('roles')) ?></small><?php endif; ?></fieldset>
        <fieldset><legend>Empresas y almacenes</legend><p class="form-help">Un usuario activo necesita al menos una empresa y un almacén asignado.</p><div class="users-scope-tree">
            <?php foreach ((array) ($companies ?? []) as $company): ?><?php $companyId = (int) $company['id']; $selectedWarehouses = array_map('intval', is_array($scope[$companyId] ?? null) ? $scope[$companyId] : []); ?><section class="users-scope-company" data-scope-company-block>
                <label class="field field--inline users-scope-company__label"><input type="checkbox" data-scope-company value="<?= e($companyId) ?>" <?= $selectedWarehouses !== [] ? 'checked' : '' ?>><strong><?= e($company['nombre'] ?? $company['name'] ?? '') ?></strong></label>
                <div class="users-scope-warehouses"><?php foreach ((array) ($warehouses ?? []) as $warehouse): ?><?php if ((int) ($warehouse['empresa_id'] ?? $warehouse['company_id'] ?? 0) !== $companyId) { continue; } ?><?php $warehouseId = (int) $warehouse['id']; ?><label class="field field--inline"><input type="checkbox" name="scope_assignments[<?= e($companyId) ?>][]" value="<?= e($warehouseId) ?>" data-scope-warehouse data-company-id="<?= e($companyId) ?>" <?= in_array($warehouseId, $selectedWarehouses, true) ? 'checked' : '' ?>><span><?= e($warehouse['nombre'] ?? $warehouse['name'] ?? '') ?></span></label><?php endforeach; ?></div>
            </section><?php endforeach; ?>
        </div><?php if ($error('scope') !== ''): ?><small class="field-error"><?= e($error('scope')) ?></small><?php endif; ?></fieldset>
        <?php if (!$editing): ?><label class="field field--inline"><input type="checkbox" name="activo" value="1" checked><span>Crear usuario activo</span></label><?php endif; ?>
        <div class="form-actions"><button class="button" type="submit"><?= $editing ? 'Guardar cambios' : 'Crear usuario' ?></button><a class="button button--secondary" href="/admin/usuarios">Cancelar</a></div>
    </form>
</section>
