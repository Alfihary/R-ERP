<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Domain\Auth\AuthService;
use App\Domain\Security\PermissionService;
use App\Domain\Scope\ScopeContextService;
use App\Domain\Users\UserAdminConflictException;
use App\Domain\Users\UserAdminService;
use App\Domain\Users\UserAdminValidationException;
use App\Domain\Users\UserReadService;
use App\Infrastructure\Repositories\RoleRepository;
use App\Infrastructure\Repositories\ScopeRepository;
use App\Infrastructure\Repositories\UserRepository;
use App\Support\Security\CsrfTokenService;

final class AdminUserController
{
    public function __construct(
        private readonly Config $config,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly ScopeContextService $scopeContext,
        private readonly CsrfTokenService $csrf,
        private readonly UserAdminService $users,
        private readonly UserReadService $userRead,
        private readonly UserRepository $userRepository,
        private readonly RoleRepository $roleRepository,
        private readonly ScopeRepository $scopeRepository
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->render('admin/users/index', [
            'result' => $this->userRepository->paginateAdmin($this->listFilters($request->query())),
            'companies' => $this->scopeRepository->activeCompanyOptions(),
            'warehouses' => $this->scopeRepository->activeWarehouseOptions(),
            'roles' => $this->roleRepository->activeOptions(),
            'notice' => $this->resultMessage($request),
            'abilities' => $this->abilities(),
            'canSeePermissions' => $this->can('seguridad.rbac.ver'),
            'canSeeHistory' => $this->can('auditoria.ver'),
        ], 'Usuarios');
    }

    /** @param array<string,string> $params */
    public function detail(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        $canSeeHistory = $this->can('auditoria.ver');
        $detail = $this->userRead->detail(
            $id,
            $canSeeHistory ? $this->historyFilters($request->query()) : [],
            $canSeeHistory
        );
        if ($detail === null) {
            return $this->notFound();
        }
        if (!$this->can('seguridad.rbac.ver')) {
            unset($detail['effective_permissions']);
        }
        return $this->wantsJson($request)
            ? Response::json(['data' => $detail])
            : $this->renderRead('admin/users/detail', ['detail' => $detail, 'canSeeHistory' => $canSeeHistory], 'Detalle de usuario');
    }

    /** @param array<string,string> $params */
    public function permissions(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        $detail = $this->userRead->detail($id);
        if ($detail === null) {
            return $this->notFound();
        }
        $data = [
            'user_id' => $id,
            'permissions' => $detail['effective_permissions'] ?? [],
        ];
        return $this->wantsJson($request)
            ? Response::json($data)
            : $this->renderRead('admin/users/permissions', ['detail' => $detail, 'permissions' => $data['permissions']], 'Permisos efectivos');
    }

    /** @param array<string,string> $params */
    public function history(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        $history = $this->userRead->history($id, $this->historyFilters($request->query()));
        if ($history === null) {
            return $this->notFound();
        }
        return $this->wantsJson($request)
            ? Response::json(['user_id' => $id, ...$history])
            : $this->renderRead('admin/users/history', ['userId' => $id, 'history' => $history], 'Historial de usuario');
    }

    public function createForm(Request $request): Response
    {
        return $this->renderForm([], [], false, 200);
    }

    public function store(Request $request): Response
    {
        try {
            $id = $this->users->create($this->serviceInput($request->body(), true), $this->actorId());
        } catch (UserAdminValidationException $exception) {
            return $this->renderForm($this->safeOldInput($request->body()), $exception->errors(), false, 422);
        } catch (UserAdminConflictException $exception) {
            return $this->renderForm($this->safeOldInput($request->body()), ['general' => $exception->getMessage()], false, 409);
        }

        return Response::redirect('/admin/usuarios?result=created&id=' . $id);
    }

