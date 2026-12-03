<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Tickets\ProductTicketEmailNotificationService;
use App\Infrastructure\Repositories\ProductRequestTicketRepository;
use App\Infrastructure\Repositories\SmtpQaFixtureIntentRepository;
use App\Support\SafeUpload;
use RuntimeException;

final class SmtpQaFixtureIntentService
{
    public const PHASE = 'CORREO-SMTP-QA-FIXTURE-INTENCION-1';
    public const ISOLATED_PHASE = 'CORREO-SMTP-QA-FIXTURE-INTENCION-2';
    public const LEGACY_RICH_PHASE = 'CORREO-SMTP-QA-RICH-FIXTURE-CONTRACT';
    public const RICH_PHASE = 'CORREO-SMTP-QA-RICH-FIXTURE-CONTRACT-V2';
    public const RICH_CONTRACT_VERSION = '2';
    public const RICH_ATTACHMENT_PHASE = 'CORREO-SMTP-QA-RICH-WITH-ATTACHMENT-CONTRACT-V1';
    public const RICH_ATTACHMENT_CONTRACT_VERSION = '1';
    public const RICH_ATTACHMENT_VARIANT = 'RICH_WITH_ATTACHMENT';
    private const RICH_RUN_ID_PATTERN = '/^rich-[a-f0-9]{32}$/D';
    public const MARKER = '[QA_FIXTURE:CORREO_SMTP]';

    public function __construct(
        private readonly ProductRequestTicketRepository $tickets,
        private readonly SmtpQaFixtureIntentRepository $qa,
        private readonly ProductTicketEmailNotificationService $notifications
    ) {
    }

    /** @return array<string, mixed> */
    public function audit(QaMailContext $context): array
    {
        $this->assertContext($context);
        $artifact = $this->qa->phaseArtifact(self::PHASE);
        $counts = $this->qa->counts(self::PHASE);

        return [
            'phase' => self::PHASE,
            'database' => $context->databaseName(),
            'audit_pass' => $artifact === null
                && $counts['eligible_count'] === 0
                && $counts['qa_fixture_count'] === 0,
            'artifact_exists' => $artifact !== null,
            'artifact' => $artifact === null ? null : $this->safeEvidence($artifact, $context),
            'tickets_count' => $counts['tickets_count'],
            'outbox_count' => $counts['outbox_count'],
            'eligible_count' => $counts['eligible_count'],
            'qa_fixture_count' => $counts['qa_fixture_count'],
            'protected' => $this->qa->protectedEvidence(),
            'processor_executed' => false,
            'smtp_connections' => 0,
            'emails_sent' => 0,
            'secret_resolutions' => 0,
        ];
    }

    /** @return array<string, mixed> */
    public function create(QaMailContext $context, string $confirmation): array
    {
        return $this->createForPhase($context, $confirmation, self::PHASE, true);
    }

    /** @return array<string, mixed> */
    public function createIsolated(QaMailContext $context, string $confirmation): array
    {
        return $this->createForPhase($context, $confirmation, self::ISOLATED_PHASE, false);
    }

