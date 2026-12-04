<?php

declare(strict_types=1);

namespace App\Core;

final class ErrorHandler
{
    private readonly \Closure $logger;

    /**
     * @param callable(string): void|null $logger
     */
    public function __construct(private readonly bool $debug, ?callable $logger = null)
    {
        $this->logger = $logger === null
            ? static function (string $message): void {
            error_log($message);
            }
            : \Closure::fromCallable($logger);
    }

    public function render(\Throwable $exception, ?Request $request = null): Response
    {
        $referenceId = $this->referenceId();
        $safeDetails = $this->safeDetails($exception);
        $this->log($exception, $request, $referenceId, $safeDetails);

        try {
            return Response::html(View::render('errors/500', [
                'title' => 'Error interno del servidor',
                'message' => 'No fue posible completar la solicitud.',
                'debug_details' => $this->debug ? $safeDetails : null,
                'request_id' => $referenceId,
            ]), 500);
        } catch (\Throwable) {
            return Response::html('<h1>Error interno del servidor</h1>', 500);
        }
    }

    /**
     * @return array{class: string, message: string, file: string, line: int, trace: string}
     */
    private function safeDetails(\Throwable $exception): array
    {
        return [
            'class' => $this->sanitize((string) get_class($exception)),
            'message' => $this->sanitize($exception->getMessage()),
            'file' => $this->sanitizePath($exception->getFile()),
            'line' => $exception->getLine(),
            'trace' => $this->sanitize($exception->getTraceAsString()),
        ];
    }

    /** @param array{class: string, message: string, file: string, line: int, trace: string} $details */
    private function log(\Throwable $exception, ?Request $request, string $referenceId, array $details): void
    {
        $context = [
            'reference_id' => $referenceId,
            'method' => $request?->method() ?? 'CLI',
            'path' => $request?->path() ?? 'bootstrap',
            'exception' => $details['class'],
            'code' => $exception->getCode(),
            'message' => $details['message'],
            'file' => $details['file'],
            'line' => $details['line'],
        ];

        try {
            ($this->logger)('ERP_ERROR ' . json_encode(
                $context,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ));
        } catch (\Throwable) {
            // Logging must never replace the safe HTTP 500 response.
        }
    }

    private function referenceId(): string
    {
        try {
            return strtoupper(bin2hex(random_bytes(4)));
        } catch (\Throwable) {
            return 'UNKNOWN';
        }
    }

    private function sanitize(string $value): string
    {
        $patterns = [
            '/((?:password|passwd|secret|token|authorization|dsn|smtp|api[_ -]?key)\s*[=:]\s*)([^\s,;]+)/iu',
            '/(APP_DB_PASSWORD|APP_DB_WRITE_PASSWORD|MAIL_TICKETS_PRIMARY_PASSWORD)\s*=\s*[^\s,;]+/iu',
            '/(Bearer\s+)[^\s]+/iu',
        ];

        $value = preg_replace($patterns, '$1[REDACTED]', $value) ?? '[REDACTED]';

        return str_replace(["\r", "\n"], ['\\r', '\\n'], $value);
    }

    private function sanitizePath(string $path): string
    {
        return $this->sanitize($path);
    }
}
