<?php

declare(strict_types=1);

use App\Core\Env;
use App\Domain\Mail\MailOutboxProcessor;
use App\Domain\Mail\ProductionMailOutboxWorker;
use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\WriteConnectionProvider;
use App\Infrastructure\Mail\PHPMailerMailTransport;
use App\Infrastructure\Repositories\MailConfigurationRepository;
use App\Infrastructure\Repositories\ProductTicketEmailOutboxRepository;

const MAIL_WORKER_TIMEOUT_SECONDS = 240;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Production mail worker is CLI-only.\n");
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/bootstrap/autoload.php';
Env::load(BASE_PATH . '/.env');

$arguments = array_slice($argv, 1);
if ($arguments === ['--help']) {
    fwrite(STDOUT, "Usage: php bin/mail-outbox-worker.php\n");
    exit(0);
}
if ($arguments !== []) {
    fwrite(STDERR, "No operational CLI arguments are accepted.\n");
    exit(1);
}

$environment = strtolower(trim((string) Env::get('APP_ENV', '')));
if ($environment !== 'production') {
    fwrite(STDERR, "Production mail worker requires APP_ENV=production.\n");
    exit(1);
}

try {
    if (function_exists('set_time_limit')) {
        @set_time_limit(MAIL_WORKER_TIMEOUT_SECONDS);
    }

    $config = require BASE_PATH . '/bootstrap/database.php';
    $databaseConfig = $config->get('database', []);
    if (!is_array($databaseConfig)) {
        throw new RuntimeException('Production database configuration is invalid.');
    }

    $connection = new WriteConnectionProvider($databaseConfig);
    $readConnection = new ConnectionProvider($databaseConfig);
    $pdo = $connection->pdo();
    $lockStatement = $pdo->prepare(
        'SELECT GET_LOCK(:lock_name, :lock_timeout)'
    );
    $releaseStatement = $pdo->prepare(
        'SELECT RELEASE_LOCK(:lock_name)'
    );

    $processor = new MailOutboxProcessor(
        new ProductTicketEmailOutboxRepository($connection),
        new MailConfigurationRepository($readConnection, $connection),
        new PHPMailerMailTransport(),
        static fn (string $key): ?string => Env::get($key)
    );

    $worker = new ProductionMailOutboxWorker(
        static function () use ($lockStatement): int {
            $lockStatement->bindValue('lock_name', ProductionMailOutboxWorker::LOCK_NAME);
            $lockStatement->bindValue(
                'lock_timeout',
                ProductionMailOutboxWorker::LOCK_TIMEOUT_SECONDS,
                PDO::PARAM_INT
            );
            $lockStatement->execute();
            $value = $lockStatement->fetchColumn();
            if ($value === null || $value === false) {
                throw new RuntimeException('Scheduler lock result was unavailable.');
            }

            return (int) $value;
        },
        static function () use ($releaseStatement): void {
            $releaseStatement->bindValue('lock_name', ProductionMailOutboxWorker::LOCK_NAME);
            $releaseStatement->execute();
        },
        static fn (int $batch): array => $processor->process($batch)
    );

    echo json_encode($worker->run(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (Throwable) {
    fwrite(STDERR, "Production mail worker failed safely.\n");
    exit(1);
}