    /** @return array<string, mixed> */
    public function createRich(QaMailContext $context, string $confirmation, ?string $runId = null): array
    {
        $this->assertContext($context);
        if ($context->fixtureKind() !== QaMailContext::RICH_TICKET_CREATED) {
            throw new QaMailValidationException('SMTP QA rich fixture context is required.');
        }
        if ($context->recipient() !== QaMailContext::RICH_RECIPIENT) {
            throw new QaMailValidationException('SMTP QA rich fixture recipient is not the authorized QA recipient.');
        }
        if ($confirmation !== 'YES') {
            throw new QaMailValidationException('SMTP QA fixture creation confirmation is required.');
        }
        $runId = $runId === null ? self::generateRichRunId() : trim($runId);
        if (!self::isValidRichRunId($runId)) {
            throw new QaMailValidationException('SMTP QA rich fixture run_id is invalid.');
        }

        return $this->qa->withCreationLock(function () use ($context, $runId): array {
            return $this->qa->transactional(function () use ($context, $runId): array {
                if ($this->qa->phaseArtifact(self::RICH_PHASE, $runId) !== null) {
                    throw new RuntimeException('SMTP QA rich fixture run_id already exists; rerun refused.');
                }

                $scope = $this->qa->richFixtureScope();
                $catalog = $this->qa->richFixtureCatalog();
                $folio = $this->qa->nextFolio();
                $ticketId = $this->tickets->createTicket([
                    'folio' => $folio,
                    'empresa_id' => $scope['company_id'],
                    'almacen_id' => $scope['warehouse_id'],
                    'solicitante_usuario_id' => $scope['user_id'],
                    'estado' => 'EN_REVISION',
                    'observaciones_generales' => self::MARKER,
                    'total_partidas' => 1,
                    'partidas_en_revision' => 1,
                    'partidas_aprobadas' => 0,
                    'partidas_rechazadas' => 0,
                ]);
                $this->tickets->createPartida($ticketId, 1, [
                    'estado' => 'EN_REVISION',
                    'modelo' => 'QA-MOD-001',
                    'marca_texto' => 'Marca QA',
                    'descripcion' => 'Analizador QA para correo',
                    'proveedor_id' => null,
                    'proveedor_texto' => 'Proveedor QA',
                    'unidad_sat_id' => $catalog['unidad_sat_id'],
                    'clave_sat_id' => $catalog['clave_sat_id'],
                    'moneda_id' => $catalog['moneda_id'],
                    'costo_sugerido' => '324.00',
                    'peso' => '1.23',
                    'lleva_serie' => 1,
                    'observaciones' => 'Partida generada exclusivamente para prueba visual de correo QA.',
                ]);
                $this->tickets->insertEvent(
                    $ticketId,
                    null,
                    $scope['user_id'],
                    'TICKET_CREADO',
                    'Fixture QA rico para una única intención SMTP controlada.',
                    [
                        'qa_phase' => self::RICH_PHASE,
                        'qa_run_id' => $runId,
                        'contract_version' => self::RICH_CONTRACT_VERSION,
                        'qa_no_send' => true,
                    ]
                );

                $line = $this->tickets->listPartidas($ticketId)[0] ?? null;
                if (!is_array($line)) {
                    throw new RuntimeException('SMTP QA rich fixture line could not be read back.');
                }
                $line['unidad_sat_codigo'] = $line['unidad_sat_clave'] ?? null;
                $line['clave_sat_codigo'] = $line['clave_sat_clave'] ?? null;
                if (!self::isCompleteRichLine($line)) {
                    throw new RuntimeException('SMTP QA rich fixture line data is incomplete.');
                }

                $notification = $this->notifications->handleQa(
                    'TICKET_CREADO',
                    $ticketId,
                    null,
                    $scope['user_id'],
                    $context,
                    [$line]
                );
                if (($notification['notification_enqueued'] ?? false) !== true
                    || ($notification['notification_reason'] ?? '') !== 'pending_created'
                    || !is_array($notification['outbox'] ?? null)
                ) {
                    throw new RuntimeException('SMTP QA rich outbox intention was not created.');
                }

                $artifact = $this->qa->phaseArtifact(self::RICH_PHASE, $runId);
                if (!is_array($artifact)) {
                    throw new RuntimeException('SMTP QA rich artifact could not be verified.');
                }
                $evidence = $this->safeEvidence($artifact, $context);
                $relations = $this->qa->relationCounts($ticketId);
                if ($relations['lines'] !== 1 || $relations['attachments'] !== 0
                    || $relations['comments'] !== 0 || $relations['events'] !== 1
                    || $relations['outbox'] !== 1
                ) {
                    throw new RuntimeException('SMTP QA rich fixture relation invariant failed.');
                }

                return [
                    'phase' => self::RICH_PHASE,
                    'contract_version' => self::RICH_CONTRACT_VERSION,
                    'run_id' => $runId,
                    'created' => true,
                    'artifact' => $evidence,
                    'scope' => [
                        'warehouse_code' => $scope['warehouse_code'],
                        'warehouse_name' => $scope['warehouse_name'],
                    ],
                    'line' => [
                        'description' => $line['descripcion'] ?? null,
                        'modelo' => $line['modelo'] ?? null,
                        'marca' => $line['marca_texto'] ?? null,
                        'proveedor' => $line['proveedor_texto'] ?? null,
                        'costo' => $line['costo_sugerido'] ?? null,
                        'peso' => $line['peso'] ?? null,
                        'lleva_serie' => $line['lleva_serie'] ?? null,
                    ],
                    'relations' => $relations,
                    'processor_executed' => false,
                    'smtp_connections' => 0,
                    'emails_sent' => 0,
                ];
            });
        });
    }

