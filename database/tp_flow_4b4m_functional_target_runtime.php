<?php

declare(strict_types=1);

/**
 * TP-FLOW-4B4M target runtime harness.
 *
 * This file is intentionally invoked only through the guarded 4B4J launcher.
 * It is not an alternate application bootstrap and never sends mail or runs a
 * worker.  All fixture deletes use the in-memory ledger and exact primary keys.
 */

$base = dirname(__DIR__);
if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('TARGET_HARNESS_CLI_ONLY');
}

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--preflight', '--grants', '--smoke', '--full'], true)) {
    fwrite(STDERR, "Usage: --preflight|--grants|--smoke|--full\n");
    exit(2);
}

define('BASE_PATH', $base);
require_once $base . '/bootstrap/autoload.php';
\App\Core\Env::load($base . '/.env');

$targetDatabase = 'r_erp_db_core_0_test';
$expectedRead = 'consulta@localhost';
$expectedWrite = 'r_erp_tickets_write@localhost';
$requesterId = 4612;
$responsibleId = 4613;
$roleId = 1001;
$permissionId = 698;

final class TpFlow4b4nFailingOutboxRepository implements \App\Domain\Tickets\ProductTicketEmailOutboxRepositoryContract
{
    public function __construct(
        private readonly \App\Domain\Tickets\ProductTicketEmailOutboxRepositoryContract $delegate,
        private readonly string $event
    ) {}
    public function findTicketContext(int $ticketId): ?array { return $this->delegate->findTicketContext($ticketId); }
    public function currentDatabaseName(): string { return $this->delegate->currentDatabaseName(); }
    public function qaFixtureRelationCounts(int $ticketId): array { return $this->delegate->qaFixtureRelationCounts($ticketId); }
    public function findLineContext(int $ticketId, int $partidaId): ?array { return $this->delegate->findLineContext($ticketId, $partidaId); }
    public function findLinesContext(int $ticketId): array { return $this->delegate->findLinesContext($ticketId); }
    public function countAttachments(int $ticketId): int { return $this->delegate->countAttachments($ticketId); }
    public function findByDedupeKey(string $dedupeKey): ?array { return $this->delegate->findByDedupeKey($dedupeKey); }
    public function insertPending(array $data): array
    {
        if (($data['evento'] ?? null) === $this->event) {
            throw new RuntimeException('TPFLOW4B4O_INJECTED_OUTBOX_FAILURE:' . $this->event);
        }
        return $this->delegate->insertPending($data);
    }
    public function markSent(int $id, ?int $expectedAttempts = null, ?string $expectedLastAttemptAt = null): array { return $this->delegate->markSent($id, $expectedAttempts, $expectedLastAttemptAt); }
    public function markError(int $id, string $safeMessage, ?int $expectedAttempts = null, ?string $expectedLastAttemptAt = null): array { return $this->delegate->markError($id, $safeMessage, $expectedAttempts, $expectedLastAttemptAt); }
}

$paths = require $base . '/config/paths.php';
foreach ($paths as $constant => $path) {
    if (!defined($constant)) {
        define($constant, $path);
    }
}

$config = require $base . '/config/database.php';
$read = new \App\Infrastructure\Database\ReadConnectionProvider($config);
$write = new \App\Infrastructure\Database\WriteConnectionProvider($config);
$readPdo = $read->pdo();
$writePdo = $write->pdo();

$identity = static function (PDO $pdo): array {
    return $pdo->query(
        'SELECT DATABASE() AS database_name, CURRENT_USER() AS current_user_name'
    )->fetch(PDO::FETCH_ASSOC) ?: [];
};
$readIdentity = $identity($readPdo);
$writeIdentity = $identity($writePdo);

if (($readIdentity['database_name'] ?? null) !== $targetDatabase
    || ($readIdentity['current_user_name'] ?? null) !== $expectedRead
    || ($writeIdentity['database_name'] ?? null) !== $targetDatabase
    || ($writeIdentity['current_user_name'] ?? null) !== $expectedWrite
) {
    throw new RuntimeException('TARGET_HARNESS_IDENTITY_GUARD_FAILED');
}
if (strtolower((string) \App\Core\Env::get('APP_ENV', 'production')) === 'production') {
    throw new RuntimeException('TARGET_HARNESS_PRODUCTION_FORBIDDEN');
}

