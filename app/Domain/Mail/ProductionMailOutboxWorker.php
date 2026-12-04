<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use Closure;
use Throwable;

/**
 * Small orchestration seam for the production outbox runner.
 *
 * Lock acquisition, processor execution and lock release are injected so the
 * lifecycle can be tested without opening MySQL or SMTP connections.
 */
final class ProductionMailOutboxWorker
{
    public const LOCK_NAME = 'r_erp_mail_outbox_scheduler';
    public const LOCK_TIMEOUT_SECONDS = 3;
    public const BATCH_SIZE = 10;

    public function __construct(
        private readonly Closure $acquireLock,
        private readonly Closure $releaseLock,
        private readonly Closure $process
    ) {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        $startedAt = microtime(true);
        $lockAcquired = false;
        $failed = false;

        try {
            $lockResult = ($this->acquireLock)();
            if ($lockResult === 0) {
                return $this->summary(
                    'skipped_locked',
                    [],
                    0,
                    false,
                    $startedAt
                );
            }
            if ($lockResult !== 1) {
                throw new \RuntimeException('Scheduler lock could not be established.');
            }

            $lockAcquired = true;
            $result = ($this->process)(self::BATCH_SIZE);

            return $this->summary(
                'ok',
                is_array($result['processed'] ?? null) ? $result['processed'] : [],
                (int) ($result['recovered_stale'] ?? 0),
                true,
                $startedAt
            );
        } catch (Throwable $exception) {
            $failed = true;
            throw $exception;
        } finally {
            if ($lockAcquired) {
                try {
                    ($this->releaseLock)();
                } catch (Throwable $releaseException) {
                    if (!$failed) {
                        throw $releaseException;
                    }
                }
            }
        }
    }

    /** @param list<array<string,mixed>> $processed @return array<string,mixed> */
    private function summary(
        string $status,
        array $processed,
        int $recoveredStale,
        bool $lockAcquired,
        float $startedAt
    ): array {
        $sent = 0;
        $errors = 0;
        $skipped = 0;

        foreach ($processed as $row) {
            $rowStatus = strtoupper((string) ($row['status'] ?? ''));
            $transition = (string) ($row['transition'] ?? '');
            if ($rowStatus === 'ENVIADO') {
                $sent++;
            } elseif ($rowStatus === 'ERROR') {
                $errors++;
            } elseif (in_array($transition, ['state_changed', 'not_found'], true)) {
                $skipped++;
            }
        }

        return [
            'status' => $status,
            'processed' => count($processed),
            'sent' => $sent,
            'errors' => $errors,
            'skipped' => $skipped,
            'recovered_stale' => $recoveredStale,
            'duration_seconds' => round(max(0, microtime(true) - $startedAt), 3),
            'lock_acquired' => $lockAcquired,
        ];
    }
}