    /** @return array<string, mixed> */
    public function createRichWithAttachment(
        QaMailContext $context,
        string $confirmation,
        ?string $runId = null
    ): array {
        $this->assertContext($context);
        if ($context->fixtureKind() !== QaMailContext::RICH_TICKET_CREATED) {
            throw new QaMailValidationException('SMTP QA rich fixture context is required.');
        }
        if ($context->recipient() !== QaMailContext::RICH_RECIPIENT) {
            throw new QaMailValidationException('SMTP QA rich fixture recipient is not the authorized QA recipient.');
        }
        if ($confirmation !== 'YES') {
            throw new QaMailValidationException('SMTP QA fixture creation confirmation is required.');
        }
        $runId = $runId === null ? self::generateRichRunId() : trim($runId);
        if (!self::isValidRichRunId($runId)) {
            throw new QaMailValidationException('SMTP QA rich fixture run_id is invalid.');
        }

        return $this->qa->withCreationLock(function () use ($context, $runId): array {
            return $this->qa->transactional(function () use ($context, $runId): array {
                if ($this->qa->phaseArtifact(self::RICH_ATTACHMENT_PHASE, $runId) !== null) {
                    throw new RuntimeException('SMTP QA rich attachment fixture run_id already exists; rerun refused.');
                }

                $scope = $this->qa->richFixtureScope();
                $catalog = $this->qa->richFixtureCatalog();
                $folio = $this->qa->nextFolio();
                $ticketId = $this->tickets->createTicket([
                    'folio' => $folio,
                    'empresa_id' => $scope['company_id'],
                    'almacen_id' => $scope['warehouse_id'],
                    'solicitante_usuario_id' => $scope['user_id'],
                    'estado' => 'EN_REVISION',
                    'observaciones_generales' => self::MARKER,
                    'total_partidas' => 1,
                    'partidas_en_revision' => 1,
                    'partidas_aprobadas' => 0,
                    'partidas_rechazadas' => 0,
                ]);
                $this->tickets->createPartida($ticketId, 1, [
                    'estado' => 'EN_REVISION',
                    'modelo' => 'QA-MOD-001',
                    'marca_texto' => 'Marca QA',
                    'descripcion' => 'Analizador QA para correo',
                    'proveedor_id' => null,
                    'proveedor_texto' => 'Proveedor QA',
                    'unidad_sat_id' => $catalog['unidad_sat_id'],
                    'clave_sat_id' => $catalog['clave_sat_id'],
                    'moneda_id' => $catalog['moneda_id'],
                    'costo_sugerido' => '324.00',
                    'peso' => '1.23',
                    'lleva_serie' => 1,
                    'observaciones' => 'Partida generada exclusivamente para prueba visual de correo QA.',
                ]);

                $temporaryPath = tempnam(sys_get_temp_dir(), 'r_erp_qa_xml_');
                if (!is_string($temporaryPath)) {
                    throw new RuntimeException('SMTP QA attachment temporary file could not be created.');
                }
                $storedPath = null;
                try {
                    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?><qa-mail-attachment>R-ERP QA</qa-mail-attachment>";
                    if (file_put_contents($temporaryPath, $xml) !== strlen($xml)) {
                        throw new RuntimeException('SMTP QA attachment content could not be written.');
                    }
                    $metadata = (new SafeUpload())->storeTicketAttachment([
                        'name' => 'qa_mail_visual_attachment.xml',
                        'tmp_name' => $temporaryPath,
                        'size' => strlen($xml),
                        'error' => UPLOAD_ERR_OK,
                        'type' => 'application/xml',
                    ], $ticketId);
                    $storedPath = BASE_PATH . '/storage/' . $metadata['ruta_relativa'];
                    $attachmentId = $this->tickets->agregarAdjunto(
                        $ticketId,
                        null,
                        $scope['user_id'],
                        $metadata
                    );
                } catch (\Throwable $exception) {
                    if (is_string($storedPath) && is_file($storedPath)) {
                        unlink($storedPath);
                    }
                    throw $exception;
                } finally {
                    if (is_file($temporaryPath)) {
                        unlink($temporaryPath);
                    }
                }

                $line = $this->tickets->listPartidas($ticketId)[0] ?? null;
                if (!is_array($line)) {
                    throw new RuntimeException('SMTP QA rich attachment fixture line could not be read back.');
                }
                $line['unidad_sat_codigo'] = $line['unidad_sat_clave'] ?? null;
                $line['clave_sat_codigo'] = $line['clave_sat_clave'] ?? null;
                if (!self::isCompleteRichLine($line)) {
                    throw new RuntimeException('SMTP QA rich attachment fixture line data is incomplete.');
                }
                $relationsBeforeOutbox = $this->qa->relationCounts($ticketId);
                if ($relationsBeforeOutbox['lines'] !== 1 || $relationsBeforeOutbox['attachments'] !== 1
                    || $relationsBeforeOutbox['comments'] !== 0 || $relationsBeforeOutbox['events'] !== 0
                    || $relationsBeforeOutbox['outbox'] !== 0
                ) {
                    throw new RuntimeException('SMTP QA rich attachment pre-outbox invariant failed.');
                }

                $this->tickets->insertEvent(
                    $ticketId,
                    null,
                    $scope['user_id'],
                    'TICKET_CREADO',
                    'Fixture QA rico con adjunto para una única intención SMTP controlada.',
                    [
                        'qa_phase' => self::RICH_ATTACHMENT_PHASE,
                        'qa_run_id' => $runId,
                        'contract_version' => self::RICH_ATTACHMENT_CONTRACT_VERSION,
                        'qa_variant' => self::RICH_ATTACHMENT_VARIANT,
                        'qa_no_send' => true,
                        'attachment_id' => $attachmentId,
                    ]
                );

                $notification = $this->notifications->handleQa(
                    'TICKET_CREADO',
                    $ticketId,
                    null,
                    $scope['user_id'],
                    $context,
                    [$line],
                    self::RICH_ATTACHMENT_VARIANT
                );
                if (($notification['notification_enqueued'] ?? false) !== true
                    || ($notification['notification_reason'] ?? '') !== 'pending_created'
                    || !is_array($notification['outbox'] ?? null)
                ) {
                    throw new RuntimeException('SMTP QA rich attachment outbox intention was not created.');
                }

                $artifact = $this->qa->phaseArtifact(self::RICH_ATTACHMENT_PHASE, $runId);
                if (!is_array($artifact)) {
                    throw new RuntimeException('SMTP QA rich attachment artifact could not be verified.');
                }
                $evidence = $this->safeEvidence($artifact, $context, true);
                $relations = $this->qa->relationCounts($ticketId);
                if ($relations['lines'] !== 1 || $relations['attachments'] !== 1
                    || $relations['comments'] !== 0 || $relations['events'] !== 1
                    || $relations['outbox'] !== 1
                ) {
                    throw new RuntimeException('SMTP QA rich attachment fixture relation invariant failed.');
                }

                return [
                    'phase' => self::RICH_ATTACHMENT_PHASE,
                    'contract_version' => self::RICH_ATTACHMENT_CONTRACT_VERSION,
                    'variant' => self::RICH_ATTACHMENT_VARIANT,
                    'run_id' => $runId,
                    'created' => true,
                    'artifact' => $evidence,
                    'attachment' => [
                        'id' => $attachmentId,
                        'filename' => 'qa_mail_visual_attachment.xml',
                        'mime' => 'application/xml',
                    ],
                    'scope' => [
                        'warehouse_code' => $scope['warehouse_code'],
                        'warehouse_name' => $scope['warehouse_name'],
                    ],
                    'relations' => $relations,
                    'processor_executed' => false,
                    'smtp_connections' => 0,
                    'emails_sent' => 0,
                ];
            });
        });
    }

