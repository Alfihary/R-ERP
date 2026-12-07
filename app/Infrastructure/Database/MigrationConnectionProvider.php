<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;

/**
 * Dedicated connection provider for schema migration tooling only.
 */
final class MigrationConnectionProvider
{
    private ?PDO $pdo = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $common = is_array($this->config['common'] ?? null)
                ? $this->config['common']
                : $this->config;
            $migration = is_array($this->config['migration'] ?? null)
                ? $this->config['migration']
                : [];
            $user = trim((string) ($migration['user'] ?? ''));
            $password = (string) ($migration['password'] ?? '');

            if ($user === '' || $password === '') {
                throw new \RuntimeException(
                    'Migration database credentials are not configured.'
                );
            }

            $this->pdo = Connection::create([
                'host' => $common['host'] ?? '',
                'port' => $common['port'] ?? 0,
                'name' => $common['database'] ?? ($common['name'] ?? ''),
                'username' => $user,
                'password' => $password,
                'charset' => $common['charset'] ?? '',
            ]);
        }

        return $this->pdo;
    }

    public function configuredUser(): string
    {
        $migration = is_array($this->config['migration'] ?? null)
            ? $this->config['migration']
            : [];

        return trim((string) ($migration['user'] ?? ''));
    }
}