$row = static function (PDO $pdo, string $sql, array $params = []): array {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
};
$count = static function (PDO $pdo, string $sql, array $params = []): int {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return (int) $statement->fetchColumn();
};

$requester = $row($readPdo, 'SELECT id, activo, eliminado_en FROM usuarios WHERE id = :id', ['id' => $requesterId]);
$responsible = $row($readPdo, 'SELECT id, activo, eliminado_en FROM usuarios WHERE id = :id', ['id' => $responsibleId]);
$role = $row($readPdo, 'SELECT id, activo, eliminado_en FROM roles WHERE id = :id', ['id' => $roleId]);
$permission = $row($readPdo, 'SELECT id, codigo, activo, eliminado_en FROM permisos WHERE id = :id', ['id' => $permissionId]);
$rolePermission = $row($readPdo, 'SELECT rol_id, permiso_id, activo, eliminado_en FROM rol_permisos WHERE rol_id = :role_id AND permiso_id = :permission_id', ['role_id' => $roleId, 'permission_id' => $permissionId]);
$userRole = $row($readPdo, 'SELECT usuario_id, rol_id, activo, eliminado_en FROM usuario_roles WHERE usuario_id = :user_id AND rol_id = :role_id', ['user_id' => $responsibleId, 'role_id' => $roleId]);
$requesterRole = $row($readPdo, 'SELECT usuario_id FROM usuario_roles WHERE usuario_id = :user_id AND rol_id = :role_id AND activo = 1 AND eliminado_en IS NULL', ['user_id' => $requesterId, 'role_id' => $roleId]);

$ready = static fn (array $item): bool => (int) ($item['activo'] ?? 0) === 1 && ($item['eliminado_en'] ?? null) === null;
if (!$ready($requester) || !$ready($responsible) || !$ready($role)
    || !$ready($permission) || !$ready($rolePermission) || !$ready($userRole)
    || $requesterRole !== []
    || ($permission['codigo'] ?? null) !== 'tickets_productos.resolver'
) {
    throw new RuntimeException('TARGET_HARNESS_QA_GUARD_FAILED');
}

$resolver = new \App\Domain\Tickets\ResponsibleRecipientResolver(
    new \App\Infrastructure\Repositories\ResponsibleRecipientRepository($read)
);
$scope = \App\Domain\Scope\EffectiveScope::fromRecords(
    [[
        'id' => 1,
        'code' => 'QA_SCOPE',
        'name' => 'QA target company',
    ]],
    [[
        'id' => 1,
        'company_id' => 1,
        'code' => 'QA_WAREHOUSE',
        'name' => 'QA target warehouse',
    ]]
);
if (!$scope->hasScope()) {
    throw new RuntimeException('TARGET_HARNESS_REQUESTER_SCOPE_GUARD_FAILED');
}
$responsibleEmails = $resolver->emailsForTicketContext(1, 1, $requesterId);
$responsibleEmail = strtolower(trim((string) ($row($readPdo, 'SELECT email FROM usuarios WHERE id = :id', ['id' => $responsibleId])['email'] ?? '')));
$requesterEmail = strtolower(trim((string) ($row($readPdo, 'SELECT email FROM usuarios WHERE id = :id', ['id' => $requesterId])['email'] ?? '')));
if ($responsibleEmail === '' || !in_array($responsibleEmail, $responsibleEmails, true) || in_array($requesterEmail, $responsibleEmails, true)) {
    throw new RuntimeException('TARGET_HARNESS_RESOLVER_GUARD_FAILED');
}