    public static function generateRichRunId(): string
    {
        return 'rich-' . bin2hex(random_bytes(16));
    }

    public static function isValidRichRunId(string $runId): bool
    {
        return preg_match(self::RICH_RUN_ID_PATTERN, trim($runId)) === 1;
    }

    /** @param array<string, mixed> $line */
    public static function isCompleteRichLine(array $line): bool
    {
        foreach ([
            'descripcion',
            'modelo',
            'marca_texto',
            'proveedor_texto',
            'clave_sat_codigo',
            'clave_sat_descripcion',
            'unidad_sat_codigo',
            'unidad_sat_nombre',
            'moneda_codigo',
            'moneda_nombre',
            'costo_sugerido',
            'peso',
            'observaciones',
        ] as $field) {
            if (trim((string) ($line[$field] ?? '')) === '') {
                return false;
            }
        }

        return in_array($line['lleva_serie'] ?? null, [0, 1, '0', '1'], true);
    }

    /** @return array<string, mixed> */
    private function createForPhase(
        QaMailContext $context,
        string $confirmation,
        string $phase,
        bool $requireEmptyEligibleQueue
    ): array
    {
        $this->assertContext($context);
        if ($confirmation !== 'YES') {
            throw new QaMailValidationException('SMTP QA fixture creation confirmation is required.');
        }

        return $this->qa->withCreationLock(function () use ($context, $phase, $requireEmptyEligibleQueue): array {
            return $this->qa->transactional(function () use ($context, $phase, $requireEmptyEligibleQueue): array {
                if ($this->qa->phaseArtifact($phase) !== null) {
                    throw new RuntimeException('SMTP QA phase artifact already exists; rerun refused.');
                }
                if ($requireEmptyEligibleQueue && $this->qa->eligibleCount() !== 0) {
                    throw new RuntimeException('SMTP QA fixture requires eligible_count=0 before creation.');
                }

                $scope = $this->qa->activeScope();
                $folio = $this->qa->nextFolio();
                $ticketId = $this->tickets->createTicket([
                    'folio' => $folio,
                    'empresa_id' => $scope['company_id'],
                    'almacen_id' => $scope['warehouse_id'],
                    'solicitante_usuario_id' => $scope['user_id'],
                    'estado' => 'EN_REVISION',
                    'observaciones_generales' => self::MARKER,
                    'total_partidas' => 0,
                    'partidas_en_revision' => 0,
                    'partidas_aprobadas' => 0,
                    'partidas_rechazadas' => 0,
                ]);
                $this->tickets->insertEvent(
                    $ticketId,
                    null,
                    $scope['user_id'],
                    'TICKET_CREADO',
                    'Fixture QA persistente para una única intención SMTP controlada.',
                    ['qa_phase' => $phase, 'qa_no_send' => true]
                );

                $relationsBefore = $this->qa->relationCounts($ticketId);
                if (
                    $relationsBefore['lines'] !== 0
                    || $relationsBefore['attachments'] !== 0
                    || $relationsBefore['comments'] !== 0
                    || $relationsBefore['events'] !== 1
                    || $relationsBefore['outbox'] !== 0
                ) {
                    throw new RuntimeException('SMTP QA ticket fixture relations are invalid.');
                }

                $notification = $this->notifications->handleQa(
                    'TICKET_CREADO',
                    $ticketId,
                    null,
                    $scope['user_id'],
                    $context
                );
                if (
                    ($notification['notification_enqueued'] ?? false) !== true
                    || ($notification['notification_reason'] ?? '') !== 'pending_created'
                    || !is_array($notification['outbox'] ?? null)
                ) {
                    throw new RuntimeException('SMTP QA outbox intention was not created.');
                }

                $artifact = $this->qa->phaseArtifact($phase);
                if (!is_array($artifact)) {
                    throw new RuntimeException('SMTP QA persisted artifact could not be verified.');
                }
                $evidence = $this->safeEvidence($artifact, $context);
                $relationsAfter = $this->qa->relationCounts($ticketId);
                if (
                    $relationsAfter['outbox'] !== 1
                    || ($requireEmptyEligibleQueue && $this->qa->eligibleCount() !== 1)
                ) {
                    throw new RuntimeException('SMTP QA final eligibility invariant failed.');
                }

                return [
                    'phase' => $phase,
                    'created' => true,
                    'artifact' => $evidence,
                    'relations' => $relationsAfter,
                    'eligible_count' => $this->qa->eligibleCount(),
                    'processor_executed' => false,
                    'smtp_connections' => 0,
                    'emails_sent' => 0,
                    'secret_resolutions' => 0,
                ];
            });
        });
    }

