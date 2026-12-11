<?php

declare(strict_types=1);

namespace App\Domain\Users;

use App\Domain\Security\PermissionService;
use App\Infrastructure\Repositories\AuditQueryRepository;
use App\Infrastructure\Repositories\RoleRepository;
use App\Infrastructure\Repositories\ScopeRepository;
use App\Infrastructure\Repositories\UserRepository;

final class UserReadService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly ScopeRepository $scope,
        private readonly PermissionService $permissions,
        private readonly AuditQueryRepository $audit
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(int $userId, array $historyFilters = [], bool $includeHistory = false): ?array
    {
        $user = $this->users->findAdminById($userId);
        if ($user === null) {
            return null;
        }

        $status = $this->lifecycleStatus($user);
        $fullName = $this->fullName($user);
        $detail = [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'email' => (string) $user['email'],
            'full_name' => $fullName !== '' ? $fullName : null,
            'created_at' => $user['creado_en'] ?? null,
            'security_updated_at' => null,
            'status' => $status,
            'activo' => (int) $user['activo'] === 1,
            'eliminado_en' => $user['eliminado_en'],
            'ultimo_acceso_en' => $user['ultimo_acceso_en'],
            'roles' => $this->roles->activeRoleDetailsForUser($userId),
            'effective_permissions' => $status === 'DELETED'
                ? []
                : $this->permissions->effectivePermissionsForUser($userId),
            'companies' => $this->scope->groupedScopeForAdmin($userId),
        ];

        if ($includeHistory) {
            $history = $this->audit->historyForUser($userId, $historyFilters);
            $recent = $this->audit->historyForUser($userId, ['page' => 1, 'per_page' => 5]);
            $detail['history'] = $history;
            $detail['recent_activity'] = $recent['rows'];
        }

        return $detail;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,per_page:int,filters:array<string,mixed>}
     */
    public function list(array $filters = []): array
    {
        return $this->users->paginateAdmin($filters);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>|null
     */
    public function history(int $userId, array $filters = []): ?array
    {
        if ($this->users->findAdminById($userId) === null) {
            return null;
        }

        return $this->audit->historyForUser($userId, $filters);
    }

    /** @param array<string, mixed> $user */
    private function lifecycleStatus(array $user): string
    {
        if (($user['eliminado_en'] ?? null) !== null) {
            return 'DELETED';
        }

        return (int) ($user['activo'] ?? 0) === 1 ? 'ACTIVE' : 'INACTIVE';
    }

    /** @param array<string,mixed> $user */
    private function fullName(array $user): string
    {
        $parts = [
            $user['primer_nombre'] ?? null,
            $user['segundo_nombre'] ?? null,
            $user['apellido_paterno'] ?? null,
            $user['apellido_materno'] ?? null,
        ];

        return trim(implode(' ', array_values(array_filter(
            array_map(static fn (mixed $value): string => trim((string) $value), $parts),
            static fn (string $value): bool => $value !== ''
        ))));
    }
}