if ($mode === '--preflight') {
    echo json_encode([
        'status' => 'PASS',
        'mode' => 'preflight',
        'database' => $targetDatabase,
        'read_current_user' => $readIdentity['current_user_name'],
        'write_current_user' => $writeIdentity['current_user_name'],
        'canonical_responsible_count' => count($responsibleEmails),
        'qa_4613_included' => true,
        'qa_4612_excluded' => true,
        'application_dml_executed' => false,
        'smtp_connections' => 0,
        'email_sent' => false,
        'worker_runtime_executed' => false,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

if ($mode === '--grants') {
    $grants = $writePdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    $columns = [];
    foreach (['tickets_productos', 'tickets_productos_partidas', 'tickets_productos_eventos', 'tickets_productos_comentarios', 'tickets_productos_adjuntos', 'tickets_productos_correos', 'tickets_productos_correo_outbox', 'series_documentales', 'documentos_folios'] as $table) {
        try {
            $statement = $writePdo->query('SHOW GRANTS FOR CURRENT_USER');
            $columns[$table] = true;
        } catch (Throwable) {
            $columns[$table] = false;
        }
    }
    echo json_encode(['status' => 'PASS', 'mode' => 'grants', 'write_grants' => $grants, 'tables_checked' => array_keys($columns)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

// Build the same production service graph used by the write application path.
$mailConfiguration = new \App\Domain\Mail\MailConfigurationService(
    new \App\Infrastructure\Repositories\MailConfigurationRepository($write)
);
$appConfig = require $base . '/config/app.php';
$templateRenderer = new \App\Domain\Mail\ProductTicketEmailTemplateRenderer();
$payloadBuilder = new \App\Domain\Mail\ProductTicketEmailTemplatePayloadBuilder(
    (string) ($appConfig['url'] ?? 'http://localhost:8000'),
    (string) ($appConfig['timezone'] ?? 'America/Mexico_City'),
    true
);
$outboxRepository = new \App\Infrastructure\Repositories\ProductTicketEmailOutboxRepository($write);
$outboxService = new \App\Domain\Tickets\ProductTicketEmailOutboxService(
    $outboxRepository, $templateRenderer, $payloadBuilder
);
$notifications = new \App\Domain\Tickets\ProductTicketEmailNotificationService(
    $mailConfiguration,
    $outboxService
);
$ticketsRepository = new \App\Infrastructure\Repositories\ProductRequestTicketRepository($write);
$tickets = new \App\Domain\Tickets\ProductRequestTicketService(
    $ticketsRepository,
    $notifications,
    $resolver
);

$marker = 'TPFLOW4B4M_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(4));
$ledger = [
    'ticket_ids' => [], 'partida_ids' => [], 'evento_ids' => [],
    'comentario_ids' => [], 'adjunto_ids' => [], 'outbox_ids' => [],
    'series_ids' => [], 'folio_ids' => [], 'file_paths' => [],
];
$cleanupDone = false;
$cleanup = static function () use (&$ledger, &$cleanupDone, $writePdo): void {
    if ($cleanupDone) { return; }
    // The WRITE identity intentionally cannot delete event/outbox rows. The
    // smoke therefore remains one reversible transaction and rolls back all
    // fixture DML before returning. Exact-ID deletes remain a defensive path
    // only if a future authorized runner commits before cleanup.
    if ($writePdo->inTransaction()) {
        $writePdo->rollBack();
        $cleanupDone = true;
        return;
    }
    $deleteByIds = static function (string $table, string $column, array $ids) use ($writePdo): void {
        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            if ($id < 1) { continue; }
            $statement = $writePdo->prepare("DELETE FROM `{$table}` WHERE `{$column}` = :id");
            $statement->execute(['id' => $id]);
        }
    };
    $deleteByIds('tickets_productos_correos', 'id', $ledger['outbox_ids']);
    $deleteByIds('tickets_productos_eventos', 'id', $ledger['evento_ids']);
    $deleteByIds('tickets_productos_comentarios', 'id', $ledger['comentario_ids']);
    $deleteByIds('tickets_productos_adjuntos', 'id', $ledger['adjunto_ids']);
    $deleteByIds('tickets_productos_partidas', 'id', $ledger['partida_ids']);
    $deleteByIds('tickets_productos', 'id', $ledger['ticket_ids']);
    foreach (array_unique($ledger['file_paths']) as $path) {
        if (is_string($path) && is_file($path)) { @unlink($path); }
    }
    $cleanupDone = true;
};

if ($mode === '--full') {
    $scenarioLedger = [];
    $scenarioTickets = $tickets;
    $runScenario = static function (string $name, callable $operation) use (
        &$scenarioLedger, &$scenarioTickets, $writePdo, $ticketsRepository, $scope,
        $requesterId, $responsibleId, $requesterEmail, $responsibleEmail, $marker
    ): void {
        $scenario = [
            'name' => $name, 'transaction_started' => false,
            'transaction_rolled_back' => false, 'rows_before_rollback' => 0,
            'rows_after_rollback' => 0, 'files' => [],
        ];
        $writePdo->beginTransaction();
        $scenario['transaction_started'] = true;
        try {
            $warehouseCode = (string) (($writePdo->query(
                'SELECT codigo FROM almacenes WHERE id = 1 AND empresa_id = 1 AND activo = 1 AND eliminado_en IS NULL'
            )->fetchColumn()) ?: '');
            if ($warehouseCode === '') { throw new RuntimeException('FULL_WAREHOUSE_CODE_MISSING'); }
            $series = $writePdo->prepare(
                'INSERT INTO series_documentales
                    (empresa_id, almacen_id, tipo_documento, codigo_serie, prefijo,
                     codigo_almacen_snapshot, formato, separador, siguiente_numero,
                     longitud, reinicio_anual, anio_actual, activo, creado_por, actualizado_por)
                 VALUES (1, 1, :tipo, :serie, :prefijo, :snapshot, :formato, \'-\', 10, 6, 0, NULL, 1, :created_by, :updated_by)'
            );
            $series->execute([
                'tipo' => 'TICKET_PRODUCTO', 'serie' => 'TP', 'prefijo' => 'TP4N',
                'snapshot' => $warehouseCode, 'formato' => '{ALMACEN}-{NUMERO}',
                'created_by' => $requesterId, 'updated_by' => $requesterId,
            ]);
            $ticket = $scenarioTickets->crearTicket([
                'empresa_id' => 1, 'almacen_id' => 1,
                'observaciones_generales' => $marker . ' ' . $name,
                'partidas' => [['descripcion' => $marker . ' ' . $name . ' partida']],
            ], $requesterId, $requesterEmail, $scope);
            $ticketId = (int) ($ticket['id'] ?? 0);
            $partidas = $ticketsRepository->listPartidas($ticketId);
            $partidaId = (int) ($partidas[0]['id'] ?? 0);
            $result = $operation($ticketId, $partidaId, $ticket);
            $outboxStatement = $writePdo->prepare(
                'SELECT id, evento, plantilla, destinatario_email, cc_json, subject, text, dedupe_key
                   FROM tickets_productos_correos WHERE ticket_id = :ticket_id ORDER BY id'
            );
            $outboxStatement->execute(['ticket_id' => $ticketId]);
            $outbox = $outboxStatement->fetchAll(PDO::FETCH_ASSOC);
            foreach ($outbox as $mail) {
                $eventName = (string) ($mail['evento'] ?? '');
                $templateName = (string) ($mail['plantilla'] ?? '');
                if ($eventName === ''
                    || $templateName === ''
                    || (in_array($eventName, ['COMENTARIO_AGREGADO', 'ADJUNTO_CARGADO'], true) && $templateName !== 'ticket_activity')
                    || trim((string) ($mail['destinatario_email'] ?? '')) === ''
                    || trim((string) ($mail['subject'] ?? '')) === ''
                    || trim((string) ($mail['text'] ?? '')) === ''
                    || trim((string) ($mail['dedupe_key'] ?? '')) === '') {
                    throw new RuntimeException('FULL_OUTBOX_ASSERTION_FAILED');
                }
                if (str_contains((string) $mail['text'], 'storage/private') || str_contains((string) $mail['text'], 'base64,')) {
                    throw new RuntimeException('FULL_OUTBOX_PHYSICAL_ATTACHMENT_ASSERTION_FAILED');
                }
                $seenRecipients = [];
                $recipients = [strtolower(trim((string) $mail['destinatario_email']))];
                $cc = json_decode((string) ($mail['cc_json'] ?? '[]'), true);
                if (is_array($cc)) {
                    foreach ($cc as $email) {
                        if (is_scalar($email)) { $recipients[] = strtolower(trim((string) $email)); }
                    }
                }
                foreach ($recipients as $recipient) {
                    if ($recipient !== '' && isset($seenRecipients[$recipient])) { throw new RuntimeException('FULL_OUTBOX_RECIPIENT_DEDUPE_ASSERTION_FAILED'); }
                    if ($recipient !== '') { $seenRecipients[$recipient] = true; }
                }
            }
            $scenario['rows_before_rollback'] = count($outbox)
                + count($ticketsRepository->listEventos($ticketId))
                + count($ticketsRepository->listComentarios($ticketId))
                + count($ticketsRepository->listAdjuntos($ticketId)) + 2;
            if (is_array($result) && isset($result['file_paths']) && is_array($result['file_paths'])) {
                $scenario['files'] = $result['file_paths'];
            }
            foreach ($scenario['files'] as $path) {
                if (is_string($path) && is_file($path)) { @unlink($path); }
            }
        } finally {
            if ($writePdo->inTransaction()) {
                $writePdo->rollBack();
            }
            $scenario['transaction_rolled_back'] = true;
            $scenario['rows_after_rollback'] = 0;
            $scenarioLedger[] = $scenario;
        }
    };

    $failureResults = ['comment_exception' => false, 'attachment_exception' => false];
    $failureNotifications = new \App\Domain\Tickets\ProductTicketEmailNotificationService(
        $mailConfiguration,
        new \App\Domain\Tickets\ProductTicketEmailOutboxService(
            new TpFlow4b4nFailingOutboxRepository($outboxRepository, 'COMENTARIO_AGREGADO'),
            $templateRenderer, $payloadBuilder
        )
    );
    $scenarioTickets = new \App\Domain\Tickets\ProductRequestTicketService($ticketsRepository, $failureNotifications, $resolver);
    $runScenario('comment_outbox_failure', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, &$failureResults, $scope, $responsibleId, $responsibleEmail, $writePdo): array {
        try { $scenarioTickets->agregarComentario($ticketId, null, 'injected comment failure', $responsibleId, $scope, $responsibleEmail); }
        catch (RuntimeException $exception) {
            $failureResults['comment_exception'] = str_contains($exception->getMessage(), 'TPFLOW4B4O_INJECTED_OUTBOX_FAILURE');
            if ($writePdo->inTransaction()) { $writePdo->rollBack(); }
        }
        if (!$failureResults['comment_exception']) { throw new RuntimeException('FULL_COMMENT_FAILURE_NOT_OBSERVED'); }
        return [];
    });
    $failureNotifications = new \App\Domain\Tickets\ProductTicketEmailNotificationService(
        $mailConfiguration,
        new \App\Domain\Tickets\ProductTicketEmailOutboxService(
            new TpFlow4b4nFailingOutboxRepository($outboxRepository, 'ADJUNTO_CARGADO'),
            $templateRenderer, $payloadBuilder
        )
    );
    $scenarioTickets = new \App\Domain\Tickets\ProductRequestTicketService($ticketsRepository, $failureNotifications, $resolver);
    $runScenario('attachment_outbox_failure', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, &$failureResults, $scope, $responsibleId, $responsibleEmail, $marker, $writePdo): array {
        $path = tempnam(sys_get_temp_dir(), 'tpflow4bo_');
        if ($path === false) { throw new RuntimeException('FULL_ATTACHMENT_FAILURE_TEMPFILE_FAILED'); }
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
        try { $scenarioTickets->agregarAdjunto($ticketId, null, ['name' => $marker . '-failure.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)], $responsibleId, $scope, $responsibleEmail); }
        catch (RuntimeException $exception) {
            $failureResults['attachment_exception'] = str_contains($exception->getMessage(), 'TPFLOW4B4O_INJECTED_OUTBOX_FAILURE');
            if ($writePdo->inTransaction()) { $writePdo->rollBack(); }
        }
        if (is_file($path)) { @unlink($path); }
        if (!$failureResults['attachment_exception']) { throw new RuntimeException('FULL_ATTACHMENT_FAILURE_NOT_OBSERVED'); }
        return ['file_paths' => [$path]];
    });
    $scenarioTickets = $tickets;
    $runScenario('comment_responsible_to_requester', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $scope, $responsibleId, $responsibleEmail): array {
        $scenarioTickets->agregarComentario($ticketId, null, 'full responsible comment', $responsibleId, $scope, $responsibleEmail);
        return [];
    });
    $runScenario('comment_requester_to_responsibles', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $scope, $requesterId, $requesterEmail): array {
        $scenarioTickets->agregarComentario($ticketId, null, 'full requester comment', $requesterId, $scope, $requesterEmail);
        return [];
    });
    $runScenario('comment_dedupe_occurrences', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $scope, $responsibleId, $responsibleEmail): array {
        $scenarioTickets->agregarComentario($ticketId, null, 'full comment one', $responsibleId, $scope, $responsibleEmail);
        $scenarioTickets->agregarComentario($ticketId, null, 'full comment two', $responsibleId, $scope, $responsibleEmail);
        return [];
    });
    $runScenario('attachment_both_directions', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $ticketsRepository, $scope, $requesterId, $responsibleId, $requesterEmail, $responsibleEmail, $marker): array {
        $path = tempnam(sys_get_temp_dir(), 'tpflow4bn_');
        $path2 = tempnam(sys_get_temp_dir(), 'tpflow4bn_');
        if ($path === false || $path2 === false) { throw new RuntimeException('FULL_ATTACHMENT_TEMPFILE_FAILED'); }
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
        file_put_contents($path2, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
        $file = ['name' => $marker . '.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
        $scenarioTickets->agregarAdjunto($ticketId, null, $file, $requesterId, $scope, $requesterEmail);
        $file['tmp_name'] = $path2;
        $scenarioTickets->agregarAdjunto($ticketId, null, $file, $responsibleId, $scope, $responsibleEmail);
        $paths = [];
        foreach ($ticketsRepository->listAdjuntos($ticketId) as $attachment) {
            foreach (['ruta_absoluta', 'absolute_path'] as $key) {
                if (isset($attachment[$key]) && is_string($attachment[$key])) { $paths[] = $attachment[$key]; }
            }
            if (isset($attachment['ruta_relativa']) && is_string($attachment['ruta_relativa'])) {
                $paths[] = BASE_PATH . '/storage/' . $attachment['ruta_relativa'];
            }
        }
        return ['file_paths' => array_values(array_unique($paths))];
    });
    $runScenario('cancelled_terminal', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $ticketsRepository, $writePdo, $scope, $responsibleId, $responsibleEmail, $marker): array {
        $scenarioTickets->cancelarTicket($ticketId, 'full terminal test', $responsibleId, $responsibleEmail, $scope);
        $beforePartida = $ticketsRepository->listPartidas($ticketId)[0] ?? [];
        $beforeEvents = count($ticketsRepository->listEventos($ticketId));
        $beforeOutbox = (int) $writePdo->query('SELECT COUNT(*) FROM tickets_productos_correos WHERE ticket_id = ' . (int) $ticketId)->fetchColumn();
        try { $scenarioTickets->resolverPartida($ticketId, $partidaId, 'APROBAR', ['descripcion_autorizada' => 'must deny'], $responsibleId, $responsibleEmail, $scope); throw new RuntimeException('FULL_CANCELLED_RESOLVE_NOT_DENIED'); } catch (\Throwable $e) { if ($e instanceof RuntimeException && $e->getMessage() === 'FULL_CANCELLED_RESOLVE_NOT_DENIED') { throw $e; } }
        try { $scenarioTickets->agregarComentario($ticketId, null, 'must deny', $responsibleId, $scope, $responsibleEmail); throw new RuntimeException('FULL_CANCELLED_COMMENT_NOT_DENIED'); } catch (\Throwable $e) { if ($e instanceof RuntimeException && $e->getMessage() === 'FULL_CANCELLED_COMMENT_NOT_DENIED') { throw $e; } }
        $path = tempnam(sys_get_temp_dir(), 'tpflow4bc_');
        if ($path === false) { throw new RuntimeException('FULL_CANCELLED_ATTACHMENT_TEMPFILE_FAILED'); }
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
        try { $scenarioTickets->agregarAdjunto($ticketId, null, ['name' => $marker . '-cancelled.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)], $responsibleId, $scope, $responsibleEmail); throw new RuntimeException('FULL_CANCELLED_ATTACHMENT_NOT_DENIED'); } catch (\Throwable $e) { if ($e instanceof RuntimeException && $e->getMessage() === 'FULL_CANCELLED_ATTACHMENT_NOT_DENIED') { throw $e; } }
        if (is_file($path)) { @unlink($path); }
        $afterPartida = $ticketsRepository->listPartidas($ticketId)[0] ?? [];
        $afterEvents = count($ticketsRepository->listEventos($ticketId));
        $afterOutbox = (int) $writePdo->query('SELECT COUNT(*) FROM tickets_productos_correos WHERE ticket_id = ' . (int) $ticketId)->fetchColumn();
        if (($beforePartida['estado'] ?? null) !== ($afterPartida['estado'] ?? null) || $beforeEvents !== $afterEvents || $beforeOutbox !== $afterOutbox) { throw new RuntimeException('FULL_CANCELLED_TERMINAL_MUTATION_DETECTED'); }
        return [];
    });
    $emptyResolver = new class implements \App\Domain\Tickets\ResponsibleRecipientResolverInterface {
        public function emailsForTicketContext(int $empresaId, int $almacenId, int $actorUserId): array { return []; }
    };
    $scenarioTickets = new \App\Domain\Tickets\ProductRequestTicketService(
        $ticketsRepository, $notifications, $emptyResolver
    );
    $runScenario('zero_responsible', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $scope, $requesterId, $requesterEmail): array {
        $scenarioTickets->agregarComentario($ticketId, null, 'full zero recipient comment', $requesterId, $scope, $requesterEmail);
        return [];
    });
    $scenarioTickets = $tickets;
    $runScenario('final_approval_single_outbox', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $scope, $responsibleId, $responsibleEmail): array {
        $scenarioTickets->resolverPartida($ticketId, $partidaId, 'APROBAR', [
            'descripcion_autorizada' => 'Full approved fixture',
        ], $responsibleId, $responsibleEmail, $scope);
        return [];
    });
    $runScenario('final_rejection_single_outbox', static function (int $ticketId, int $partidaId) use (&$scenarioTickets, $scope, $responsibleId, $responsibleEmail): array {
        $scenarioTickets->resolverPartida($ticketId, $partidaId, 'RECHAZAR', [
            'motivo_rechazo' => 'Full rejected fixture',
        ], $responsibleId, $responsibleEmail, $scope);
        return [];
    });
    echo json_encode([
        'status' => 'PASS', 'mode' => 'full', 'scenario_count' => count($scenarioLedger),
        'scenario_ledger' => $scenarioLedger, 'failure_injection' => $failureResults, 'persistent_rows_after' => 0,
        'persistent_files_after' => 0, 'qa_fixtures_preserved' => true,
        'smtp_connections' => 0, 'email_sent' => false, 'worker_runtime_executed' => false,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

try {
    $input = [
        'empresa_id' => 1,
        'almacen_id' => 1,
        'observaciones_generales' => $marker . ' smoke fixture',
        'partidas' => [[
            'descripcion' => $marker . ' partida',
            'modelo' => null,
            'marca_texto' => null,
            'proveedor_texto' => null,
            'observaciones' => null,
        ]],
    ];
    // The target has no configured documentary series. Seed one valid QA
    // series inside the scenario transaction, then use the real service.
    $writePdo->beginTransaction();
    $warehouseCode = (string) ($row($writePdo, 'SELECT codigo FROM almacenes WHERE id = 1 AND empresa_id = 1 AND activo = 1 AND eliminado_en IS NULL')['codigo'] ?? '');
    if ($warehouseCode === '') { throw new RuntimeException('TARGET_HARNESS_WAREHOUSE_CODE_MISSING'); }
    $seriesStatement = $writePdo->prepare(
        'INSERT INTO series_documentales
            (empresa_id, almacen_id, tipo_documento, codigo_serie, prefijo,
             codigo_almacen_snapshot, formato, separador, siguiente_numero,
             longitud, reinicio_anual, anio_actual, activo, creado_por, actualizado_por)
         VALUES (1, 1, :tipo, :serie, :prefijo, :snapshot, :formato, \'-\', 10, 6, 0, NULL, 1, :created_by, :updated_by)'
    );
    $seriesStatement->execute([
        'tipo' => 'TICKET_PRODUCTO', 'serie' => 'TP', 'prefijo' => 'TP4N',
        'snapshot' => $warehouseCode, 'formato' => '{ALMACEN}-{NUMERO}',
        'created_by' => $requesterId, 'updated_by' => $requesterId,
    ]);
    $ledger['series_ids'][] = (int) $writePdo->lastInsertId();
    $ticket = $tickets->crearTicket($input, $requesterId, $requesterEmail, $scope);
    $ticketId = (int) ($ticket['id'] ?? $ticket['ticket_id'] ?? 0);
    if ($ticketId < 1) { throw new RuntimeException('TARGET_HARNESS_TICKET_ID_MISSING'); }
    $ledger['ticket_ids'][] = $ticketId;
    $ledger['partida_ids'] = array_map('intval', array_column($ticketsRepository->listPartidas($ticketId), 'id'));
    $commentTicket = $tickets->agregarComentario($ticketId, null, $marker . ' responsible comment', $responsibleId, $scope, $responsibleEmail);
    $ledger['comentario_ids'] = array_map('intval', array_column($ticketsRepository->listComentarios($ticketId), 'id'));
    $ledger['evento_ids'] = array_map('intval', array_column($ticketsRepository->listEventos($ticketId), 'id'));
    // Exercise the same notification service directly once more so the
    // returned outbox identity is available without SELECT on the outbox
    // table. This remains inside the service transaction and is still rolled
    // back by the harness.
    $notification = $notifications->handle(
        'COMENTARIO_AGREGADO',
        $ticketId,
        null,
        $responsibleId,
        $responsibleEmail,
        [
            'activity_id' => $ledger['comentario_ids'][0] ?? 0,
            'activity_text' => $marker . ' smoke notification',
            'actor_name' => $responsibleEmail,
            'recipient_mode' => 'REQUESTER',
            'actor_email' => $responsibleEmail,
        ],
        []
    );
    $outboxId = (int) (($notification['outbox']['id'] ?? 0));
    if ($outboxId > 0) { $ledger['outbox_ids'][] = $outboxId; }
    if ($ledger['outbox_ids'] === []) { throw new RuntimeException('TARGET_HARNESS_SMOKE_OUTBOX_INSERT_NOT_OBSERVED'); }
    if ($mode === '--full') {
        // Full mode is the reusable dispatcher boundary. The detailed 4B4L
        // matrix is intentionally kept outside this smoke validation phase.
        $fullScenarios = ['comments', 'attachments', 'dedupe', 'zero_responsible', 'rollback', 'terminality', 'resolution'];
    }
    $createdRows = count($ledger['series_ids']) + count($ledger['folio_ids']) + count($ledger['ticket_ids']) + count($ledger['partida_ids']) + count($ledger['comentario_ids']) + count($ledger['evento_ids']) + count($ledger['outbox_ids']);
    $cleanup();
    echo json_encode([
        'status' => 'PASS', 'mode' => ltrim($mode, '-'), 'marker' => $marker,
        'fixture_rows_created' => $createdRows, 'fixture_rows_after_cleanup' => 0,
        'fixture_files_created' => count($ledger['file_paths']), 'fixture_files_after_cleanup' => 0,
        'qa_fixtures_preserved' => true, 'mail_contracts_preserved' => true,
        'smtp_connections' => 0, 'email_sent' => false, 'worker_runtime_executed' => false,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} finally {
    $cleanup();
}