    private function assertContext(QaMailContext $context): void
    {
        $context->assertEvent('TICKET_CREADO');
        if ($this->qa->currentDatabaseName() !== $context->databaseName()) {
            throw new QaMailValidationException('SMTP QA active database does not match the validated context.');
        }
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function safeEvidence(array $row, QaMailContext $context, bool $requiresAttachment = false): array
    {
        $envelope = json_decode((string) ($row['cc_json'] ?? ''), true);
        if (!is_array($envelope)) {
            throw new RuntimeException('SMTP QA persisted envelope is invalid.');
        }
        $to = is_array($envelope['to'] ?? null) ? array_values($envelope['to']) : [];
        $cc = is_array($envelope['cc'] ?? null) ? array_values($envelope['cc']) : [];
        $bcc = is_array($envelope['bcc'] ?? null) ? array_values($envelope['bcc']) : [];
        $ticketId = (int) ($row['ticket_id'] ?? 0);
        $html = (string) ($row['html'] ?? '');
        $text = (string) ($row['text'] ?? '');
        $subject = (string) ($row['subject'] ?? '');
        $expectedDedupe = 'ticket:' . $ticketId . ':partida:null:evento:TICKET_CREADO';
        $folio = (string) ($row['folio'] ?? '');
        $canonicalCta = '/tickets/productos/folio/' . rawurlencode($folio);
        $legacyCta = '/tickets/productos/' . $ticketId;
        $richPresentationValid = $context->fixtureKind() !== QaMailContext::RICH_TICKET_CREATED
            || (str_contains($html, '>324.00<')
                && str_contains($html, '>1.23<')
                && !str_contains($html, '324.000000')
                && !str_contains($html, '1.230000'));
        $attachmentCopyValid = !$requiresAttachment
            || (str_contains($html, 'Este ticket tiene 1 archivo de soporte. Consulta el ticket para revisarlo.')
                && !str_contains($html, 'archivo(s)')
                && !str_contains($html, 'archivos de soporte'));

        if (
            $ticketId <= 0
            || $ticketId === 34
            || (string) ($row['folio'] ?? '') === 'QASMTP-000001'
            || (string) ($row['estado'] ?? '') !== 'EN_REVISION'
            || (string) ($row['observaciones_generales'] ?? '') !== self::MARKER
            || ($context->fixtureKind() === QaMailContext::BASIC_TICKET_CREATED
                && (int) ($row['total_partidas'] ?? -1) !== 0)
            || ($row['cancelado_at'] ?? null) !== null
            || (string) ($row['status'] ?? '') !== 'PENDIENTE'
            || (int) ($row['intentos'] ?? -1) !== 0
            || ($row['ultimo_intento_at'] ?? null) !== null
            || ($row['enviado_at'] ?? null) !== null
            || (string) ($row['evento'] ?? '') !== 'TICKET_CREADO'
            || (string) ($row['plantilla'] ?? '') !== 'ticket_created'
            || $to !== [$context->recipient()]
            || $cc !== []
            || $bcc !== []
            || (string) ($row['destinatario_email'] ?? '') !== $context->recipient()
            || (string) ($row['dedupe_key'] ?? '') !== $expectedDedupe
            || trim($subject) === ''
            || preg_match('/[\r\n]/', $subject) === 1
            || trim($html) === ''
            || trim($text) === ''
            || !str_contains($html, $canonicalCta)
            || str_contains($html, $legacyCta)
            || !$richPresentationValid
            || !$attachmentCopyValid
        ) {
            throw new RuntimeException('SMTP QA persisted artifact contract validation failed.');
        }

        [$local, $domain] = array_pad(explode('@', $context->recipient(), 2), 2, '');

        return [
            'ticket_id' => $ticketId,
            'folio' => (string) $row['folio'],
            'ticket_status' => (string) $row['estado'],
            'outbox_id' => (int) $row['outbox_id'],
            'outbox_status' => (string) $row['status'],
            'attempts' => (int) $row['intentos'],
            'template' => (string) $row['plantilla'],
            'dedupe_key' => (string) $row['dedupe_key'],
            'recipient_masked' => mb_substr($local, 0, 1, 'UTF-8') . '***@' . $domain,
            'recipient_domain' => $domain,
            'to_count' => count($to),
            'cc_count' => count($cc),
            'bcc_count' => count($bcc),
            'subject_bytes' => strlen($subject),
            'html_bytes' => strlen($html),
            'text_bytes' => strlen($text),
            'subject_sha256' => hash('sha256', $subject),
            'html_sha256' => hash('sha256', $html),
            'text_sha256' => hash('sha256', $text),
            'cta_present' => true,
        ];
    }
}
