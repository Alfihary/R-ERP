<?php

declare(strict_types=1);

use App\Core\Session;
use App\Domain\Audit\AuditService;
use App\Domain\Auth\AuthService;
use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\DatabaseTest;
use App\Infrastructure\Database\WriteConnectionProvider;
use App\Infrastructure\Repositories\AuditRepository;
use App\Infrastructure\Repositories\UserRepository;

return new class implements DatabaseTest {
    public function run(\PDO $pdo, string $expectedDatabase): array
    {
        if ((string) $pdo->query('SELECT DATABASE()')->fetchColumn() !== $expectedDatabase) {
            throw new RuntimeException('Unexpected active database.');
        }

        foreach (['usuarios', 'auditoria_eventos'] as $table) {
            if (!$this->tableExists($pdo, $table)) {
                throw new RuntimeException('AUTH-REGRESSION-1 requires table: ' . $table);
            }
        }

        $write = $GLOBALS['auth_regression_write_connection'] ?? null;
        $read = $GLOBALS['auth_regression_read_connection'] ?? null;
        if (!$write instanceof WriteConnectionProvider || !$read instanceof ConnectionProvider) {
            throw new RuntimeException('AUTH-REGRESSION-1 provider contract is unavailable.');
        }

        $writePdo = $write->pdo();
        $pdoProperty = new ReflectionProperty(ConnectionProvider::class, 'pdo');
        $pdoProperty->setValue($read, $writePdo);

        $prefix = 'qa_auth_' . bin2hex(random_bytes(6));
        $password = bin2hex(random_bytes(24));
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $email = $prefix . '@example.test';
        $inactiveEmail = $prefix . '.inactive@example.test';
        $deletedEmail = $prefix . '.deleted@example.test';
        $before = $this->fixtureCount($writePdo, $prefix);
        $writePdo->beginTransaction();

        try {
            $usernameId = $this->insertUser($writePdo, $prefix, $email, $hash, 1, null);
            $inactiveId = $this->insertUser($writePdo, $prefix . '_inactive', $inactiveEmail, $hash, 0, null);
            $deletedId = $this->insertUser($writePdo, $prefix . '_deleted', $deletedEmail, $hash, 1, date('Y-m-d H:i:s'));

            $users = new UserRepository($read, $write);
            $audit = new AuditService(new AuditRepository($read, $write));

            $usernameSession = $this->newSession($prefix . 'u');
            $usernameAuth = new AuthService($users, $usernameSession, $audit);
            $initialSessionId = session_id();
            $validUsername = $usernameAuth->attempt($prefix, $password);
            $rotatedSessionId = session_id();
            $sessionUser = $usernameSession->get('auth_user');
            $usernameCheck = $usernameAuth->check();
            $sessionUserSafe = is_array($sessionUser)
                && !array_key_exists('password_hash', $sessionUser)
                && !array_key_exists('password', $sessionUser);
            $usernameAuth->logout();

            $emailAuth = $this->authFor($prefix . 'e', $users, $audit);
            $validEmail = $emailAuth['auth']->attempt($email, $password);
            $emailAuth['auth']->logout();

            $invalid = $this->attempt($prefix . 'i', $users, $audit, $prefix, 'wrong-' . $password);
            $unknown = $this->attempt($prefix . 'x', $users, $audit, $prefix . '_unknown', $password);
            $inactive = $this->attempt($prefix . 'n', $users, $audit, $prefix . '_inactive', $password);
            $deleted = $this->attempt($prefix . 'd', $users, $audit, $prefix . '_deleted', $password);

            $stampSession = $this->newSession($prefix . 's');
            $stampAuth = new AuthService($users, $stampSession, $audit);
            $stampAuth->attempt($prefix, $password);
            $stampStatement = $writePdo->prepare('UPDATE usuarios SET actualizado_en = DATE_ADD(actualizado_en, INTERVAL 1 SECOND) WHERE id = :id');
            $stampStatement->execute(['id' => $usernameId]);
            $stampInvalidated = !$stampAuth->check();

            $logoutAuth = $this->authFor($prefix . 'l', $users, $audit);
            $logoutAuth['auth']->attempt($prefix, $password);
            $logoutAuth['auth']->logout();
            $logoutPass = !$this->sessionActive();

            $auditCount = (int) $writePdo->query(
                "SELECT COUNT(*) FROM auditoria_eventos WHERE accion IN ('auth.login.exitoso', 'auth.login.fallido')"
            )->fetchColumn();

            $this->closeSessionIfActive();
            $writePdo->rollBack();
            $after = $this->fixtureCount($writePdo, $prefix);

            return [
                'fixture_prefix' => 'redacted',
                'username_login' => $validUsername && $usernameCheck,
                'email_login' => $validEmail,
                'valid_password' => $validUsername,
                'invalid_password' => !$invalid,
                'unknown_user' => !$unknown,
                'inactive_user' => !$inactive,
                'deleted_user' => !$deleted,
                'password_hash_check' => $validUsername && !$sessionUserSafe ? false : true,
                'session_created' => is_array($sessionUser),
                'session_regenerated' => $initialSessionId !== $rotatedSessionId,
                'security_stamp_invalidates_session' => $stampInvalidated,
                'logout' => $logoutPass,
                'audit_events_observed' => $auditCount > 0,
                'persistent_fixture_count_before' => $before,
                'persistent_fixture_count_after' => $after,
                'cleanup' => 'transaction_rolled_back',
            ];
        } catch (Throwable $exception) {
            $this->closeSessionIfActive();
            if ($writePdo->inTransaction()) {
                $writePdo->rollBack();
            }
            throw $exception;
        }
    }

    private function insertUser(\PDO $pdo, string $username, string $email, string $hash, int $active, ?string $deleted): int
    {
        $statement = $pdo->prepare(
            'INSERT INTO usuarios (username, email, password_hash, activo, eliminado_en)
             VALUES (:username, :email, :password_hash, :activo, :eliminado_en)'
        );
        $statement->execute([
            'username' => $username,
            'email' => $email,
            'password_hash' => $hash,
            'activo' => $active,
            'eliminado_en' => $deleted,
        ]);
        return (int) $pdo->lastInsertId();
    }

    private function attempt(string $sessionName, UserRepository $users, AuditService $audit, string $login, string $password): bool
    {
        $auth = $this->authFor($sessionName, $users, $audit);
        $result = $auth['auth']->attempt($login, $password);
        $auth['auth']->logout();
        return $result;
    }

    /** @return array{auth:AuthService,session:Session} */
    private function authFor(string $name, UserRepository $users, AuditService $audit): array
    {
        $session = $this->newSession($name);
        return ['auth' => new AuthService($users, $session, $audit), 'session' => $session];
    }

    private function newSession(string $name): Session
    {
        $this->closeSessionIfActive();
        ini_set('session.use_cookies', '0');
        $session = new Session(['name' => substr($name, 0, 64), 'same_site' => 'Lax', 'secure' => false]);
        $session->start();
        return $session;
    }

    private function closeSessionIfActive(): void
    {
        if ($this->sessionActive()) {
            $_SESSION = [];
            session_destroy();
        }
    }

    private function sessionActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    private function tableExists(\PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
        );
        $statement->execute(['table_name' => $table]);
        return (int) $statement->fetchColumn() === 1;
    }

    private function fixtureCount(\PDO $pdo, string $prefix): int
    {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE username LIKE :prefix OR email LIKE :email_prefix');
        $statement->execute(['prefix' => $prefix . '%', 'email_prefix' => $prefix . '%']);
        return (int) $statement->fetchColumn();
    }
};
