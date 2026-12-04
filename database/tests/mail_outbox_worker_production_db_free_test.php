<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__, 2));
require_once BASE_PATH . '/bootstrap/autoload.php';
require_once BASE_PATH . '/app/Domain/Mail/ProductionMailOutboxWorker.php';

use App\Domain\Mail\ProductionMailOutboxWorker;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$source = (string) file_get_contents(BASE_PATH . '/bin/mail-outbox-worker.php');
$workerSource = (string) file_get_contents(BASE_PATH . '/app/Domain/Mail/ProductionMailOutboxWorker.php');
$qaSource = (string) file_get_contents(BASE_PATH . '/database/tickets-productos-partidas-estados-correo-procesador.php');
$routes = (string) file_get_contents(BASE_PATH . '/routes/web.php');

$assert(str_contains($source, "PHP_SAPI !== 'cli'"), 'CLI_ONLY_GUARD_MISSING');
$assert(str_contains($source, "Env::get('APP_ENV', '')"), 'ENV_GUARD_MUST_RUN_BEFORE_DB');
$assert(str_contains($source, "\$environment !== 'production'"), 'PRODUCTION_ENV_GUARD_MISSING');
$assert(
    strpos($source, "\$environment !== 'production'") < strpos($source, "require BASE_PATH . '/bootstrap/database.php'"),
    'ENV_GUARD_AFTER_DATABASE_BOOTSTRAP'
);
$assert(!preg_match('/--(?:database|db|confirm-database|force|env|allow-production|skip-env-check)/', $source), 'UNSAFE_CLI_SELECTOR_PRESENT');
$assert(str_contains($source, '$processor->process($batch)'), 'PROCESS_METHOD_MISSING');
$assert(!str_contains($source, 'processOne('), 'PROCESS_ONE_MUST_NOT_BE_USED');
$assert(str_contains($workerSource, 'public const BATCH_SIZE = 10'), 'FIXED_BATCH_NOT_USED');
$assert(str_contains($source, 'SELECT GET_LOCK(:lock_name, :lock_timeout)'), 'MYSQL_LOCK_SQL_MISSING');
$assert(str_contains($source, 'SELECT RELEASE_LOCK(:lock_name)'), 'MYSQL_RELEASE_SQL_MISSING');
$assert(ProductionMailOutboxWorker::LOCK_NAME === 'r_erp_mail_outbox_scheduler', 'LOCK_NAME_CHANGED');
$assert(ProductionMailOutboxWorker::LOCK_TIMEOUT_SECONDS === 3, 'LOCK_TIMEOUT_CHANGED');
$assert(ProductionMailOutboxWorker::BATCH_SIZE === 10, 'BATCH_SIZE_CHANGED');
$assert(!str_contains($source, 'insertPending'), 'RUNNER_MUST_NOT_ENQUEUE');
$assert(!str_contains($source, 'enqueueConfigured'), 'RUNNER_MUST_NOT_ENQUEUE_CONFIGURED');
$assert(!str_contains($source, 'ProductTicketEmailNotificationService'), 'RUNNER_MUST_NOT_NOTIFY');
$assert(!str_contains($source, 'smtp_password'), 'SMTP_SECRET_MUST_NOT_BE_PRINTED');
$assert(!str_contains($source, 'smtp_secret_ref'), 'SMTP_SECRET_REF_MUST_NOT_BE_PRINTED');
$assert(!str_contains($source, 'public/'), 'RUNNER_MUST_STAY_OUTSIDE_PUBLIC');
$assert(!str_contains($routes, 'mail-outbox-worker.php'), 'HTTP_ROUTE_MUST_NOT_EXIST');
$assert(str_contains($qaSource, 'MailOutboxProcessor'), 'QA_RUNNER_SOURCE_UNEXPECTEDLY_MISSING');

$calls = [];
$released = 0;
$worker = new ProductionMailOutboxWorker(
    static function () use (&$calls): int { $calls[] = 'lock'; return 1; },
    static function () use (&$released): void { $released++; },
    static function (int $batch) use (&$calls): array {
        $calls[] = 'process:' . $batch;
        return [
            'processed' => [
                ['status' => 'ENVIADO', 'transition' => 'success'],
                ['status' => 'ERROR', 'transition' => 'success'],
                ['status' => 'STATE_CHANGED', 'transition' => 'state_changed'],
            ],
            'recovered_stale' => 2,
        ];
    }
);
$result = $worker->run();
$assert($calls === ['lock', 'process:10'], 'CONTROLLED_PROCESS_SEQUENCE_INVALID');
$assert($released === 1, 'LOCK_RELEASE_NOT_CALLED');
$assert($result['status'] === 'ok' && $result['processed'] === 3, 'WORKER_SUMMARY_INVALID');
$assert($result['sent'] === 1 && $result['errors'] === 1 && $result['skipped'] === 1, 'WORKER_COUNTS_INVALID');
$assert($result['recovered_stale'] === 2 && $result['lock_acquired'] === true, 'WORKER_RECOVERY_SUMMARY_INVALID');

$busyRelease = 0;
$busy = new ProductionMailOutboxWorker(
    static fn (): int => 0,
    static function () use (&$busyRelease): void { $busyRelease++; },
    static function (): array { throw new RuntimeException('PROCESS_MUST_NOT_RUN_WHEN_LOCK_BUSY'); }
);
$busyResult = $busy->run();
$assert($busyResult['status'] === 'skipped_locked', 'LOCK_BUSY_STATUS_INVALID');
$assert($busyResult['lock_acquired'] === false && $busyRelease === 0, 'LOCK_BUSY_CLEANUP_INVALID');

$invalidLock = new ProductionMailOutboxWorker(
    static fn (): int => 2,
    static function (): void { throw new RuntimeException('RELEASE_MUST_NOT_RUN_WITHOUT_LOCK'); },
    static function (): array { throw new RuntimeException('PROCESS_MUST_NOT_RUN_WITH_INVALID_LOCK'); }
);
try {
    $invalidLock->run();
    throw new RuntimeException('INVALID_LOCK_RESULT_NOT_REJECTED');
} catch (RuntimeException $exception) {
    $assert($exception->getMessage() === 'Scheduler lock could not be established.', 'INVALID_LOCK_RESULT_UNSAFE');
}

$releaseOnFailure = 0;
$failed = new ProductionMailOutboxWorker(
    static fn (): int => 1,
    static function () use (&$releaseOnFailure): void { $releaseOnFailure++; },
    static function (): array { throw new RuntimeException('CONTROLLED_PROCESS_FAILURE'); }
);
try {
    $failed->run();
    throw new RuntimeException('PROCESS_FAILURE_NOT_PROPAGATED');
} catch (RuntimeException $exception) {
    $assert($exception->getMessage() === 'CONTROLLED_PROCESS_FAILURE', 'ORIGINAL_FAILURE_NOT_PRESERVED');
}
$assert($releaseOnFailure === 1, 'FAILURE_CLEANUP_NOT_RELEASED');

echo json_encode([
    'status' => 'PASS',
    'mysql_connections' => 0,
    'smtp_connections' => 0,
    'controlled_runtime' => true,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
