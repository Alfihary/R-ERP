<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use App\Core\Session;
use App\Domain\Audit\AuditRecorderInterface;
use App\Infrastructure\Repositories\UserRepository;

final class AuthService
{
    private const SESSION_KEY = 'auth_user';
    private const DUMMY_PASSWORD_HASH = '$2y$10$i2V1QJcC1dAguHOg1mdK1e0wMd6VGit2Z15ooGE7a5ZmzP02OS7Ue';

    public function __construct(
        private readonly UserRepository $users,
        private readonly Session $session,
        private readonly ?AuditRecorderInterface $audit = null
    ) {
    }

    public function attempt(string $login, string $password): bool
    {
        $normalizedLogin = strtolower(trim($login));
        $user = $normalizedLogin === ''
            ? null
            : $this->users->findForAuthentication($normalizedLogin);
        $eligible = $user !== null
            && (int) $user['activo'] === 1
            && $user['eliminado_en'] === null;
        $hash = $eligible
            ? (string) $user['password_hash']
            : self::DUMMY_PASSWORD_HASH;

        if ($password === '' || !password_verify($password, $hash) || !$eligible) {
            $this->audit?->record('auth.login.fallido', null, [
                'entidad' => 'usuarios',
                'resultado' => 'failed',
            ]);
            return false;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash(
                (int) $user['id'],
                password_hash($password, PASSWORD_DEFAULT)
            );
        }

        $this->session->regenerate();
        $this->session->put(self::SESSION_KEY, [
            'user_id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'email' => (string) $user['email'],
            'security_stamp' => (string) $user['actualizado_en'],
        ]);

        $this->audit?->record('auth.login.exitoso', (int) $user['id'], [
            'entidad' => 'usuarios',
            'entidad_id' => (string) $user['id'],
            'resultado' => 'ok',
        ]);

        return true;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array{user_id: int, username: string, email: string}|null
     */
    public function user(): ?array
    {
        $user = $this->session->get(self::SESSION_KEY);

        if (!is_array($user)
            || !isset($user['user_id'], $user['username'], $user['email'])
            || !is_int($user['user_id'])
            || !is_string($user['username'])
            || !is_string($user['email'])
        ) {
            return null;
        }

        $current = $this->users->findSessionSecurityStamp($user['user_id']);
        if ($current === null
            || (int) $current['activo'] !== 1
            || $current['eliminado_en'] !== null
            || !isset($user['security_stamp'])
            || (string) $user['security_stamp'] !== (string) $current['actualizado_en']
        ) {
            $this->session->invalidate();
            return null;
        }

        return [
            'user_id' => $user['user_id'],
            'username' => (string) $current['username'],
            'email' => (string) $current['email'],
        ];
    }

    public function refreshCurrentSessionSecurityStamp(int $userId): void
    {
        $user = $this->users->findSessionSecurityStamp($userId);
        if ($user === null || (int) $user['activo'] !== 1 || $user['eliminado_en'] !== null) {
            $this->session->invalidate();
            return;
        }
        $current = $this->session->get(self::SESSION_KEY);
        if (!is_array($current) || (int) ($current['user_id'] ?? 0) !== $userId) {
            return;
        }
        $this->session->regenerate();
        $this->session->put(self::SESSION_KEY, [
            'user_id' => $userId,
            'username' => (string) $user['username'],
            'email' => (string) $user['email'],
            'security_stamp' => (string) $user['actualizado_en'],
        ]);
    }

    public function logout(): void
    {
        $this->session->invalidate();
    }
}