    /** @param array<string,string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        $user = $this->userRepository->findAdminById($id);
        if ($user === null || $user['eliminado_en'] !== null) {
            return $this->notFound();
        }

        $user['roles'] = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->roleRepository->activeRolesForUser($id)
        );
        $user['scope_assignments'] = $this->scopeAssignmentsFromGrouped($this->scopeRepository->groupedScopeForAdmin($id));
        return $this->renderForm($user, [], true, 200, $id);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        if ($this->userRepository->findAdminById($id) === null) {
            return $this->notFound();
        }
        try {
            $this->users->update($id, $this->serviceInput($request->body(), false), $this->actorId());
        } catch (UserAdminValidationException $exception) {
            return $this->renderForm($this->safeOldInput($request->body()), $exception->errors(), true, 422, $id);
        } catch (UserAdminConflictException $exception) {
            return $this->renderForm($this->safeOldInput($request->body()), ['general' => $exception->getMessage()], true, 409, $id);
        }
        return Response::redirect('/admin/usuarios?result=updated');
    }

    /** @param array<string,string> $params */
    public function changeStatus(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        if ($this->userRepository->findAdminById($id) === null) {
            return $this->notFound();
        }
        $active = (string) $request->input('active') === '1';
        try {
            $this->users->changeStatus($id, $active, $this->actorId());
        } catch (UserAdminConflictException|UserAdminValidationException $exception) {
            return Response::redirect('/admin/usuarios?result=conflict');
        }
        return Response::redirect('/admin/usuarios?result=' . ($active ? 'activated' : 'deactivated'));
    }

    /** @param array<string,string> $params */
    public function softDelete(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        if ($this->userRepository->findAdminById($id) === null) {
            return $this->notFound();
        }
        try {
            $this->users->softDelete($id, $this->actorId());
        } catch (UserAdminConflictException|UserAdminValidationException $exception) {
            return Response::redirect('/admin/usuarios?result=conflict');
        }
        return Response::redirect('/admin/usuarios?result=deleted');
    }

    /** @param array<string,string> $params */
    public function roles(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        if ($this->userRepository->findAdminById($id) === null) {
            return $this->notFound();
        }
        $roleIds = is_array($request->input('roles')) ? $request->input('roles') : [];
        if (count($roleIds) > 100) {
            return Response::redirect('/admin/usuarios/' . $id . '/editar?result=validation');
        }
        try {
            $this->users->syncRoles($id, $roleIds, $this->actorId());
        } catch (UserAdminConflictException|UserAdminValidationException $exception) {
            return Response::redirect('/admin/usuarios?result=conflict');
        }
        return Response::redirect('/admin/usuarios?result=roles');
    }

    /** @param array<string,string> $params */
    public function scope(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        if ($this->userRepository->findAdminById($id) === null) {
            return $this->notFound();
        }
        $assignments = $request->input('scope_assignments');
        if (!is_array($assignments)) {
            return Response::redirect('/admin/usuarios/' . $id . '/editar?result=validation');
        }
        if (!$this->scopeRequestWithinLimits($assignments)) {
            return Response::redirect('/admin/usuarios/' . $id . '/editar?result=validation');
        }
        try {
            $this->users->updateScope($id, $assignments, $this->actorId());
        } catch (UserAdminConflictException|UserAdminValidationException $exception) {
            return Response::redirect('/admin/usuarios/' . $id . '/editar?result=conflict');
        }
        return Response::redirect('/admin/usuarios/' . $id . '/editar?result=scope');
    }

    /** @param array<string,string> $params */
    public function password(Request $request, array $params): Response
    {
        $id = $this->idFromParams($params);
        if ($this->userRepository->findAdminById($id) === null) {
            return $this->notFound();
        }
        try {
            $this->users->resetPassword(
                $id,
                (string) $request->input('password', ''),
                (string) $request->input('password_confirmation', ''),
                $this->actorId()
            );
        } catch (UserAdminConflictException|UserAdminValidationException $exception) {
            return Response::redirect('/admin/usuarios?result=validation');
        }
        return Response::redirect('/admin/usuarios?result=password');
    }

