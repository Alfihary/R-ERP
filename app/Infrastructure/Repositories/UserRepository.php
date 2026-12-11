<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\WriteConnectionProvider;

final class UserRepository
{
    private readonly ConnectionProvider|WriteConnectionProvider $writeConnection;

    public function __construct(
        private readonly ConnectionProvider $connection,
        ?WriteConnectionProvider $writeConnection = null
    ) {
        $this->writeConnection = $writeConnection ?? $connection;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForAuthentication(string $login): ?array
    {
        $statement = $this->connection->pdo()->prepare(
            <<<'SQL'
            SELECT id, username, email, password_hash, activo, eliminado_en,
                   actualizado_en
            FROM usuarios
            WHERE username = :username OR email = :email
            LIMIT 1
            SQL
        );
        $statement->execute([
            'username' => $login,
            'email' => $login,
        ]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        return $this->findByField('username', $username);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        return $this->findByField('email', $email);
    }

    public function count(): int
    {
        return (int) $this->connection->pdo()
            ->query('SELECT COUNT(*) FROM usuarios')
            ->fetchColumn();
    }

    /**
     * @param array{q?:string,status?:string,company_id?:int,warehouse_id?:int,role_id?:int,page?:int,per_page?:int} $filters
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,per_page:int,filters:array<string,mixed>}
     */
    public function paginateAdmin(array $filters): array
    {
        [$where, $parameters] = $this->adminConditions($filters, 'u_page', 'p_page', 'ue_page', 'ua_page', 'ur_page');
        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $offset = ($page - 1) * $perPage;

        $statement = $this->connection->pdo()->prepare(
            'SELECT u.id, u.username, u.email, u.activo, u.eliminado_en,
                    u.ultimo_acceso_en,
                    p.primer_nombre, p.segundo_nombre,
                    p.apellido_paterno, p.apellido_materno,
                    GROUP_CONCAT(DISTINCT e.nombre ORDER BY e.nombre SEPARATOR ", ") AS empresa_nombre,
                    GROUP_CONCAT(DISTINCT a.nombre ORDER BY a.nombre SEPARATOR ", ") AS almacen_nombre,
                    GROUP_CONCAT(DISTINCT r.nombre ORDER BY r.nombre SEPARATOR " | ") AS roles
             FROM usuarios u
             INNER JOIN (
                 SELECT DISTINCT u_page.id, u_page.username
                 FROM usuarios u_page
                 LEFT JOIN perfiles_usuario p_page ON p_page.usuario_id = u_page.id
                 LEFT JOIN usuario_empresas ue_page ON ue_page.usuario_id = u_page.id
                    AND ue_page.activo = 1 AND ue_page.eliminado_en IS NULL
                 LEFT JOIN usuario_almacenes ua_page ON ua_page.usuario_id = u_page.id
                    AND ua_page.activo = 1 AND ua_page.eliminado_en IS NULL
                 LEFT JOIN usuario_roles ur_page ON ur_page.usuario_id = u_page.id
                    AND ur_page.activo = 1 AND ur_page.eliminado_en IS NULL
                 WHERE ' . $where . '
                 ORDER BY u_page.username, u_page.id
                 LIMIT ' . $perPage . ' OFFSET ' . $offset . '
             ) page_users ON page_users.id = u.id
             LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id
             LEFT JOIN usuario_empresas ue ON ue.usuario_id = u.id
                AND ue.activo = 1 AND ue.eliminado_en IS NULL
             LEFT JOIN empresas e ON e.id = ue.empresa_id
                AND e.activo = 1 AND e.eliminado_en IS NULL
             LEFT JOIN usuario_almacenes ua ON ua.usuario_id = u.id
                AND ua.activo = 1 AND ua.eliminado_en IS NULL
             LEFT JOIN almacenes a ON a.id = ua.almacen_id
                AND a.empresa_id = ua.empresa_id
                AND a.activo = 1 AND a.eliminado_en IS NULL
             LEFT JOIN usuario_roles ur ON ur.usuario_id = u.id
                AND ur.activo = 1 AND ur.eliminado_en IS NULL
             LEFT JOIN roles r ON r.id = ur.rol_id
                AND r.activo = 1 AND r.eliminado_en IS NULL
             GROUP BY u.id, u.username, u.email, u.activo, u.eliminado_en,
                      u.ultimo_acceso_en, p.primer_nombre, p.segundo_nombre,
                      p.apellido_paterno, p.apellido_materno
             ORDER BY u.username, u.id'
        );
        $statement->execute($parameters);

        $count = $this->connection->pdo()->prepare(
            'SELECT COUNT(DISTINCT u.id)
             FROM usuarios u
             LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id
             LEFT JOIN usuario_empresas ue ON ue.usuario_id = u.id
                AND ue.activo = 1 AND ue.eliminado_en IS NULL
             LEFT JOIN usuario_almacenes ua ON ua.usuario_id = u.id
                AND ua.activo = 1 AND ua.eliminado_en IS NULL
             LEFT JOIN usuario_roles ur ON ur.usuario_id = u.id
                AND ur.activo = 1 AND ur.eliminado_en IS NULL
             WHERE ' . $where
        );
        $count->execute($parameters);

        return [
            'rows' => $statement->fetchAll(),
            'total' => (int) $count->fetchColumn(),
            'page' => $page,
            'per_page' => $perPage,
            'filters' => [
                'q' => (string) ($filters['q'] ?? ''),
                'status' => (string) ($filters['status'] ?? 'all'),
                'company_id' => (int) ($filters['company_id'] ?? 0),
                'warehouse_id' => (int) ($filters['warehouse_id'] ?? 0),
                'role_id' => (int) ($filters['role_id'] ?? 0),
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    public function findAdminById(int $userId): ?array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT u.id, u.username, u.email, u.activo, u.eliminado_en,
                    u.creado_en, u.ultimo_acceso_en, p.primer_nombre, p.segundo_nombre,
                    p.apellido_paterno, p.apellido_materno,
                    ue.empresa_id, ua.almacen_id
             FROM usuarios u
             LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id
             LEFT JOIN usuario_empresas ue ON ue.usuario_id = u.id
                AND ue.activo = 1 AND ue.eliminado_en IS NULL
             LEFT JOIN usuario_almacenes ua ON ua.usuario_id = u.id
                AND ua.activo = 1 AND ua.eliminado_en IS NULL
             WHERE u.id = :id LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function adminConditions(
        array $filters,
        string $userAlias = 'u',
        string $profileAlias = 'p',
        string $companyAlias = 'ue',
        string $warehouseAlias = 'ua',
        string $roleAlias = 'ur'
    ): array
    {
        $where = ['1=1'];
        $parameters = [];
        // Normal administrative listing includes ACTIVE and INACTIVE users;
        // DELETED remains an explicit filter only.
        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $where[] = $userAlias . '.activo = 1 AND ' . $userAlias . '.eliminado_en IS NULL';
        } elseif ($status === 'inactive') {
            $where[] = $userAlias . '.activo = 0 AND ' . $userAlias . '.eliminado_en IS NULL';
        } elseif ($status === 'deleted') {
            $where[] = $userAlias . '.eliminado_en IS NOT NULL';
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(' . $userAlias . '.username LIKE :q_username OR ' . $userAlias . '.email LIKE :q_email OR '
                . 'CONCAT_WS(\' \', ' . $profileAlias . '.primer_nombre, ' . $profileAlias . '.segundo_nombre, '
                . $profileAlias . '.apellido_paterno, ' . $profileAlias . '.apellido_materno) LIKE :q_profile)';
            $search = '%' . $q . '%';
            $parameters['q_username'] = $search;
            $parameters['q_email'] = $search;
            $parameters['q_profile'] = $search;
        }
        foreach ([
            'company_id' => $companyAlias . '.empresa_id',
            'warehouse_id' => $warehouseAlias . '.almacen_id',
            'role_id' => $roleAlias . '.rol_id',
        ] as $key => $column) {
            $value = filter_var($filters[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value !== false) {
                $where[] = $column . ' = :' . $key;
                $parameters[$key] = (int) $value;
            }
        }
        return [implode(' AND ', $where), $parameters];
    }

    public function create(string $username, string $email, string $passwordHash): int
    {
        $statement = $this->writeConnection->pdo()->prepare(
            <<<'SQL'
            INSERT INTO usuarios (username, email, password_hash, activo)
            VALUES (:username, :email, :password_hash, 1)
            SQL
        );
        $statement->execute([
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
        ]);

        return (int) $this->writeConnection->pdo()->lastInsertId();
    }

    public function updatePasswordHash(int $userId, string $passwordHash): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            <<<'SQL'
            UPDATE usuarios
            SET password_hash = :password_hash,
                actualizado_en = actualizado_en,
                actualizado_por = :actualizado_por
            WHERE id = :id
            SQL
        );
        $statement->execute([
            'id' => $userId,
            'password_hash' => $passwordHash,
            'actualizado_por' => $userId,
        ]);
    }

    public function findSessionSecurityStamp(int $userId): ?array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT id, username, email, activo, eliminado_en, actualizado_en
             FROM usuarios WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();
        return $user === false ? null : $user;
    }

    /** @return array<string, mixed>|null */
    public function findByIdForUpdate(int $userId): ?array
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'SELECT id, username, email, password_hash, activo, ultimo_acceso_en,
                    actualizado_en, eliminado_en
             FROM usuarios WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function existsUsername(string $username, ?int $exceptUserId = null): bool
    {
        return $this->exists('username', $username, $exceptUserId);
    }

    public function existsEmail(string $email, ?int $exceptUserId = null): bool
    {
        return $this->exists('email', $email, $exceptUserId);
    }

    /** @param array{username:string,email:string,password_hash:string,activo:int,creado_por:int,actualizado_por:int} $data */
    public function insertAdmin(array $data): int
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'INSERT INTO usuarios (username, email, password_hash, activo, creado_por, actualizado_por)
             VALUES (:username, :email, :password_hash, :activo, :creado_por, :actualizado_por)'
        );
        $statement->execute($data);

        return (int) $this->writeConnection->pdo()->lastInsertId();
    }

    /** @param array{username:string,email:string,actualizado_por:int} $data */
    public function updateAdmin(int $userId, array $data): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE usuarios SET username = :username, email = :email,
                    actualizado_por = :actualizado_por
             WHERE id = :id AND eliminado_en IS NULL'
        );
        $statement->execute($data + ['id' => $userId]);
    }

    public function setActive(int $userId, bool $active, int $actorId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE usuarios SET activo = :activo,
                    actualizado_en = CASE WHEN actualizado_en >= CURRENT_TIMESTAMP
                        THEN DATE_ADD(actualizado_en, INTERVAL 1 SECOND)
                        ELSE CURRENT_TIMESTAMP END,
                    actualizado_por = :actor_id
             WHERE id = :id AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $userId,
            'activo' => $active ? 1 : 0,
            'actor_id' => $actorId,
        ]);
    }

    public function softDelete(int $userId, int $actorId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE usuarios SET activo = 0,
                    actualizado_en = CASE WHEN actualizado_en >= CURRENT_TIMESTAMP
                        THEN DATE_ADD(actualizado_en, INTERVAL 1 SECOND)
                        ELSE CURRENT_TIMESTAMP END,
                    eliminado_en = CURRENT_TIMESTAMP,
                    eliminado_por = :actor_deleted, actualizado_por = :actor_updated
             WHERE id = :id AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $userId,
            'actor_deleted' => $actorId,
            'actor_updated' => $actorId,
        ]);
    }

    public function updateAdminPassword(int $userId, string $hash, int $actorId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE usuarios SET password_hash = :hash,
                    actualizado_en = CASE WHEN actualizado_en >= CURRENT_TIMESTAMP
                        THEN DATE_ADD(actualizado_en, INTERVAL 1 SECOND)
                        ELSE CURRENT_TIMESTAMP END,
                    actualizado_por = :actor_id
             WHERE id = :id AND eliminado_en IS NULL'
        );
        $statement->execute(['id' => $userId, 'hash' => $hash, 'actor_id' => $actorId]);
    }

    /** @return list<array{id:int,username:string,email:string,activo:int,eliminado_en:string|null}> */
    public function usableAdminsForUpdate(int $adminRoleId): array
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'SELECT u.id, u.username, u.email, u.activo, u.eliminado_en
             FROM usuarios u
             INNER JOIN usuario_roles ur ON ur.usuario_id = u.id
                AND ur.rol_id = :rol_id AND ur.activo = 1 AND ur.eliminado_en IS NULL
             WHERE u.activo = 1 AND u.eliminado_en IS NULL
             ORDER BY u.id FOR UPDATE'
        );
        $statement->execute(['rol_id' => $adminRoleId]);

        return $statement->fetchAll();
    }

    /** @param callable(): mixed $operation */
    public function transactional(callable $operation): mixed
    {
        $pdo = $this->writeConnection->pdo();
        $owns = !$pdo->inTransaction();
        if ($owns) {
            $pdo->beginTransaction();
        }
        try {
            $result = $operation();
            if ($owns) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $exception) {
            if ($owns && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function existsUsernameForWrite(string $username, ?int $exceptUserId = null): bool
    {
        return $this->existsOnProvider($this->writeConnection, 'username', $username, $exceptUserId);
    }

    public function existsEmailForWrite(string $email, ?int $exceptUserId = null): bool
    {
        return $this->existsOnProvider($this->writeConnection, 'email', $email, $exceptUserId);
    }

    private function exists(string $field, string $value, ?int $exceptUserId): bool
    {
        return $this->existsOnProvider($this->connection, $field, $value, $exceptUserId);
    }

    private function existsOnProvider(
        ConnectionProvider|WriteConnectionProvider $provider,
        string $field,
        string $value,
        ?int $exceptUserId
    ): bool
    {
        if (!in_array($field, ['username', 'email'], true)) {
            throw new \InvalidArgumentException('Unsupported user uniqueness field.');
        }
        $sql = 'SELECT COUNT(*) FROM usuarios WHERE ' . $field . ' = :value';
        $parameters = ['value' => $value];
        if ($exceptUserId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $exceptUserId;
        }
        $statement = $provider->pdo()->prepare($sql);
        $statement->execute($parameters);
        return (int) $statement->fetchColumn() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByField(string $field, string $value): ?array
    {
        if (!in_array($field, ['username', 'email'], true)) {
            throw new \InvalidArgumentException('Unsupported user lookup field.');
        }

        $statement = $this->connection->pdo()->prepare(
            'SELECT id, username, email, activo, eliminado_en
             FROM usuarios
             WHERE ' . $field . ' = :value
             LIMIT 1'
        );
        $statement->execute(['value' => $value]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }
}
