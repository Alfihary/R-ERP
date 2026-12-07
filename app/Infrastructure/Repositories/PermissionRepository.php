<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Infrastructure\Database\ConnectionProvider;

final class PermissionRepository
{
    public function __construct(private readonly ConnectionProvider $connection)
    {
    }

    public function userHasPermission(int $userId, string $permissionCode): bool
    {
        $statement = $this->connection->pdo()->prepare(
            <<<'SQL'
            SELECT EXISTS (
                SELECT 1
                FROM usuarios u
                INNER JOIN usuario_roles ur
                    ON ur.usuario_id = u.id
                   AND ur.activo = 1
                   AND ur.eliminado_en IS NULL
                INNER JOIN roles r
                    ON r.id = ur.rol_id
                   AND r.activo = 1
                   AND r.eliminado_en IS NULL
                INNER JOIN rol_permisos rp
                    ON rp.rol_id = r.id
                   AND rp.activo = 1
                   AND rp.eliminado_en IS NULL
                INNER JOIN permisos p
                    ON p.id = rp.permiso_id
                   AND p.activo = 1
                   AND p.eliminado_en IS NULL
                WHERE u.id = :usuario_id
                  AND u.activo = 1
                  AND u.eliminado_en IS NULL
                  AND p.codigo = :permiso_codigo
            )
            SQL
        );
        $statement->execute([
            'usuario_id' => $userId,
            'permiso_codigo' => $permissionCode,
        ]);

        return (int) $statement->fetchColumn() === 1;
    }

    /**
     * @return list<array{
     *     code: string,
     *     module: string,
     *     name: string,
     *     description: string|null,
     *     granting_roles: list<array{id: int, code: string, name: string}>
     * }>
     */
    public function effectivePermissionsForUser(int $userId): array
    {
        $statement = $this->connection->pdo()->prepare(
            <<<'SQL'
            SELECT
                p.id AS permission_id,
                p.codigo AS permission_code,
                p.modulo AS permission_module,
                p.nombre AS permission_name,
                p.descripcion AS permission_description,
                r.id AS role_id,
                r.codigo AS role_code,
                r.nombre AS role_name
            FROM usuarios u
            INNER JOIN usuario_roles ur
                ON ur.usuario_id = u.id
               AND ur.activo = 1
               AND ur.eliminado_en IS NULL
            INNER JOIN roles r
                ON r.id = ur.rol_id
               AND r.activo = 1
               AND r.eliminado_en IS NULL
            INNER JOIN rol_permisos rp
                ON rp.rol_id = r.id
               AND rp.activo = 1
               AND rp.eliminado_en IS NULL
            INNER JOIN permisos p
                ON p.id = rp.permiso_id
               AND p.activo = 1
               AND p.eliminado_en IS NULL
            WHERE u.id = :usuario_id
              AND u.activo = 1
              AND u.eliminado_en IS NULL
            ORDER BY p.modulo, p.codigo, p.id, r.codigo, r.id
            SQL
        );
        $statement->execute(['usuario_id' => $userId]);

        $permissions = [];

        foreach ($statement->fetchAll() as $row) {
            $permissionId = (int) $row['permission_id'];
            if (!isset($permissions[$permissionId])) {
                $permissions[$permissionId] = [
                    'code' => (string) $row['permission_code'],
                    'module' => (string) $row['permission_module'],
                    'name' => (string) $row['permission_name'],
                    'description' => $row['permission_description'] === null
                        ? null
                        : (string) $row['permission_description'],
                    'granting_roles' => [],
                ];
            }

            $roleId = (int) $row['role_id'];
            $permissions[$permissionId]['granting_roles'][$roleId] = [
                'id' => $roleId,
                'code' => (string) $row['role_code'],
                'name' => (string) $row['role_name'],
            ];
        }

        return array_map(
            static function (array $permission): array {
                $permission['granting_roles'] = array_values($permission['granting_roles']);
                return $permission;
            },
            array_values($permissions)
        );
    }
}