    /** @return array<string,bool> */
    private function abilities(): array
    {
        $id = $this->actorId();
        return [
            'acceder' => $this->permissions->allows($id, 'usuarios.acceder'),
            'crear' => $this->permissions->allows($id, 'usuarios.crear'),
            'editar' => $this->permissions->allows($id, 'usuarios.editar'),
            'estado' => $this->permissions->allows($id, 'usuarios.estado'),
            'roles' => $this->permissions->allows($id, 'usuarios.roles'),
            'password' => $this->permissions->allows($id, 'usuarios.password'),
        ];
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    private function serviceInput(array $body, bool $withPassword): array
    {
        if (!$this->userRequestWithinLimits($body)) {
            throw new UserAdminValidationException(['scope' => 'La solicitud excede los límites permitidos.']);
        }
        $input = [
            'username' => $body['username'] ?? '',
            'email' => $body['email'] ?? '',
            'company_id' => $body['company_id'] ?? null,
            'warehouse_id' => $body['warehouse_id'] ?? null,
            'roles' => is_array($body['roles'] ?? null) ? $body['roles'] : [],
            'activo' => ($body['activo'] ?? null) === '1',
        ];
        if (is_array($body['scope_assignments'] ?? null)) {
            $input['scope_assignments'] = $body['scope_assignments'];
        }
        if ($withPassword) {
            $input['password'] = $body['password'] ?? '';
        }
        return $input;
    }

    /** @param array<string,mixed> $query @return array<string,mixed> */
    private function listFilters(array $query): array
    {
        return [
            'q' => $this->scalarQuery($query['q'] ?? ''),
            'status' => $this->scalarQuery($query['estado'] ?? $query['status'] ?? 'all'),
            'role_id' => $this->positiveQuery($query['rol'] ?? $query['role_id'] ?? null),
            'company_id' => $this->positiveQuery($query['empresa'] ?? $query['company_id'] ?? null),
            'warehouse_id' => $this->positiveQuery($query['almacen'] ?? $query['warehouse_id'] ?? null),
            'page' => $this->positiveQuery($query['page'] ?? null),
            'per_page' => $this->positiveQuery($query['page_size'] ?? $query['per_page'] ?? null),
        ];
    }

    /** @param array<string,mixed> $query @return array<string,mixed> */
    private function historyFilters(array $query): array
    {
        return [
            'page' => $query['page'] ?? null,
            'per_page' => $query['page_size'] ?? $query['per_page'] ?? null,
            'fecha_desde' => $query['date_from'] ?? $query['fecha_desde'] ?? null,
            'fecha_hasta' => $query['date_to'] ?? $query['fecha_hasta'] ?? null,
            'accion' => $query['action'] ?? $query['accion'] ?? null,
            'actor_usuario_id' => $query['actor'] ?? $query['actor_usuario_id'] ?? null,
        ];
    }

    private function scalarQuery(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function positiveQuery(mixed $value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    /** @param array<string,mixed> $body */
    private function userRequestWithinLimits(array $body): bool
    {
        $roles = $body['roles'] ?? [];
        if (!is_array($roles) || count($roles) > 100) {
            return false;
        }
        $assignments = $body['scope_assignments'] ?? null;
        return $assignments === null || (is_array($assignments) && $this->scopeRequestWithinLimits($assignments));
    }

    /** @param array<mixed,mixed> $assignments */
    private function scopeRequestWithinLimits(array $assignments): bool
    {
        if (count($assignments) > 100) {
            return false;
        }
        $warehouseCount = 0;
        foreach ($assignments as $warehouseIds) {
            if (!is_array($warehouseIds)) {
                return false;
            }
            $warehouseCount += count($warehouseIds);
        }
        return $warehouseCount <= 500;
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    private function safeOldInput(array $body): array
    {
        unset($body['password'], $body['password_confirmation'], $body['_token']);
        return $body;
    }

    /** @param array<string,mixed> $values @param array<string,string> $errors */
    private function renderForm(array $values, array $errors, bool $editing, int $status, ?int $id = null): Response
    {
        return $this->render('admin/users/form', [
            'values' => $values,
            'errors' => $errors,
            'editing' => $editing,
            'userId' => $id,
            'companies' => $this->scopeRepository->activeCompanyOptions(),
            'warehouses' => $this->scopeRepository->activeWarehouseOptions(),
            'roles' => $this->roleRepository->activeOptions(),
            'abilities' => $this->abilities(),
            'canSeePermissions' => $this->can('seguridad.rbac.ver'),
            'canSeeHistory' => $this->can('auditoria.ver'),
        ], $editing ? 'Editar usuario' : 'Crear usuario', $status);
    }

    /** @param array<string,mixed> $data */
    private function render(string $view, array $data, string $title, int $status = 200): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }
        $context = $this->scopeContext->resolveForUser((int) $user['user_id']);
        return Response::html(View::render('layouts/app', [
            'activeNavigation' => 'admin-users',
            'appName' => (string) $this->config->get('app.name', 'SoporteGR ERP'),
            'contentData' => $data,
            'contentView' => $view,
            'context' => $context->toArray(),
            'csrf' => $this->csrf,
            'pageTitle' => $title,
            'stylesheets' => ['/css/modules/admin-users.css'],
            'scripts' => ['/js/modules/admin-users.js', '/js/modules/context-switcher.js'],
            'user' => $user,
        ]), $status);
    }

    private function actorId(): int
    {
        return (int) (($this->auth->user() ?? [])['user_id'] ?? 0);
    }

    private function can(string $permission): bool
    {
        return $this->permissions->allows($this->actorId(), $permission);
    }

    private function wantsJson(Request $request): bool
    {
        return str_contains(strtolower((string) $request->header('accept', '')), 'application/json');
    }

    /** @param list<array<string,mixed>> $grouped @return array<int,list<int>> */
    private function scopeAssignmentsFromGrouped(array $grouped): array
    {
        $assignments = [];
        foreach ($grouped as $company) {
            $companyId = (int) ($company['id'] ?? 0);
            if ($companyId < 1) {
                continue;
            }
            $assignments[$companyId] = [];
            foreach ((array) ($company['warehouses'] ?? []) as $warehouse) {
                $warehouseId = (int) ($warehouse['id'] ?? 0);
                if ($warehouseId > 0) {
                    $assignments[$companyId][] = $warehouseId;
                }
            }
        }
        return $assignments;
    }

    /** @param array<string,string> $params */
    private function idFromParams(array $params): int
    {
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? 0 : (int) $id;
    }

    private function resultMessage(Request $request): ?string
    {
        return match ($request->query()['result'] ?? null) {
            'created' => 'Usuario creado correctamente.',
            'updated' => 'Usuario actualizado correctamente.',
            'activated' => 'Usuario activado correctamente.',
            'deactivated' => 'Usuario desactivado correctamente.',
            'deleted' => 'Usuario desactivado y marcado como eliminado.',
            'roles' => 'Roles actualizados correctamente.',
            'password' => 'Contraseña restablecida correctamente.',
            'scope' => 'Alcance actualizado correctamente.',
            'conflict' => 'No es posible realizar la operación solicitada.',
            'validation' => 'No fue posible restablecer la contraseña.',
            default => null,
        };
    }

    private function notFound(): Response
    {
        return Response::html(View::render('errors/404'), 404);
    }

    /** @param array<string,mixed> $data */
    private function renderRead(string $view, array $data, string $title): Response
    {
        return $this->render($view, $data + [
            'abilities' => $this->abilities(),
            'canSeePermissions' => $this->can('seguridad.rbac.ver'),
            'canSeeHistory' => $this->can('auditoria.ver'),
        ], $title);
    }
}
