<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\WriteConnectionProvider;

final class PriceListRepository
{
    public function __construct(
        private readonly ConnectionProvider $connection,
        private readonly WriteConnectionProvider $writeConnection
    )
    {
    }

    public function beginTransaction(): bool
    {
        $pdo = $this->writeConnection->pdo();

        if ($pdo->inTransaction()) {
            return false;
        }

        $pdo->beginTransaction();

        return true;
    }

    public function commit(bool $ownsTransaction = true): void
    {
        if ($ownsTransaction) {
            $this->writeConnection->pdo()->commit();
        }
    }

    public function rollBack(bool $ownsTransaction = true): void
    {
        if ($ownsTransaction && $this->writeConnection->pdo()->inTransaction()) {
            $this->writeConnection->pdo()->rollBack();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT *
             FROM listas_precios
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findNotDeletedById(int $id): ?array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT *
             FROM listas_precios
             WHERE id = :id
               AND eliminado_en IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findNotDeletedByIdForUpdate(int $id): ?array
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'SELECT *
             FROM listas_precios
             WHERE id = :id
               AND eliminado_en IS NULL
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT *
             FROM listas_precios
             WHERE id = :id
               AND activo = 1
               AND eliminado_en IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDefault(): ?array
    {
        $row = $this->connection->pdo()->query(
            'SELECT *
             FROM listas_precios
             WHERE es_predeterminada = 1
               AND activo = 1
               AND eliminado_en IS NULL
             LIMIT 1'
        )->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActive(): array
    {
        return $this->connection->pdo()->query(
            'SELECT *
             FROM listas_precios
             WHERE activo = 1
               AND eliminado_en IS NULL
             ORDER BY nombre, clave'
        )->fetchAll();
    }

    public function existsClave(string $clave, ?int $excludeId = null): bool
    {
        $sql = 'SELECT COUNT(*)
                FROM listas_precios
                WHERE clave = :clave';
        $params = ['clave' => $clave];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        $statement = $this->connection->pdo()->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn() > 0;
    }

    /**
     * @param array{search: string, status: string, page: int, per_page: int} $filters
     * @return list<array<string, mixed>>
     */
    public function paginate(array $filters): array
    {
        $where = $this->where($filters);
        $statement = $this->connection->pdo()->prepare(
            'SELECT id, clave, nombre, observaciones, incluye_impuestos,
                    es_predeterminada, activo, creado_en, actualizado_en,
                    eliminado_en
             FROM listas_precios
             ' . $where['sql'] . '
             ORDER BY es_predeterminada DESC, activo DESC, nombre, clave
             LIMIT :limit OFFSET :offset'
        );

        foreach ($where['params'] as $name => $value) {
            $statement->bindValue($name, $value);
        }

        $statement->bindValue('limit', $filters['per_page'], \PDO::PARAM_INT);
        $statement->bindValue(
            'offset',
            ($filters['page'] - 1) * $filters['per_page'],
            \PDO::PARAM_INT
        );
        $statement->execute();

        return $statement->fetchAll();
    }

    /**
     * @param array{search: string, status: string, page: int, per_page: int} $filters
     */
    public function count(array $filters): int
    {
        $where = $this->where($filters);
        $statement = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) FROM listas_precios ' . $where['sql']
        );
        $statement->execute($where['params']);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, int|string|null> $data
     */
    public function insert(array $data): int
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'INSERT INTO listas_precios (
                clave,
                nombre,
                observaciones,
                incluye_impuestos,
                es_predeterminada,
                activo,
                creado_por,
                actualizado_por
             ) VALUES (
                :clave,
                :nombre,
                :observaciones,
                :incluye_impuestos,
                :es_predeterminada,
                :activo,
                :creado_por,
                :actualizado_por
             )'
        );
        $statement->execute([
            'clave' => $data['clave'],
            'nombre' => $data['nombre'],
            'observaciones' => $data['observaciones'] ?? null,
            'incluye_impuestos' => $data['incluye_impuestos'] ?? 0,
            'es_predeterminada' => $data['es_predeterminada'] ?? 0,
            'activo' => $data['activo'] ?? 1,
            'creado_por' => $data['creado_por'] ?? null,
            'actualizado_por' => $data['actualizado_por'] ?? null,
        ]);

