<?php

declare(strict_types=1);

namespace App\Domain\Tickets;

use App\Domain\Folios\FolioValidationException;
use App\Domain\Scope\EffectiveScope;
use App\Infrastructure\Repositories\ProductRequestTicketRepository;
use App\Support\SafeUpload;
use PDOException;
use Throwable;

final class ProductRequestTicketService
{
    private const MAX_PARTIDAS = 50;
    private const TICKET_EN_REVISION = 'EN_REVISION';
    private const TICKET_RESUELTO_PARCIAL = 'RESUELTO_PARCIAL';
    private const TICKET_APROBADO = 'APROBADO';
    private const TICKET_RECHAZADO = 'RECHAZADO';
    private const TICKET_CANCELADO = 'CANCELADO';
    private const PARTIDA_EN_REVISION = 'EN_REVISION';
    private const PARTIDA_APROBADA = 'APROBADA';
    private const PARTIDA_RECHAZADA = 'RECHAZADA';

    public function __construct(
        private readonly ProductRequestTicketRepository $tickets,
        private readonly ?ProductTicketEmailNotificationService $notifications = null,
        private readonly ?ResponsibleRecipientResolverInterface $responsibleRecipients = null
    )
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function crearTicket(
        array $input,
        int $usuarioId,
        ?string $actorEmail = null,
        ?EffectiveScope $scope = null
    ): array
    {
        $request = $this->validateTicketInput($input, $usuarioId);
        $storedPaths = [];

        try {
            $ticket = $this->transactional(function () use (
                $request,
                &$storedPaths,
                $scope,
                $usuarioId,
                $actorEmail
            ): array {
                $this->assertScope($scope, $request['empresa_id'], $request['almacen_id']);
                $this->assertActiveUser($request['solicitante_usuario_id']);
                $this->assertCompany($request['empresa_id']);
                $this->assertWarehouseScope(
                    $request['empresa_id'],
                    $request['almacen_id']
                );

                $folio = $this->tickets->emitProductTicketFolio(
                    $request['empresa_id'],
                    $request['almacen_id'],
                    $request['solicitante_usuario_id']
                );

                $ticketId = $this->tickets->createTicket([
                    'folio' => $folio['folio'],
                    'empresa_id' => $request['empresa_id'],
                    'almacen_id' => $request['almacen_id'],
                    'solicitante_usuario_id' => $request['solicitante_usuario_id'],
                    'estado' => self::TICKET_EN_REVISION,
                    'observaciones_generales' => $request['observaciones_generales'],
                    'total_partidas' => count($request['partidas']),
                    'partidas_en_revision' => count($request['partidas']),
                    'partidas_aprobadas' => 0,
                    'partidas_rechazadas' => 0,
                ]);

                $this->tickets->insertEvent(
                    $ticketId,
                    null,
                    $request['solicitante_usuario_id'],
                    'TICKET_CREADO',
                    'Ticket documental de solicitud de alta de productos creado.',
                    ['folio' => $folio['folio']]
                );

                foreach ($request['partidas'] as $index => $partida) {
                    $partidaId = $this->tickets->createPartida(
                        $ticketId,
                        $index + 1,
                        $partida
                    );
                    $this->tickets->insertEvent(
                        $ticketId,
                        $partidaId,
                        $request['solicitante_usuario_id'],
                        'PARTIDA_AGREGADA',
                        'Partida documental agregada al ticket.',
                        ['numero_partida' => $index + 1]
                    );
                }

                foreach ($request['adjuntos'] as $file) {
                    $metadata = (new SafeUpload())->storeTicketAttachment($file, $ticketId);
                    $storedPaths[] = BASE_PATH . '/storage/' . $metadata['ruta_relativa'];
                    $attachmentId = $this->tickets->agregarAdjunto(
                        $ticketId,
                        null,
                        $request['solicitante_usuario_id'],
                        $metadata
                    );

                    $this->tickets->insertEvent(
                        $ticketId,
                        null,
                        $request['solicitante_usuario_id'],
                        'ADJUNTO_CARGADO',
                        'Adjunto documental inicial cargado al crear el ticket.',
                        [
                            'adjunto_id' => $attachmentId,
                            'nombre_original' => $metadata['nombre_original'],
                            'mime' => $metadata['mime'],
                            'tamano_bytes' => $metadata['tamano_bytes'],
                        ]
                    );
                }

                $ticket = $this->obtenerTicketOrFail($ticketId, $scope);
                $ticket['notification'] = $this->notify(
                    'TICKET_CREADO',
                    $ticketId,
                    null,
                    $usuarioId,
                    $actorEmail,
                    [],
                    $ticket
                );

                return $ticket;
            });

            return $ticket;
        } catch (Throwable $exception) {
            foreach (array_unique($storedPaths) as $path) {
                if (is_string($path) && is_file($path)) {
                    unlink($path);
                }
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function resolverPartida(
        int $ticketId,
        int $partidaId,
        string $accion,
        array $input,
        int $usuarioId,
        ?string $actorEmail = null,
        ?EffectiveScope $scope = null
    ): array {
        $ticketId = $this->positiveIdValue($ticketId, 'ticket_id');
        $partidaId = $this->positiveIdValue($partidaId, 'partida_id');
        $usuarioId = $this->positiveIdValue($usuarioId, 'usuario_id');
        $accion = strtoupper(trim($accion));

        if (!in_array($accion, ['APROBAR', 'RECHAZAR'], true)) {
            throw new ProductRequestTicketValidationException([
                'accion' => 'La acción debe ser APROBAR o RECHAZAR.',
            ]);
        }

        $comment = $this->nullableText($input, 'comentario_resolucion', 1000);
        $rejectReason = $this->nullableText($input, 'motivo_rechazo', 1000);

        if ($comment === false) {
            throw new ProductRequestTicketValidationException([
                'comentario_resolucion' =>
                    'El comentario admite hasta 1000 caracteres.',
            ]);
        }

        if ($rejectReason === false) {
            throw new ProductRequestTicketValidationException([
                'motivo_rechazo' => 'El motivo admite hasta 1000 caracteres.',
            ]);
        }

        if ($accion === 'RECHAZAR' && $rejectReason === null) {
            throw new ProductRequestTicketValidationException([
                'motivo_rechazo' => 'El motivo de rechazo es obligatorio.',
            ]);
        }

        $ticket = $this->transactional(function () use (
            $ticketId,
            $partidaId,
            $accion,
            $input,
            $comment,
            $rejectReason,
            $usuarioId,
            $scope,
            $actorEmail
        ): array {
            $this->assertActiveUser($usuarioId);
            $ticket = $this->assertTicketForUpdate($ticketId, $scope);
            $partida = $this->assertPartidaForUpdate($ticketId, $partidaId);

            if ((string) $ticket['estado'] === self::TICKET_CANCELADO) {
                throw new ProductRequestTicketValidationException([
                    'ticket_id' => 'No se puede resolver un ticket cancelado.',
                ]);
            }

            if ((string) $partida['estado'] !== self::PARTIDA_EN_REVISION) {
                throw new ProductRequestTicketValidationException([
                    'partida_id' => 'La partida ya fue resuelta.',
                ]);
            }

            $authorizedData = $accion === 'APROBAR'
                ? $this->validateAuthorizedApprovalData($input, $partida)
                : null;

            $newState = $accion === 'APROBAR'
                ? self::PARTIDA_APROBADA
                : self::PARTIDA_RECHAZADA;
            $event = $accion === 'APROBAR'
                ? 'PARTIDA_APROBADA'
                : 'PARTIDA_RECHAZADA';

            $this->tickets->updatePartidaResolution(
                $partidaId,
                $newState,
                $usuarioId,
                $comment,
                $accion === 'APROBAR' ? null : $rejectReason,
                $authorizedData
            );
            $this->recalculateTicket($ticketId);
            $this->tickets->insertEvent(
                $ticketId,
                $partidaId,
                $usuarioId,
                $event,
                $accion === 'APROBAR'
                    ? 'Partida aprobada documentalmente.'
                    : 'Partida rechazada documentalmente.',
                [
                    'estado' => $newState,
                    'motivo_rechazo' => $accion === 'APROBAR'
                        ? null
                        : $rejectReason,
                    'datos_autorizados' => $authorizedData,
                ]
            );

            $ticket = $this->obtenerTicketOrFail($ticketId, $scope);
            $ticketState = (string) ($ticket['estado'] ?? '');
            $eventNotifications = [];
            if ($ticketState === self::TICKET_RESUELTO_PARCIAL) {
                $eventNotifications[] = $this->notify(
                    'TICKET_RESUELTO_PARCIAL',
                    $ticketId,
                    null,
                    $usuarioId,
                    $actorEmail,
                    [],
                    $ticket
                );
            } elseif (in_array($ticketState, [self::TICKET_APROBADO, self::TICKET_RECHAZADO], true)) {
                $eventNotifications[] = $this->notify(
                    'TICKET_RESUELTO_TOTAL',
                    $ticketId,
                    null,
                    $usuarioId,
                    $actorEmail,
                    [],
                    $ticket
                );
            } elseif ($event === 'PARTIDA_RECHAZADA') {
                $eventNotifications[] = $this->notify(
                    $event,
                    $ticketId,
                    $partidaId,
                    $usuarioId,
                    $actorEmail,
                    [],
                    $ticket
                );
            }
            $ticket['notifications'] = $eventNotifications;

            return $ticket;
        });

        return $ticket;
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelarTicket(
        int $ticketId,
        string $motivo,
        int $usuarioId,
        ?string $actorEmail = null,
        ?EffectiveScope $scope = null
    ): array {
        $ticketId = $this->positiveIdValue($ticketId, 'ticket_id');
        $usuarioId = $this->positiveIdValue($usuarioId, 'usuario_id');
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw new ProductRequestTicketValidationException([
                'motivo' => 'El motivo de cancelación es obligatorio.',
            ]);
        }
        if ($this->length($motivo) > 1000) {
            throw new ProductRequestTicketValidationException([
                'motivo' => 'El motivo admite hasta 1000 caracteres.',
            ]);
        }

        $ticket = $this->transactional(function () use (
            $ticketId,
            $motivo,
            $usuarioId,
            $scope,
            $actorEmail
        ): array {
            $this->assertActiveUser($usuarioId);
            $ticket = $this->assertTicketForUpdate($ticketId, $scope);

            if ((string) $ticket['estado'] === self::TICKET_CANCELADO) {
                throw new ProductRequestTicketValidationException([
                    'ticket_id' => 'El ticket ya está cancelado.',
                ]);
            }

            foreach ($this->tickets->listPartidas($ticketId) as $partida) {
                if (in_array((string) ($partida['estado'] ?? ''), [
                    self::PARTIDA_APROBADA,
                    self::PARTIDA_RECHAZADA,
                ], true)) {
                    throw new ProductRequestTicketValidationException([
                        'ticket_id' => 'No se puede cancelar un ticket con partidas resueltas.',
                    ]);
                }
            }

            $this->tickets->cancelTicket($ticketId, $motivo, $usuarioId);
            $this->tickets->insertEvent(
                $ticketId,
                null,
                $usuarioId,
                'TICKET_CANCELADO',
                'Ticket documental cancelado.',
                ['motivo' => $motivo]
            );

            $ticket = $this->obtenerTicketOrFail($ticketId, $scope);
            $ticket['notification'] = $this->notify(
                'TICKET_CANCELADO',
                $ticketId,
                null,
                $usuarioId,
                $actorEmail,
                [],
                $ticket
            );

            return $ticket;
        });

        return $ticket;
    }

    /**
     * @return array<string, mixed>
     */
    public function agregarComentario(
        int $ticketId,
        ?int $partidaId,
        string $comentario,
        int $usuarioId,
        ?EffectiveScope $scope = null,
        ?string $actorEmail = null
    ): array {
        $ticketId = $this->positiveIdValue($ticketId, 'ticket_id');
        $usuarioId = $this->positiveIdValue($usuarioId, 'usuario_id');
        $partidaId = $partidaId === null
            ? null
            : $this->positiveIdValue($partidaId, 'partida_id');
        $comentario = trim($comentario);

        if ($comentario === '') {
            throw new ProductRequestTicketValidationException([
                'comentario' => 'El comentario es obligatorio.',
            ]);
        }

        if ($this->length($comentario) > 2000) {
            throw new ProductRequestTicketValidationException([
                'comentario' => 'El comentario admite hasta 2000 caracteres.',
            ]);
        }

        $actorEmail ??= $this->tickets->findActiveUserEmail($usuarioId);

        return $this->transactional(function () use (
            $ticketId,
            $partidaId,
            $comentario,
            $usuarioId,
            $scope,
            $actorEmail
        ): array {
            $this->assertActiveUser($usuarioId);
            $ticket = $this->assertTicketForUpdate($ticketId, $scope);

            if ((string) ($ticket['estado'] ?? '') === self::TICKET_CANCELADO) {
                throw new ProductRequestTicketValidationException([
                    'ticket_id' => 'No se pueden agregar comentarios a un ticket cancelado.',
                ]);
            }

            if ($partidaId !== null) {
                $this->assertPartidaForUpdate($ticketId, $partidaId);
            }

            $commentId = $this->tickets->agregarComentario(
                $ticketId,
                $partidaId,
                $usuarioId,
                $comentario
            );
            $this->tickets->insertEvent(
                $ticketId,
                $partidaId,
                $usuarioId,
                'COMENTARIO_AGREGADO',
                $partidaId === null
                    ? 'Comentario documental agregado al ticket.'
                    : 'Comentario documental agregado a la partida.',
                ['alcance' => $partidaId === null ? 'ticket' : 'partida']
            );

            $this->notify(
                'COMENTARIO_AGREGADO',
                $ticketId,
                $partidaId,
                $usuarioId,
                $actorEmail,
                [
                    'activity_id' => $commentId,
                    'activity_text' => $comentario,
                    'actor_name' => $actorEmail,
                    'recipient_mode' => (int) ($ticket['solicitante_usuario_id'] ?? 0) === $usuarioId
                        ? 'RESPONSIBLES'
                        : 'REQUESTER',
                ],
                $ticket
            );

            return $this->obtenerTicketOrFail($ticketId, $scope);
        });
    }

    /**
     * @param array<string, mixed> $file
     * @return array<string, mixed>
     */
    public function agregarAdjunto(
        int $ticketId,
        ?int $partidaId,
        array $file,
        int $usuarioId,
        ?EffectiveScope $scope = null,
        ?string $actorEmail = null
    ): array {
        $ticketId = $this->positiveIdValue($ticketId, 'ticket_id');
        $usuarioId = $this->positiveIdValue($usuarioId, 'usuario_id');
        $partidaId = $partidaId === null
            ? null
            : $this->positiveIdValue($partidaId, 'partida_id');
        $actorEmail ??= $this->tickets->findActiveUserEmail($usuarioId);
        $storedPath = null;

        try {
            return $this->transactional(function () use (
                $ticketId,
                $partidaId,
                $file,
                $usuarioId,
                $scope,
                &$storedPath,
                $actorEmail
            ): array {
                $this->assertActiveUser($usuarioId);
                $ticket = $this->assertTicketForUpdate($ticketId, $scope);

                if ((string) ($ticket['estado'] ?? '') === self::TICKET_CANCELADO) {
                    throw new ProductRequestTicketValidationException([
                        'ticket_id' => 'No se pueden agregar adjuntos a un ticket cancelado.',
                    ]);
                }

                if ($partidaId !== null) {
                    $this->assertPartidaForUpdate($ticketId, $partidaId);
                }

                $metadata = (new SafeUpload())->storeTicketAttachment($file, $ticketId);
                $storedPath = BASE_PATH . '/storage/' . $metadata['ruta_relativa'];
                $attachmentId = $this->tickets->agregarAdjunto(
                    $ticketId,
                    $partidaId,
                    $usuarioId,
                    $metadata
                );

                $this->tickets->insertEvent(
                    $ticketId,
                    $partidaId,
                    $usuarioId,
                    'ADJUNTO_CARGADO',
                    'Adjunto documental cargado al ticket.',
                    [
                        'adjunto_id' => $attachmentId,
                        'nombre_original' => $metadata['nombre_original'],
                        'mime' => $metadata['mime'],
                        'tamano_bytes' => $metadata['tamano_bytes'],
                    ]
                );

                $this->notify(
                    'ADJUNTO_CARGADO',
                    $ticketId,
                    $partidaId,
                    $usuarioId,
                    $actorEmail,
                    [
                        'activity_id' => $attachmentId,
                        'activity_filename' => $metadata['nombre_original'],
                        'actor_name' => $actorEmail,
                        'recipient_mode' => (int) ($ticket['solicitante_usuario_id'] ?? 0) === $usuarioId
                            ? 'RESPONSIBLES'
                            : 'REQUESTER',
                    ],
                    $ticket
                );

                return $this->obtenerTicketOrFail($ticketId, $scope);
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath) && is_file($storedPath)) {
                unlink($storedPath);
            }

            throw $exception;
        }
    }

    /**
     * @return array{body:string,mime:string,filename:string}
     */
    public function descargarAdjunto(
        int $ticketId,
        int $attachmentId,
        int $usuarioId,
        EffectiveScope $scope
    ): array {
        $ticketId = $this->positiveIdValue($ticketId, 'ticket_id');
        $attachmentId = $this->positiveIdValue($attachmentId, 'adjunto_id');
        $usuarioId = $this->positiveIdValue($usuarioId, 'usuario_id');
        $this->assertActiveUser($usuarioId);
        $attachment = $this->tickets->findAttachmentForDownload(
            $ticketId,
            $attachmentId,
            $scope
        );

        if ($attachment === null) {
            throw new ProductRequestTicketValidationException([
                'adjunto' => 'El adjunto no está disponible.',
            ]);
        }

        $relativePath = (string) ($attachment['ruta_relativa'] ?? '');
        $root = BASE_PATH . '/storage/private/tickets_productos';
        $rootReal = realpath($root);

        if (
            $relativePath === ''
            || str_contains($relativePath, "\0")
            || preg_match('~^[a-zA-Z]:[\\\\/]~', $relativePath) === 1
            || str_starts_with($relativePath, '/')
            || preg_match('~(^|[\\/])\.\.([\\/]|$)~', $relativePath) === 1
            || !str_starts_with(str_replace('\\', '/', $relativePath), 'private/tickets_productos/')
            || !is_string($rootReal)
        ) {
            throw new ProductRequestTicketValidationException([
                'adjunto' => 'El adjunto no está disponible.',
            ]);
        }

        $path = BASE_PATH . '/storage/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
        $pathReal = realpath($path);
        $rootPrefix = rtrim($rootReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        if (
            !is_string($pathReal)
            || !str_starts_with($pathReal, $rootPrefix)
            || !is_file($pathReal)
            || !is_readable($pathReal)
        ) {
            throw new ProductRequestTicketValidationException([
                'adjunto' => 'El adjunto no está disponible.',
            ]);
        }

        $size = filesize($pathReal);
        $expectedSize = (int) ($attachment['tamano_bytes'] ?? 0);
        $hash = hash_file('sha256', $pathReal);
        $expectedHash = (string) ($attachment['hash_sha256'] ?? '');
        $mime = (string) ($attachment['mime'] ?? '');
        $allowedMime = [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/xml',
            'text/xml',
        ];

        if (
            !is_int($size)
            || $size <= 0
            || $size > 5 * 1024 * 1024
            || $expectedSize !== $size
            || !is_string($hash)
            || !hash_equals($expectedHash, $hash)
            || !in_array($mime, $allowedMime, true)
        ) {
            throw new ProductRequestTicketValidationException([
                'adjunto' => 'El adjunto no está disponible.',
            ]);
        }

        $body = file_get_contents($pathReal);

        if (!is_string($body)) {
            throw new ProductRequestTicketValidationException([
                'adjunto' => 'El adjunto no está disponible.',
            ]);
        }

        return [
            'body' => $body,
            'mime' => $mime,
            'filename' => self::safeDownloadFilename((string) ($attachment['nombre_original'] ?? 'adjunto')),
        ];
    }

    private static function safeDownloadFilename(string $filename): string
    {
        $safeName = preg_replace('~[\x00-\x1F\x7F"\\\\/]+~u', '_', trim($filename));
        $safeName = is_string($safeName) ? trim($safeName, " .") : '';

        return $safeName === '' ? 'adjunto' : $safeName;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerTicket(
        int $ticketId,
        ?EffectiveScope $scope = null
    ): ?array
    {
        $ticketId = $this->positiveIdValue($ticketId, 'ticket_id');
        $ticket = $this->tickets->findTicketById($ticketId, $scope);

        if ($ticket === null) {
            return null;
        }

        return $this->normalizeTicket($ticketId, $ticket);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerTicketPorFolio(
        string $folio,
        ?EffectiveScope $scope = null
    ): ?array
    {
        $folio = trim($folio);

        if (
            strlen($folio) < 9
            || strlen($folio) > 30
            || preg_match('/^[A-Z0-9]+-[0-9]{6}$/D', $folio) !== 1
        ) {
            return null;
        }

        $ticket = $this->tickets->findTicketByFolio($folio, $scope);

        if ($ticket === null) {
            return null;
        }

        return $this->normalizeTicket((int) $ticket['id'], $ticket);
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function transactional(callable $operation): mixed
    {
        $ownsTransaction = $this->tickets->beginTransaction();

        try {
            $result = $operation();
            $this->tickets->commit($ownsTransaction);

            return $result;
        } catch (ProductRequestTicketValidationException $exception) {
            $this->tickets->rollBack($ownsTransaction);
            throw $exception;
        } catch (FolioValidationException $exception) {
            $this->tickets->rollBack($ownsTransaction);
            throw new ProductRequestTicketValidationException([
                'folio' => 'No fue posible emitir el folio documental.',
            ], $exception);
        } catch (PDOException $exception) {
            $this->tickets->rollBack($ownsTransaction);
            throw new ProductRequestTicketValidationException([
                'database' => 'No fue posible procesar el ticket documental.',
            ], $exception);
        } catch (Throwable $exception) {
            $this->tickets->rollBack($ownsTransaction);
            throw $exception;
        }
    }

    /**
     * @return array{notification_enqueued:bool,notification_reason:string,outbox:array<string,mixed>|null}
     */
    private function notify(
        string $event,
        int $ticketId,
        ?int $partidaId,
        int $actorUserId,
        ?string $actorEmail,
        array $activity = [],
        ?array $ticketContext = null
    ): array {
        if ($this->notifications === null) {
            return [
                'notification_enqueued' => false,
                'notification_reason' => 'notification_orchestrator_unavailable',
                'outbox' => null,
            ];
        }

        $responsibleEmails = [];
        if ($this->responsibleRecipients instanceof ResponsibleRecipientResolverInterface) {
            if (is_array($ticketContext)) {
                $responsibleEmails = $this->responsibleRecipients->emailsForTicketContext(
                    (int) ($ticketContext['empresa_id'] ?? 0),
                    (int) ($ticketContext['almacen_id'] ?? 0),
                    $actorUserId
                );
            }
        }

        return $this->notifications->handle(
            $event,
            $ticketId,
            $partidaId,
            $actorUserId,
            $actorEmail,
            array_merge($activity, ['actor_email' => $actorEmail]),
            $responsibleEmails
        );
    }

    private function assertScope(
        ?EffectiveScope $scope,
        int $companyId,
        int $warehouseId
    ): void {
        if (
            !$scope instanceof EffectiveScope
            || !ProductRequestTicketScopePolicy::allowsPair($scope, $companyId, $warehouseId)
        ) {
            throw new ProductRequestTicketValidationException([
                'alcance' => 'La empresa y el almacén no están disponibles para tu usuario.',
            ]);
        }
    }

    private function assertActiveUser(int $userId): void
    {
        if (!$this->tickets->activeUserExists($userId)) {
            throw new ProductRequestTicketValidationException([
                'usuario_id' => 'El usuario no existe o no está activo.',
            ]);
        }
    }

    private function assertCompany(int $companyId): void
    {
        if (!$this->tickets->activeCompanyExists($companyId)) {
            throw new ProductRequestTicketValidationException([
                'empresa_id' => 'La empresa no existe o no está activa.',
            ]);
        }
    }

    private function assertWarehouseScope(int $companyId, int $warehouseId): void
    {
        if (!$this->tickets->warehouseBelongsToCompany($companyId, $warehouseId)) {
            throw new ProductRequestTicketValidationException([
                'almacen_id' =>
                    'El almacén no existe, no está activo o no pertenece a la empresa.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function assertTicketForUpdate(
        int $ticketId,
        ?EffectiveScope $scope
    ): array
    {
        $ticket = $this->tickets->findTicketByIdForUpdate($ticketId, $scope);

        if ($ticket === null) {
            throw new ProductRequestTicketValidationException([
                'ticket_id' => 'El ticket no existe.',
            ]);
        }

        return $ticket;
    }

    /**
     * @return array<string, mixed>
     */
    private function assertPartidaForUpdate(int $ticketId, int $partidaId): array
    {
        $partida = $this->tickets->findPartidaByIdForUpdate($partidaId);

        if ($partida === null || (int) $partida['ticket_producto_id'] !== $ticketId) {
            throw new ProductRequestTicketValidationException([
                'partida_id' => 'La partida no existe o no pertenece al ticket.',
            ]);
        }

        return $partida;
    }

    private function recalculateTicket(int $ticketId): void
    {
        $counts = $this->tickets->countPartidasByState($ticketId);
        $state = $this->ticketStateFromCounts($counts);
        $this->tickets->updateTicketCounters($ticketId, $state, $counts);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $partida
     * @return array{
     *     clave_autorizada: string|null,
     *     descripcion_autorizada: string,
     *     unidad_sat_id_autorizada: int|null,
     *     clave_sat_id_autorizada: int|null
     * }
     */
    private function validateAuthorizedApprovalData(array $input, array $partida): array
    {
        $errors = [];
        $authorizedKey = $this->nullableText($input, 'clave_autorizada', 16);
        $authorizedDescription = $this->nullableText($input, 'descripcion_autorizada', 255);
        $authorizedUnitText = trim((string) ($input['unidad_sat_autorizada'] ?? ''));
        $authorizedSatKeyText = trim((string) ($input['clave_sat_autorizada'] ?? ''));
        $authorizedUnitId = $this->optionalPositiveId($input['unidad_sat_id_autorizada'] ?? null);
        $authorizedSatKeyId = $this->optionalPositiveId($input['clave_sat_id_autorizada'] ?? null);

        if ($authorizedKey === false) {
            $errors['clave_autorizada'] = 'La clave autorizada admite hasta 16 caracteres.';
        } elseif ($authorizedKey !== null && preg_match('/^[A-Za-z0-9._-]{1,16}$/', $authorizedKey) !== 1) {
            $errors['clave_autorizada'] = 'La clave autorizada solo admite letras, números, guion, punto y guion bajo.';
        }

        if ($authorizedDescription === false) {
            $errors['descripcion_autorizada'] = 'La descripción autorizada admite hasta 255 caracteres.';
        }

        $description = $authorizedDescription ?? trim((string) ($partida['descripcion'] ?? ''));

        if ($description === '') {
            $errors['descripcion_autorizada'] = 'La descripción autorizada es obligatoria.';
        } elseif ($this->length($description) > 255) {
            $errors['descripcion_autorizada'] = 'La descripción autorizada admite hasta 255 caracteres.';
        }

        if ($authorizedUnitText !== '') {
            $resolved = $this->tickets->resolveActiveSatUnit($authorizedUnitText);

            if ($resolved['status'] === 'found' && $resolved['id'] !== null) {
                $authorizedUnitId = (int) $resolved['id'];
            } elseif ($resolved['status'] === 'ambiguous') {
                $errors['unidad_sat_autorizada'] = 'La unidad SAT autorizada es ambigua; escribe una clave más específica.';
            } else {
                $errors['unidad_sat_autorizada'] = 'Selecciona una unidad SAT autorizada válida del catálogo.';
            }
        } elseif ($authorizedUnitId === false) {
            $errors['unidad_sat_autorizada'] = 'La unidad SAT autorizada debe ser un identificador válido.';
        } elseif ($authorizedUnitId !== null && $this->tickets->activeSatUnitById($authorizedUnitId) === null) {
            $errors['unidad_sat_autorizada'] = 'Selecciona una unidad SAT autorizada válida del catálogo.';
        } elseif ($authorizedUnitId === null && isset($partida['unidad_sat_id']) && (int) $partida['unidad_sat_id'] > 0) {
            $authorizedUnitId = (int) $partida['unidad_sat_id'];
        }

        if ($authorizedSatKeyText !== '') {
            $resolved = $this->tickets->resolveActiveSatKey($authorizedSatKeyText);

            if ($resolved['status'] === 'found' && $resolved['id'] !== null) {
                $authorizedSatKeyId = (int) $resolved['id'];
            } elseif ($resolved['status'] === 'ambiguous') {
                $errors['clave_sat_autorizada'] = 'La clave SAT autorizada es ambigua; escribe una clave más específica.';
            } else {
                $errors['clave_sat_autorizada'] = 'Selecciona una clave SAT autorizada válida del catálogo.';
            }
        } elseif ($authorizedSatKeyId === false) {
            $errors['clave_sat_autorizada'] = 'La clave SAT autorizada debe ser un identificador válido.';
        } elseif ($authorizedSatKeyId !== null && $this->tickets->activeSatKeyById($authorizedSatKeyId) === null) {
            $errors['clave_sat_autorizada'] = 'Selecciona una clave SAT autorizada válida del catálogo.';
        } elseif ($authorizedSatKeyId === null && isset($partida['clave_sat_id']) && (int) $partida['clave_sat_id'] > 0) {
            $authorizedSatKeyId = (int) $partida['clave_sat_id'];
        }

        if ($errors !== []) {
            throw new ProductRequestTicketValidationException($errors);
        }

        return [
            'clave_autorizada' => $authorizedKey === false ? null : $authorizedKey,
            'descripcion_autorizada' => $description,
            'unidad_sat_id_autorizada' => $authorizedUnitId === false ? null : $authorizedUnitId,
            'clave_sat_id_autorizada' => $authorizedSatKeyId === false ? null : $authorizedSatKeyId,
        ];
    }

    /**
     * @param array{total: int, en_revision: int, aprobadas: int, rechazadas: int} $counts
     */
    private function ticketStateFromCounts(array $counts): string
    {
        if ($counts['en_revision'] > 0) {
            return self::TICKET_EN_REVISION;
        }
        if ($counts['total'] > 0 && $counts['aprobadas'] === $counts['total']) {
            return self::TICKET_APROBADO;
        }
        if ($counts['total'] > 0 && $counts['rechazadas'] === $counts['total']) {
            return self::TICKET_RECHAZADO;
        }

        return self::TICKET_RESUELTO_PARCIAL;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *     empresa_id: int,
     *     almacen_id: int,
     *     solicitante_usuario_id: int,
     *     observaciones_generales: string|null,
     *     partidas: list<array<string, mixed>>,
     *     adjuntos: list<array<string, mixed>>
     * }
     */
    private function validateTicketInput(array $input, int $usuarioId): array
    {
        $errors = [];
        $companyId = $this->positiveId($input['empresa_id'] ?? null);
        $warehouseId = $this->positiveId($input['almacen_id'] ?? null);
        $requesterId = $this->positiveId($usuarioId);
        $notes = $this->nullableText($input, 'observaciones_generales', 2000);

        if ($companyId === null) {
            $errors['empresa_id'] = 'La empresa es obligatoria.';
        }
        if ($warehouseId === null) {
            $errors['almacen_id'] = 'El almacén es obligatorio.';
        }
        if ($requesterId === null) {
            $errors['solicitante_usuario_id'] =
                'El solicitante es obligatorio.';
        }
        if ($notes === false) {
            $errors['observaciones_generales'] =
                'Las observaciones admiten hasta 2000 caracteres.';
            $notes = null;
        }

        $rawParts = $input['partidas'] ?? null;
        $parts = [];

        if (!is_array($rawParts) || $rawParts === []) {
            $errors['partidas'] = 'Agrega al menos una partida.';
        } elseif (count($rawParts) > self::MAX_PARTIDAS) {
            $errors['partidas'] = 'El ticket admite máximo 50 partidas.';
        } else {
            foreach (array_values($rawParts) as $index => $rawPart) {
                if (!is_array($rawPart)) {
                    $errors['partidas.' . $index] = 'La partida no es válida.';
                    continue;
                }

                $part = $this->validatePartida($rawPart, $index, $errors);

                if ($part !== null) {
                    $parts[] = $part;
                }
            }
        }

        if ($errors !== []) {
            throw new ProductRequestTicketValidationException($errors);
        }

        return [
            'empresa_id' => $companyId ?? 0,
            'almacen_id' => $warehouseId ?? 0,
            'solicitante_usuario_id' => $requesterId ?? 0,
            'observaciones_generales' => $notes,
            'partidas' => $parts,
            'adjuntos' => $this->normalizeInitialAttachments($input['adjuntos'] ?? []),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeInitialAttachments(mixed $files): array
    {
        if (!is_array($files) || $files === []) {
            return [];
        }

        if (array_is_list($files)) {
            return array_values(array_filter(
                $files,
                static fn (mixed $file): bool => is_array($file) && $file !== []
            ));
        }

        if (!isset($files['name']) || !is_array($files['name'])) {
            return isset($files['name']) ? [$files] : [];
        }

        $normalized = [];
        $names = $files['name'];

        foreach ($names as $index => $name) {
            if ((string) $name === '') {
                continue;
            }

            $normalized[] = [
                'name' => $name,
                'type' => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$index] ?? 0,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $rawPart
     * @param array<string, string> $errors
     * @return array<string, mixed>|null
     */
    private function validatePartida(
        array $rawPart,
        int $index,
        array &$errors
    ): ?array {
        $description = trim((string) ($rawPart['descripcion'] ?? ''));
        $model = $this->nullableText($rawPart, 'modelo', 120);
        $brand = $this->nullableText($rawPart, 'marca_texto', 120);
        $providerText = $this->nullableText($rawPart, 'proveedor_texto', 180);
        $notes = $this->nullableText($rawPart, 'observaciones', 1000);
        $providerId = $this->optionalPositiveId($rawPart['proveedor_id'] ?? null);
        $unitSatId = $this->optionalPositiveId($rawPart['unidad_sat_id'] ?? null);
        $satKeyId = $this->optionalPositiveId($rawPart['clave_sat_id'] ?? null);
        $currencyId = $this->optionalPositiveId($rawPart['moneda_id'] ?? null);
        $suggestedCost = $this->optionalDecimal($rawPart['costo_sugerido'] ?? null);
        $weight = $this->optionalDecimal($rawPart['peso'] ?? null);
        $tracksSeries = $this->boolValue($rawPart['lleva_serie'] ?? false);
        $prefix = 'partidas.' . $index . '.';

        if ($description === '') {
            $errors[$prefix . 'descripcion'] = 'La descripción es obligatoria.';
        } elseif ($this->length($description) > 2000) {
            $errors[$prefix . 'descripcion'] =
                'La descripción admite hasta 2000 caracteres.';
        }

        foreach ([
            'modelo' => $model,
            'marca_texto' => $brand,
            'proveedor_texto' => $providerText,
            'observaciones' => $notes,
        ] as $field => $value) {
            if ($value === false) {
                $errors[$prefix . $field] = 'El texto excede la longitud permitida.';
            }
        }

        foreach ([
            'proveedor_id' => $providerId,
            'unidad_sat_id' => $unitSatId,
            'clave_sat_id' => $satKeyId,
            'moneda_id' => $currencyId,
        ] as $field => $value) {
            if ($value === false) {
                $errors[$prefix . $field] =
                    'El identificador debe ser entero positivo.';
            }
        }

        if ($suggestedCost === false) {
            $errors[$prefix . 'costo_sugerido'] =
                'El costo sugerido debe ser decimal mayor o igual a cero.';
        }
        if ($weight === false) {
            $errors[$prefix . 'peso'] =
                'El peso debe ser decimal mayor o igual a cero.';
        }

        if (isset($errors[$prefix . 'descripcion'])) {
            return null;
        }

        return [
            'estado' => self::PARTIDA_EN_REVISION,
            'modelo' => $model === false ? null : $model,
            'marca_texto' => $brand === false ? null : $brand,
            'descripcion' => $description,
            'proveedor_id' => $providerId === false ? null : $providerId,
            'proveedor_texto' => $providerText === false ? null : $providerText,
            'unidad_sat_id' => $unitSatId === false ? null : $unitSatId,
            'clave_sat_id' => $satKeyId === false ? null : $satKeyId,
            'moneda_id' => $currencyId === false ? null : $currencyId,
            'costo_sugerido' => $suggestedCost === false ? null : $suggestedCost,
            'peso' => $weight === false ? null : $weight,
            'lleva_serie' => $tracksSeries ? 1 : 0,
            'observaciones' => $notes === false ? null : $notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerTicketOrFail(int $ticketId, ?EffectiveScope $scope): array
    {
        $ticket = $this->obtenerTicket($ticketId, $scope);

        if ($ticket === null) {
            throw new \RuntimeException('Ticket documental no encontrado.');
        }

        return $ticket;
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    private function normalizeTicket(int $ticketId, array $ticket): array
    {
        return $ticket + [
            'partidas' => $this->tickets->listPartidas($ticketId),
            'comentarios' => $this->tickets->listComentarios($ticketId),
            'adjuntos' => array_map(
                fn (array $attachment): array => $this->normalizeAttachment($attachment),
                $this->tickets->listAdjuntos($ticketId)
            ),
            'eventos' => $this->tickets->listEventos($ticketId),
        ];
    }

    /**
     * @param array<string, mixed> $attachment
     * @return array<string, mixed>
     */
    private function normalizeAttachment(array $attachment): array
    {
        unset($attachment['ruta_absoluta'], $attachment['absolute_path']);

        return $attachment;
    }

    private function positiveId(mixed $value): ?int
    {
        if (
            (!is_string($value) && !is_int($value))
            || preg_match('/^[1-9]\d*$/', (string) $value) !== 1
        ) {
            return null;
        }

        return (int) $value;
    }

    private function positiveIdValue(int $value, string $field): int
    {
        if ($value < 1) {
            throw new ProductRequestTicketValidationException([
                $field => 'El identificador debe ser entero positivo.',
            ]);
        }

        return $value;
    }

    private function optionalPositiveId(mixed $value): int|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->positiveId($value) ?? false;
    }

    private function optionalDecimal(mixed $value): string|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return false;
        }

        $rawValue = (string) $value;
        $value = trim($rawValue);

        if ($value === '') {
            return false;
        }

        if ($value !== $rawValue) {
            return false;
        }

        if (str_contains($value, ',')) {
            if (
                str_contains($value, '.')
                || (
                    preg_match('/^(?:0|[1-9]\d{0,11}),\d{1,2}$/', $value) !== 1
                    && preg_match('/^,\d{1,2}$/', $value) !== 1
                )
            ) {
                return false;
            }

            if (str_starts_with($value, ',')) {
                $value = '0' . $value;
            }

            $value = str_replace(',', '.', $value);
        }

        if (str_starts_with($value, '.')) {
            $value = '0' . $value;
        }

        if (
            preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/', $value) !== 1
        ) {
            return false;
        }

        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return $integer . '.' . str_pad($fraction, 6, '0');
    }

    /**
     * @param array<string, mixed> $input
     */
    private function nullableText(
        array $input,
        string $key,
        int $max
    ): string|null|false {
        $value = trim((string) ($input[$key] ?? ''));

        if ($value === '') {
            return null;
        }

        return $this->length($value) <= $max ? $value : false;
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'si', 'sí'], true);
        }

        return false;
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);
    }
}
