<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$auth = $read('app/Domain/Auth/AuthService.php');
$user = $read('app/Infrastructure/Repositories/UserRepository.php');
$profile = $read('app/Domain/Profile/ProfileService.php');
$profileRepository = $read('app/Infrastructure/Repositories/ProfileRepository.php');
$tokens = $read('app/Infrastructure/Repositories/CredentialTokenRepository.php');
$audit = $read('app/Domain/Audit/AuditService.php');
$middleware = $read('app/Http/Middlewares/AuthMiddleware.php');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($auth, "security_stamp"), 'Login session security stamp is missing.');
$assert(str_contains($auth, 'findSessionSecurityStamp'), 'Session security stamp revalidation is missing.');
$assert(str_contains($auth, 'session->invalidate'), 'Invalid session must be destroyed.');
$assert(str_contains($auth, 'session->regenerate'), 'Security session rotation is missing.');
$assert(str_contains($user, 'actualizado_en'), 'Existing user timestamp must be used as security stamp.');
$assert(str_contains($user, 'DATE_ADD(actualizado_en, INTERVAL 1 SECOND)'), 'Security stamp must be monotonic.');
$assert(str_contains($profile, 'password_cambiada'), 'Own password audit event is missing.');
$assert(str_contains($profile, 'revokeActiveTokens'), 'Own password token revocation is missing.');
$assert(str_contains($profile, 'entre 12 y 255'), 'Password length policy is not hardened.');
$assert(str_contains($profileRepository, 'DATE_ADD(actualizado_en, INTERVAL 1 SECOND)'), 'Profile password update must bump security stamp.');
$assert(str_contains($tokens, 'UPDATE credencial_tokens'), 'Token revocation path is missing.');
$assert(str_contains($audit, 'password'), 'Audit sanitizer must inspect password-sensitive keys.');
$assert(str_contains($middleware, '$this->auth->check()'), 'Auth middleware must centralize session validation.');
$assert(!str_contains($auth, "'security_stamp' => (string) \$user['password_hash']"), 'Auth session must not store password hashes.');
$assert(!str_contains($profile, "'password_actual' =>"), 'Password secrets must not enter audit metadata.');
$assert(!str_contains($profile, "'password_nueva' =>"), 'New password must not enter audit metadata.');
$assert(!str_contains($profile, "'password_confirmation' =>"), 'Password confirmation must not enter audit metadata.');

echo "USERS_1F_PASSWORD_SESSION_HARDENING_DB_FREE_PASS\n";