        return (int) $this->writeConnection->pdo()->lastInsertId();
    }

    /**
     * @param array<string, int|string|null> $data
     */
    public function update(int $id, array $data): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE listas_precios
             SET clave = :clave,
                 nombre = :nombre,
                 observaciones = :observaciones,
                 incluye_impuestos = :incluye_impuestos,
                 es_predeterminada = :es_predeterminada,
                 activo = :activo,
                 actualizado_en = CURRENT_TIMESTAMP,
                 actualizado_por = :actualizado_por
             WHERE id = :id
               AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $id,
            'clave' => $data['clave'],
            'nombre' => $data['nombre'],
            'observaciones' => $data['observaciones'] ?? null,
            'incluye_impuestos' => $data['incluye_impuestos'],
            'es_predeterminada' => $data['es_predeterminada'],
            'activo' => $data['activo'],
            'actualizado_por' => $data['actualizado_por'] ?? null,
        ]);
    }

    public function activate(int $id, int $userId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE listas_precios
             SET activo = 1,
                 actualizado_en = CURRENT_TIMESTAMP,
                 actualizado_por = :actualizado_por
             WHERE id = :id
               AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $id,
            'actualizado_por' => $userId,
        ]);
    }

    public function deactivate(int $id, int $userId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE listas_precios
             SET activo = 0,
                 es_predeterminada = 0,
                 actualizado_en = CURRENT_TIMESTAMP,
                 actualizado_por = :actualizado_por
             WHERE id = :id
               AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $id,
            'actualizado_por' => $userId,
        ]);
    }

    public function clearDefault(int $userId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE listas_precios
             SET es_predeterminada = 0,
                 actualizado_en = CURRENT_TIMESTAMP,
                 actualizado_por = :actualizado_por
             WHERE es_predeterminada = 1
               AND eliminado_en IS NULL'
        );
        $statement->execute(['actualizado_por' => $userId]);
    }

    public function setDefault(int $id, int $userId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE listas_precios
             SET es_predeterminada = 1,
                 actualizado_en = CURRENT_TIMESTAMP,
                 actualizado_por = :actualizado_por
             WHERE id = :id
               AND activo = 1
               AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $id,
            'actualizado_por' => $userId,
        ]);
    }

    public function softDelete(int $id, int $userId): void
    {
        $statement = $this->writeConnection->pdo()->prepare(
            'UPDATE listas_precios
             SET activo = 0,
                 actualizado_en = CURRENT_TIMESTAMP,
                 actualizado_por = :actualizado_por,
                 eliminado_en = CURRENT_TIMESTAMP,
                 eliminado_por = :eliminado_por
             WHERE id = :id
               AND eliminado_en IS NULL'
        );
        $statement->execute([
            'id' => $id,
            'actualizado_por' => $userId,
            'eliminado_por' => $userId,
        ]);
    }

    /**
     * @param array{search: string, status: string, page: int, per_page: int} $filters
     * @return array{sql: string, params: array<string, string>}
     */
    private function where(array $filters): array
    {
        $conditions = ['eliminado_en IS NULL'];
        $params = [];

        if ($filters['search'] !== '') {
            $conditions[] = '(clave LIKE :search_clave OR nombre LIKE :search_nombre)';
            $params['search_clave'] = '%' . $filters['search'] . '%';
            $params['search_nombre'] = '%' . $filters['search'] . '%';
        }

        if ($filters['status'] === 'active') {
            $conditions[] = 'activo = 1';
        } elseif ($filters['status'] === 'inactive') {
            $conditions[] = 'activo = 0';
        }

        return [
            'sql' => 'WHERE ' . implode(' AND ', $conditions),
            'params' => $params,
        ];
    }
}
