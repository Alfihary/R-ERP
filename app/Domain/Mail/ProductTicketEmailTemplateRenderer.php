<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class ProductTicketEmailTemplateRenderer
{
    public const MAX_ITEMS_RENDERED = 10;

    private const EVENTS = [
        'TICKET_CREADO',
        'PARTIDA_APROBADA',
        'PARTIDA_RECHAZADA',
        'TICKET_RESUELTO_TOTAL',
        'TICKET_RESUELTO_PARCIAL',
        'TICKET_CANCELADO',
        'COMENTARIO_AGREGADO',
        'ADJUNTO_CARGADO',
    ];

    private const TICKET_STATUS_LABELS = [
        'EN_REVISION' => 'En revisión',
        'RESUELTO_PARCIAL' => 'Resuelto parcialmente',
        'APROBADO' => 'Aprobado',
        'RECHAZADO' => 'Rechazado',
        'CANCELADO' => 'Cancelado',
    ];

    private const ITEM_STATUS = [
        'EN_REVISION' => ['label' => 'En revisión', 'tone' => 'registered'],
        'APROBADA' => ['label' => 'Partida aprobada', 'tone' => 'approved'],
        'RECHAZADA' => ['label' => 'Partida rechazada', 'tone' => 'rejected'],
    ];

    private const TONES = [
        'review' => ['accent' => '#0D9EC4', 'badge' => '#0B78D1'],
        'success' => ['accent' => '#0A7A58', 'badge' => '#0A7A58'],
        'danger' => ['accent' => '#B42318', 'badge' => '#B42318'],
        'warning' => ['accent' => '#9A5B00', 'badge' => '#9A5B00'],
        'cancelled' => ['accent' => '#B42318', 'badge' => '#B42318'],
    ];

    private const FORBIDDEN_KEYS = [
        'raw_html', 'html_note', 'html_description', 'style', 'class',
        'to', 'cc', 'bcc', 'smtp', 'smtp_config', 'outbox', 'dedupe_key',
    ];

    public function templateCode(string $event): string
    {
        return match (strtoupper(trim($event))) {
            'TICKET_CREADO' => 'ticket_created',
            'PARTIDA_APROBADA' => 'line_approved',
            'PARTIDA_RECHAZADA' => 'line_rejected',
            'TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL' => 'ticket_resolved',
            'TICKET_CANCELADO' => 'ticket_cancelled',
            'COMENTARIO_AGREGADO', 'ADJUNTO_CARGADO' => 'ticket_activity',
            default => throw new ProductTicketEmailTemplateValidationException('event is unsupported.'),
        };
    }

    public function render(
        string $event,
        ProductTicketEmailTemplatePayload $payload
    ): RenderedEmail {
        $event = strtoupper(trim($event));
        if ($event !== $payload->event || !in_array($event, self::EVENTS, true)) {
            throw new ProductTicketEmailTemplateValidationException('event is unsupported or inconsistent.');
        }

        $this->validate($payload);
        $model = $this->viewModel($payload);

        return new RenderedEmail(
            $this->subject($payload),
            $this->html($model),
            $this->text($model)
        );
    }

    private function validate(ProductTicketEmailTemplatePayload $payload): void
    {
        $this->assertNoForbiddenKeys($payload->ticket, 'ticket');
        $this->assertNoForbiddenKeys($payload->items, 'items');

        $ticketId = $payload->ticket['ticket_id'] ?? null;
        if (!is_int($ticketId) || $ticketId < 1) {
            throw new ProductTicketEmailTemplateValidationException('ticket.ticket_id is invalid.');
        }

        $folio = $this->requiredText($payload->ticket['folio'] ?? null, 'ticket.folio');
        $this->assertHeaderValue($folio, 'ticket.folio');
        if (preg_match('/^[A-Z0-9]+-[0-9]{6}$/', $folio) !== 1) {
            throw new ProductTicketEmailTemplateValidationException('ticket.folio has an invalid format.');
        }

        $state = $this->requiredText($payload->ticket['estado'] ?? null, 'ticket.estado');
        if (!isset(self::TICKET_STATUS_LABELS[$state])) {
            throw new ProductTicketEmailTemplateValidationException('ticket.estado is unsupported.');
        }

        foreach (['empresa_nombre', 'almacen_nombre'] as $field) {
            $this->requiredText($payload->ticket[$field] ?? null, 'ticket.' . $field);
        }
        $this->requiredText($payload->displayName, 'recipient_context.display_name');

        if ($payload->attachmentsCount < 0 || $payload->totalItems < 0) {
            throw new ProductTicketEmailTemplateValidationException('item and attachment counts must be non-negative.');
        }
        if ($payload->totalItems < count($payload->items)) {
            throw new ProductTicketEmailTemplateValidationException('total_items cannot be less than rendered items.');
        }

        $this->validateUrl($payload->ctaUrl);
        $this->requiredText($payload->systemName, 'branding.system_name');
        $this->requiredText($payload->brandLabel, 'branding.brand_label');
        try {
            new DateTimeZone($payload->timezone);
        } catch (Throwable) {
            throw new ProductTicketEmailTemplateValidationException('render_context.timezone is invalid.');
        }

        if ($payload->event === 'TICKET_CREADO') {
            if (!$this->dateValue($payload->ticket['created_at'] ?? null) instanceof DateTimeImmutable) {
                throw new ProductTicketEmailTemplateValidationException('ticket.created_at is required.');
            }
        }

        if ($payload->event === 'TICKET_CANCELADO') {
            if ($payload->items !== []) {
                throw new ProductTicketEmailTemplateValidationException('TICKET_CANCELADO must not contain item cards.');
            }
            if (!$this->dateValue($payload->ticket['cancelled_at'] ?? null) instanceof DateTimeImmutable) {
                throw new ProductTicketEmailTemplateValidationException('ticket.cancelled_at is required.');
            }
        }

        if (in_array($payload->event, ['PARTIDA_APROBADA', 'PARTIDA_RECHAZADA'], true)) {
            if (count($payload->items) !== 1) {
                throw new ProductTicketEmailTemplateValidationException('line events require exactly one item.');
            }
        }

        if (in_array($payload->event, ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL'], true)) {
            $minimum = min($payload->totalItems, self::MAX_ITEMS_RENDERED);
            if ($payload->totalItems < 1 || count($payload->items) < $minimum) {
                throw new ProductTicketEmailTemplateValidationException('resolved events require coherent items and total_items.');
            }
        }

        $statuses = [];
        foreach ($payload->items as $index => $item) {
            if (!is_array($item)) {
                throw new ProductTicketEmailTemplateValidationException('items must be normalized arrays.');
            }
            $number = $item['partida_numero'] ?? null;
            if ((!is_int($number) && !is_string($number)) || trim((string) $number) === '') {
                throw new ProductTicketEmailTemplateValidationException('items.partida_numero is required.');
            }
            $this->assertHeaderValue((string) $number, 'items.partida_numero');
            if (preg_match('/^[1-9]\d*$/', (string) $number) !== 1) {
                throw new ProductTicketEmailTemplateValidationException('items.partida_numero is invalid.');
            }

            $this->requiredText($item['description'] ?? null, 'items.description');
            $itemStatus = $this->requiredText($item['item_status'] ?? null, 'items.item_status');
            if (!isset(self::ITEM_STATUS[$itemStatus])) {
                throw new ProductTicketEmailTemplateValidationException('items.item_status is unsupported.');
            }
            $statuses[] = $itemStatus;

            foreach (['reference', 'unidad_sat_label', 'clave_sat_label', 'response', 'reason'] as $field) {
                $this->optionalText($item[$field] ?? null, 'items.' . $field);
            }

            if ($payload->event === 'PARTIDA_APROBADA' && $itemStatus !== 'APROBADA') {
                throw new ProductTicketEmailTemplateValidationException('PARTIDA_APROBADA requires an approved item.');
            }
            if ($payload->event === 'PARTIDA_RECHAZADA') {
                if ($itemStatus !== 'RECHAZADA') {
                    throw new ProductTicketEmailTemplateValidationException('PARTIDA_RECHAZADA requires a rejected item.');
                }
                $this->requiredText($item['reason'] ?? null, 'items.reason');
            }
        }

        if ($payload->event === 'TICKET_RESUELTO_PARCIAL'
            && (!in_array('APROBADA', $statuses, true) || !in_array('RECHAZADA', $statuses, true))) {
            throw new ProductTicketEmailTemplateValidationException('TICKET_RESUELTO_PARCIAL requires mixed item results.');
        }

        foreach ([
            'ticket.observaciones_generales' => $payload->ticket['observaciones_generales'] ?? null,
            'ticket.motivo_cancelacion' => $payload->ticket['motivo_cancelacion'] ?? null,
            'ticket.cancelado_por_nombre' => $payload->ticket['cancelado_por_nombre'] ?? null,
            'note' => $payload->note,
        ] as $field => $value) {
            $this->optionalText($value, $field);
        }
    }

    /** @return array<string, mixed> */
    private function viewModel(ProductTicketEmailTemplatePayload $payload): array
    {
        $folio = (string) $payload->ticket['folio'];
        $eventContent = match ($payload->event) {
            'TICKET_CREADO' => [
                'title' => 'Ticket creado',
                'status_label' => 'En revisión',
                'status_tone' => 'review',
                'summary' => 'Se registró una nueva solicitud de alta de producto y está lista para revisión.',
                'section' => 'DATOS DEL TICKET',
            ],
            'PARTIDA_APROBADA' => [
                'title' => 'Partida aprobada',
                'status_label' => 'APROBADA',
                'status_tone' => 'success',
                'summary' => 'La partida fue aprobada correctamente durante la revisión del ticket.',
                'section' => 'DATOS DE APROBACIÓN',
            ],
            'PARTIDA_RECHAZADA' => [
                'title' => 'Partida rechazada',
                'status_label' => 'RECHAZADA',
                'status_tone' => 'danger',
                'summary' => 'La partida fue rechazada durante la revisión. Consulta el motivo antes de continuar.',
                'section' => 'PARTIDA RECHAZADA',
            ],
            'TICKET_RESUELTO_TOTAL' => [
                'title' => ($payload->ticket['estado'] ?? null) === 'APROBADO'
                    ? 'Ticket aprobado'
                    : (($payload->ticket['estado'] ?? null) === 'RECHAZADO' ? 'Ticket rechazado' : 'Ticket resuelto'),
                'status_label' => ($payload->ticket['estado'] ?? null) === 'APROBADO'
                    ? 'Aprobado'
                    : (($payload->ticket['estado'] ?? null) === 'RECHAZADO' ? 'Rechazado' : 'Resuelto'),
                'status_tone' => 'success',
                'summary' => ($payload->ticket['estado'] ?? null) === 'APROBADO'
                    ? 'La solicitud fue revisada y todas sus partidas fueron autorizadas. Consulta los datos autorizados de cada partida a continuación.'
                    : (($payload->ticket['estado'] ?? null) === 'RECHAZADO'
                        ? 'La solicitud fue revisada y todas sus partidas fueron rechazadas. Consulta el motivo de cada partida a continuación.'
                        : 'El ticket fue revisado completamente y concluyó su proceso de revisión.'),
                'section' => ($payload->ticket['estado'] ?? null) === 'APROBADO'
                    ? 'RESULTADO POR PARTIDA'
                    : (($payload->ticket['estado'] ?? null) === 'RECHAZADO' ? '' : 'RESULTADO DEL TICKET'),
            ],
            'TICKET_RESUELTO_PARCIAL' => [
                'title' => 'Ticket resuelto parcialmente',
                'status_label' => 'Resuelto parcialmente',
                'status_tone' => 'warning',
                'summary' => 'La solicitud fue revisada y contiene partidas autorizadas y rechazadas. Revisa el resultado de cada partida a continuación.',
                'section' => 'RESULTADO POR PARTIDA',
            ],
            'TICKET_CANCELADO' => [
                'title' => 'Ticket cancelado',
                'status_label' => 'Cancelado',
                'status_tone' => 'cancelled',
                'summary' => $payload->ticket['motivo_cancelacion'] ?? null
                    ? 'La solicitud fue cancelada y ya no continuará con el proceso de revisión. Consulta el motivo de la cancelación a continuación.'
                    : 'La solicitud fue cancelada y ya no continuará con el proceso de revisión.',
                'section' => 'CANCELACIÓN DEL TICKET',
            ],
            'COMENTARIO_AGREGADO' => [
                'title' => 'Nuevo comentario',
                'status_label' => 'ACTIVIDAD',
                'status_tone' => 'review',
                'summary' => 'Se agregó un comentario al ticket.',
                'section' => 'NUEVO COMENTARIO',
            ],
            'ADJUNTO_CARGADO' => [
                'title' => 'Nuevo adjunto',
                'status_label' => 'ACTIVIDAD',
                'status_tone' => 'review',
                'summary' => 'Se agregó un documento al ticket.',
                'section' => 'NUEVO ADJUNTO',
            ],
        };

        $metadata = [
            ['label' => 'Empresa', 'value' => (string) $payload->ticket['empresa_nombre']],
            ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
        ];
        $htmlMetadata = $metadata;
        if ($payload->event === 'TICKET_CREADO') {
            $metadata = [
                ['label' => 'Almacén', 'value' => $this->warehouseLabel($payload->ticket)],
                ['label' => 'Fecha', 'value' => $this->formatDateOnly($payload->ticket['created_at'], $payload->timezone)],
            ];
            $metadata[] = ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems];
            $htmlMetadata = [
                ['label' => 'Almacén', 'value' => $this->warehouseLabel($payload->ticket)],
                ['label' => 'Fecha', 'value' => $this->formatDateOnly($payload->ticket['created_at'], $payload->timezone)],
                ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
            ];
        }
        if (in_array($payload->event, ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL', 'TICKET_CANCELADO'], true)) {
            $htmlMetadata = [
                ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                ['label' => 'Fecha', 'value' => $this->formatDateOnly($payload->ticket['created_at'], $payload->timezone)],
                ['label' => 'Aprobadas', 'value' => (string) ($payload->ticket['partidas_aprobadas'] ?? 0)],
                ['label' => 'Rechazadas', 'value' => (string) ($payload->ticket['partidas_rechazadas'] ?? 0)],
                ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
            ];
        }
        if (in_array($payload->event, ['PARTIDA_APROBADA', 'PARTIDA_RECHAZADA'], true)) {
            $item = $payload->items[0];
            $htmlMetadata = [
                ['label' => 'Empresa', 'value' => (string) $payload->ticket['empresa_nombre']],
                ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                ['label' => 'Partida', 'value' => (string) $item['partida_numero']],
                ['label' => 'Resultado', 'value' => self::ITEM_STATUS[(string) $item['item_status']]['label']],
            ];
        } elseif (in_array($payload->event, ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL', 'TICKET_CANCELADO'], true)) {
            $date = $payload->event === 'TICKET_CANCELADO'
                ? $payload->ticket['cancelled_at']
                : $payload->ticket['created_at'];
            $htmlMetadata = [
                ['label' => 'Empresa', 'value' => (string) $payload->ticket['empresa_nombre']],
                ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                ['label' => 'Fecha', 'value' => $this->formatDateOnly($date, $payload->timezone)],
                ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
            ];
            if ($payload->event === 'TICKET_RESUELTO_TOTAL' && ($payload->ticket['estado'] ?? null) === 'APROBADO') {
                $htmlMetadata = [
                    ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                    ['label' => 'Fecha', 'value' => $this->formatDateOnly($date, $payload->timezone)],
                    ['label' => 'Aprobadas', 'value' => (string) ($payload->ticket['partidas_aprobadas'] ?? 0)],
                    ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
                ];
            }
            if ($payload->event === 'TICKET_RESUELTO_TOTAL' && ($payload->ticket['estado'] ?? null) === 'RECHAZADO') {
                $htmlMetadata = [
                    ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                    ['label' => 'Fecha', 'value' => $this->formatDateOnly($date, $payload->timezone)],
                    ['label' => 'Rechazadas', 'value' => (string) ($payload->ticket['partidas_rechazadas'] ?? 0)],
                    ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
                ];
            }
            if ($payload->event === 'TICKET_CANCELADO') {
                $htmlMetadata = [
                    ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                    ['label' => 'Fecha', 'value' => $this->formatDateOnly($date, $payload->timezone)],
                    ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
                ];
            }
        }
        if (in_array($payload->event, ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL'], true)) {
            $metadata[] = [
                'label' => 'Aprobadas',
                'value' => (string) ($payload->ticket['partidas_aprobadas'] ?? 0),
            ];
            if (!($payload->event === 'TICKET_RESUELTO_TOTAL' && ($payload->ticket['estado'] ?? null) === 'APROBADO')) {
                $metadata[] = [
                    'label' => 'Rechazadas',
                    'value' => (string) ($payload->ticket['partidas_rechazadas'] ?? 0),
                ];
            }
            $metadata[] = ['label' => 'Total', 'value' => (string) $payload->totalItems];
        }
        if ($payload->event === 'TICKET_CANCELADO') {
            $metadata = [
                ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                ['label' => 'Fecha', 'value' => $this->formatDateOnly($payload->ticket['cancelled_at'], $payload->timezone)],
                ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
            ];
            $metadata[] = [
                'label' => 'Cancelado',
                'value' => $this->formatDate($payload->ticket['cancelled_at'], $payload->timezone),
            ];
        }
        if ($payload->event === 'TICKET_RESUELTO_PARCIAL') {
            $metadata = array_values(array_filter(
                $metadata,
                static fn (array $entry): bool => strtolower($entry['label']) !== 'empresa'
            ));
            $htmlMetadata = [
                ['label' => 'Almacén', 'value' => (string) $payload->ticket['almacen_nombre']],
                ['label' => 'Fecha', 'value' => $this->formatDateOnly($payload->ticket['created_at'], $payload->timezone)],
                ['label' => 'Aprobadas', 'value' => (string) ($payload->ticket['partidas_aprobadas'] ?? 0)],
                ['label' => 'Rechazadas', 'value' => (string) ($payload->ticket['partidas_rechazadas'] ?? 0)],
                ['label' => 'Total de partidas', 'value' => (string) $payload->totalItems],
            ];
        }

        $items = [];
        foreach (array_slice($payload->items, 0, self::MAX_ITEMS_RENDERED) as $item) {
            $status = self::ITEM_STATUS[(string) $item['item_status']];
            $items[] = $item + [
                'item_status_label' => $payload->event === 'TICKET_RESUELTO_PARCIAL'
                    ? ((string) $item['item_status'] === 'APROBADA' ? 'Autorizada' : 'Rechazada')
                    : ($payload->event === 'TICKET_RESUELTO_TOTAL' && (string) $item['item_status'] === 'APROBADA'
                        ? 'Aprobado documentalmente'
                        : ($payload->event === 'TICKET_RESUELTO_TOTAL' && (string) $item['item_status'] === 'RECHAZADA'
                            ? 'Rechazada'
                            : $status['label'])),
                'item_tone' => $status['tone'],
            ];
        }

        $note = $payload->note;
        if ($note === null && $payload->event === 'TICKET_CREADO') {
            $note = $payload->ticket['observaciones_generales'] ?? null;
        }
        if ($note === null && $payload->event === 'TICKET_CANCELADO') {
            $note = $payload->ticket['motivo_cancelacion'] ?? null;
        }
        if ($note === '[QA_FIXTURE:CORREO_SMTP]') {
            $note = null;
        }

        return $eventContent + [
            'event' => $payload->event,
            'subtitle' => $payload->event === 'TICKET_RESUELTO_PARCIAL'
                ? 'La solicitud fue revisada y contiene partidas autorizadas y rechazadas.'
                : ($payload->event === 'TICKET_RESUELTO_TOTAL' && ($payload->ticket['estado'] ?? null) === 'APROBADO'
                    ? 'La solicitud fue revisada y todas sus partidas fueron autorizadas.'
                    : ($payload->event === 'TICKET_RESUELTO_TOTAL' && ($payload->ticket['estado'] ?? null) === 'RECHAZADO'
                        ? 'La solicitud fue revisada y todas sus partidas fueron rechazadas.'
                        : ($payload->event === 'TICKET_CANCELADO'
                            ? 'La solicitud fue cancelada y ya no continuará con el proceso de revisión.'
                            : 'Notificación automática del sistema'))),
            'preheader' => $eventContent['title'] . ' · ' . $folio . ' · ' . $eventContent['status_label'],
            'folio' => $folio,
            'greeting' => $this->greeting($payload),
            'metadata' => $metadata,
            'html_metadata' => $htmlMetadata,
            'html_section' => $eventContent['section'],
            'items' => $items,
            'total_items' => $payload->totalItems,
            'omitted_items' => max($payload->totalItems - count($items), 0),
            'attachments_count' => $payload->attachmentsCount,
            'note' => $note,
            'truncated' => $payload->totalItems > self::MAX_ITEMS_RENDERED,
            'cta_label' => 'Ver ticket',
            'cta_url' => $payload->ctaUrl,
            'system_name' => $payload->systemName,
            'brand_label' => $payload->brandLabel,
            'footer' => 'Este mensaje informa sobre una operación registrada en el sistema.',
            'footer_note' => $payload->event === 'TICKET_CREADO'
                ? 'La aprobación documental no crea automáticamente productos, precios ni inventario.'
                : null,
        ];
    }

    /** @param array<string, mixed> $ticket */
    private function warehouseLabel(array $ticket): string
    {
        $code = trim((string) ($ticket['almacen_codigo'] ?? ''));
        $name = trim((string) ($ticket['almacen_nombre'] ?? ''));

        if ($code !== '' && $name !== '') {
            return $code . ' · ' . $name;
        }

        return $name !== '' ? $name : $code;
    }

    private function greeting(ProductTicketEmailTemplatePayload $payload): string
    {
        $firstName = $this->firstWord($payload->ticket['solicitante_nombre'] ?? null);
        $paternalSurname = $this->personalNamePart($payload->ticket['solicitante_apellido_paterno'] ?? null);

        if ($firstName !== null && $paternalSurname !== null) {
            return 'Hola ' . $firstName . ' ' . $paternalSurname . ',';
        }
        if ($firstName !== null) {
            return 'Hola ' . $firstName . ',';
        }

        $displayName = $this->fallbackLabel($payload->displayName);
        if ($displayName !== null) {
            return 'Hola ' . $displayName . ',';
        }

        $username = $this->fallbackLabel($payload->ticket['solicitante_username'] ?? null);

        return 'Hola ' . ($username ?? 'usuario') . ',';
    }

    private function firstWord(mixed $value): ?string
    {
        $value = $this->personalNamePart($value);
        if ($value === null) {
            return null;
        }

        return explode(' ', $value, 2)[0];
    }

    private function personalNamePart(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
    }

    private function fallbackLabel(mixed $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value)) ?? trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function subject(ProductTicketEmailTemplatePayload $payload): string
    {
        $folio = (string) $payload->ticket['folio'];
        $number = $payload->items[0]['partida_numero'] ?? null;

        return match ($payload->event) {
            'TICKET_CREADO' => '[R-ERP] Ticket ' . $folio . ' creado',
            'PARTIDA_APROBADA' => '[R-ERP] Ticket ' . $folio . ': partida ' . $number . ' aprobada',
            'PARTIDA_RECHAZADA' => '[R-ERP] Ticket ' . $folio . ': partida ' . $number . ' rechazada',
            'TICKET_RESUELTO_TOTAL' => match ((string) ($payload->ticket['estado'] ?? '')) {
                'APROBADO' => '[R-ERP] Ticket ' . $folio . ' aprobado',
                'RECHAZADO' => '[R-ERP] Ticket ' . $folio . ' rechazado',
                default => '[R-ERP] Ticket ' . $folio . ' resuelto',
            },
            'TICKET_RESUELTO_PARCIAL' => '[R-ERP] Ticket ' . $folio . ' resuelto parcialmente',
            'TICKET_CANCELADO' => '[R-ERP] Ticket ' . $folio . ' cancelado',
            'COMENTARIO_AGREGADO' => '[R-ERP] Ticket ' . $folio . ': comentario nuevo',
            'ADJUNTO_CARGADO' => '[R-ERP] Ticket ' . $folio . ': adjunto nuevo',
        };
    }

    /** @param array<string, mixed> $model */
    private function html(array $model): string
    {
        $tone = self::TONES[$model['status_tone']];
        $headerPalette = $model['event'] === 'TICKET_RESUELTO_TOTAL' && $model['status_label'] === 'Rechazado'
            ? ['end' => '#D53D3D', 'badge_bg' => '#5A2028', 'badge_border' => '#E28A8A', 'badge_text' => '#FFD9D9']
            : match ($model['event']) {
            'TICKET_CREADO' => ['end' => '#1686D7', 'badge_bg' => '#164F80', 'badge_border' => '#6EB6E8', 'badge_text' => '#D9F0FF'],
            'PARTIDA_APROBADA', 'TICKET_RESUELTO_TOTAL' => ['end' => '#22B573', 'badge_bg' => '#145A47', 'badge_border' => '#70D6AC', 'badge_text' => '#D9F8EA'],
            'PARTIDA_RECHAZADA' => ['end' => '#E64B50', 'badge_bg' => '#762C3D', 'badge_border' => '#F27A80', 'badge_text' => '#FFFFFF'],
            'TICKET_RESUELTO_PARCIAL' => ['end' => '#E5A52B', 'badge_bg' => '#5C4A1B', 'badge_border' => '#E6C46B', 'badge_text' => '#FFF3C4'],
            'TICKET_CANCELADO' => ['end' => '#D53D3D', 'badge_bg' => '#5A2028', 'badge_border' => '#E28A8A', 'badge_text' => '#FFD9D9'],
            'COMENTARIO_AGREGADO', 'ADJUNTO_CARGADO' => ['end' => '#1686D7', 'badge_bg' => '#164F80', 'badge_border' => '#6EB6E8', 'badge_text' => '#D9F0FF'],
                default => throw new ProductTicketEmailTemplateValidationException('Unsupported header event.'),
            };
        $brandText = $model['event'] === 'TICKET_CREADO'
            ? $model['system_name'] . ' · ' . $model['brand_label']
            : $model['brand_label'];
        $brandMarkup = '<span style="color:#9ED8FF">' . $this->escape($brandText) . '</span>';
        $headerLeftPadding = '32px 28px 30px';
        $headerBrandMargin = 'margin:0 0 14px';
        $headerFolioPadding = '32px 28px 30px';
        $headerFolioMargin = 'margin:0 0 12px';
        $headerBackground = 'background-color:#0B2A4A;background-image:linear-gradient(90deg,#0B2A4A 0%,#174B8D 100%);padding:0';
        $badgeStyle = 'display:inline-block;padding:6px 11px;border:1px solid ' . $headerPalette['badge_border'] . ';border-radius:16px;background:' . $headerPalette['badge_bg'] . ';color:' . $headerPalette['badge_text'] . ';font-size:11px;font-weight:bold;letter-spacing:.3px';
        $stripeGradient = $model['event'] === 'PARTIDA_RECHAZADA'
            ? 'linear-gradient(90deg,#1686D7 0%,#25C3CF 40%,#D53D3D 68%,#E64B50 100%)'
            : 'linear-gradient(90deg,#1686D7 0%,#25C3CF 50%,' . $headerPalette['end'] . ' 100%)';
        $headerStripe = '<tr><td style="height:5px;background:' . $headerPalette['end'] . ';background:' . $stripeGradient . ';font-size:0;line-height:0">&nbsp;</td></tr>';
        $metadata = $this->htmlMetadata($model['html_metadata']);
        $items = $this->htmlItems($model['items'], $model['event']);
        $attachments = '';
        if ($model['attachments_count'] > 0) {
            $attachmentCopy = $this->attachmentCopy((int) $model['attachments_count']);
            $attachments = $model['event'] === 'PARTIDA_RECHAZADA'
                ? '<table role="presentation" width="100%" style="margin-top:12px;border:1px solid #D4E0ED;background:#F8FAFC;border-radius:6px;border-collapse:separate;border-spacing:0"><tr><td style="padding:9px 12px;color:#52657A;font-size:12px;line-height:1.35"><span style="display:block;margin-bottom:2px;color:#163A62;font-size:11px;letter-spacing:.5px"><strong>Adjuntos</strong></span><span style="font-size:12px">' . $this->escape($attachmentCopy) . '</span></td></tr></table>'
                : '<table role="presentation" width="100%" style="margin-top:12px;border:1px solid #D9E2EC;background:#F8FAFC;border-radius:6px;border-collapse:separate;border-spacing:0"><tr><td style="padding:9px 12px;color:#52657A;font-size:12px;line-height:1.35"><span style="display:block;margin-bottom:2px;color:#52657A;font-size:11px;letter-spacing:.5px"><strong>Adjuntos</strong></span><span>' . $this->escape($attachmentCopy) . '</span></td></tr></table>';
        }
        $note = '';
        if (is_string($model['note']) && trim($model['note']) !== '') {
            $note = $model['event'] === 'TICKET_CANCELADO'
                ? '<table role="presentation" width="100%" style="margin-top:10px;border:1px solid #EABAB7;background:#FFF0EF;border-radius:8px;border-collapse:separate;border-spacing:0"><tr><td style="padding:8px 10px;color:#713534;font-size:12px;line-height:1.4;overflow-wrap:anywhere"><strong style="display:block;margin-bottom:2px;color:#A12727;font-size:10px;letter-spacing:.6px">MOTIVO DE LA CANCELACIÓN</strong>' . $this->escape($model['note']) . '</td></tr></table>'
                : '<table role="presentation" width="100%" style="margin-top:20px;border:1px solid #CBD7E6;border-left:5px solid ' . $tone['accent'] . ';background:#F4F7FB"><tr><td style="padding:16px 18px"><strong>Nota</strong><br>' . $this->escape($model['note']) . '</td></tr></table>';
        }
        $truncated = $model['truncated']
            ? '<p style="margin:20px 0 0;color:#465B74">' . ($model['event'] === 'TICKET_CREADO'
                ? '+ ' . (int) $model['omitted_items'] . ' ' . ((int) $model['omitted_items'] === 1 ? 'partida adicional' : 'partidas adicionales') . '. Consulta el ticket completo en R-ERP.'
                : 'Mostrando ' . count($model['items']) . ' de ' . (int) $model['total_items'] . ' partidas. Consulta el ticket completo en R-ERP.') . '</p>'
            : '';
        $itemsHeading = $model['items'] !== []
            ? '<table role="presentation" width="100%" style="margin:2px 0 12px"><tr><td style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#465B74">' . ($model['event'] === 'TICKET_CREADO' ? 'PARTIDAS SOLICITADAS' : (in_array($model['event'], ['TICKET_RESUELTO_PARCIAL', 'TICKET_RESUELTO_TOTAL'], true) && in_array($model['status_label'], ['Aprobado', 'Rechazado', 'Resuelto parcialmente'], true) ? 'RESULTADO POR PARTIDA' : 'PARTIDAS DEL TICKET')) . '</td><td style="border-bottom:1px solid #CBD7E6"></td></tr></table>'
            : '';
        $sectionHeading = trim((string) $model['html_section']) === ''
            ? ''
            : '<table role="presentation" width="100%" style="margin:0 0 18px"><tr><td style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#465B74">' . $this->escape((string) $model['html_section']) . '</td><td style="border-bottom:1px solid #CBD7E6"></td></tr></table>';

        $preheader = '<div style="display:none!important;max-height:0;max-width:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;font-size:1px;line-height:1px">' . $this->escape($model['preheader']) . '</div>';
        $ctaFallback = '<p style="margin:12px 0 0;text-align:center;color:#465B74;font-size:12px;line-height:1.45">Si el botón no funciona, abre este enlace:<br><a href="' . $this->escape($model['cta_url']) . '" style="color:#14579B;overflow-wrap:anywhere">' . $this->escape($model['cta_url']) . '</a></p>';
        $footerNote = is_string($model['footer_note']) && $model['footer_note'] !== ''
            ? '<br><span>' . $this->escape($model['footer_note']) . '</span>'
            : '';

        return '<!doctype html>' . "\n"
            . '<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . $this->escape($model['title']) . '</title>'
            . '<style>@media only screen and (max-width:600px){html,body{width:100%!important;min-width:0!important}body{overflow-x:hidden!important}.mail-shell{width:calc(100vw - 16px)!important;max-width:calc(100vw - 16px)!important;table-layout:fixed!important;border-radius:0!important}.mail-shell table{width:100%!important;max-width:100%!important;table-layout:fixed!important}.mail-pad{padding:24px 18px!important;overflow-wrap:anywhere!important}.mail-pad p{max-width:100%!important;overflow-wrap:anywhere!important;word-break:break-word!important}.head-cell{display:block!important;width:100%!important;max-width:100%!important;box-sizing:border-box!important;text-align:left!important;word-break:break-word!important}.head-cell h1{font-size:24px!important;word-break:break-word!important;overflow-wrap:anywhere!important}.data-cell{display:block!important;width:auto!important;border-right:0!important}.summary-cell{display:block!important;width:100%!important;max-width:100%!important;padding:4px 0!important;box-sizing:border-box!important}.summary-cell > table{width:100%!important;max-width:100%!important}.summary-cell > table > tbody > tr > td{display:block!important;width:100%!important;max-width:100%!important;box-sizing:border-box!important}.summary-cell table{width:100%!important;max-width:100%!important}.summary-cell tr{display:block!important;width:100%!important}.cta{display:block!important;width:auto!important}.partida-card{width:100%!important;max-width:100%!important;table-layout:fixed!important;border-left-width:4px!important}.partida-card td{max-width:100%!important;overflow-wrap:anywhere!important}.partida-card span{white-space:normal!important}.partida-card > tbody > tr > td > table tr{display:block!important}.partida-card > tbody > tr > td > table tr > td{display:block!important;width:100%!important;text-align:left!important;padding-left:0!important}.item-detail-cell{display:block!important;width:auto!important;border-right:0!important;border-bottom:1px solid #CBD7E6!important}}</style>'
            . '</head><body style="margin:0;padding:0;background:#E7EDF6;color:#152238;font-family:Arial,Helvetica,sans-serif">'
            . $preheader
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;max-width:100%;table-layout:fixed;background:#E7EDF6"><tr><td align="center" style="padding:24px 8px;max-width:100%;overflow:hidden">'
            . '<table class="mail-shell" role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#FFFFFF;border:1px solid #CBD7E6;border-radius:14px;overflow:hidden;table-layout:fixed">'
            . '<tr><td style="' . $headerBackground . '"><table role="presentation" width="100%"><tr>'
            . '<td class="head-cell" width="60%" style="padding:' . $headerLeftPadding . ';color:#FFFFFF;vertical-align:top"><p style="' . $headerBrandMargin . ';font-size:12px;letter-spacing:1px;font-weight:bold;opacity:.9">' . $brandMarkup . '</p><h1 style="margin:0 0 8px;font-size:29px;line-height:1.15">' . $this->escape($model['title']) . '</h1><p style="margin:0;color:#E7F3FF;line-height:1.4">' . $this->escape($model['subtitle']) . '</p></td>'
            . '<td class="head-cell" width="40%" style="padding:' . $headerFolioPadding . ';color:#FFFFFF;text-align:right;vertical-align:top"><p style="' . $headerFolioMargin . ';font-size:24px;line-height:1.2;font-weight:bold;white-space:nowrap;word-break:normal;overflow-wrap:normal">' . $this->escape($model['folio']) . '</p><span style="' . $badgeStyle . '">' . $this->escape($model['status_label']) . '</span></td>'
            . '</tr></table></td></tr>' . $headerStripe
            . '<tr><td class="mail-pad" style="padding:30px 28px"><h2 style="margin:0 0 12px;font-size:22px;line-height:1.3">' . $this->escape($model['greeting']) . '</h2><p style="margin:0 0 24px;color:#465B74;line-height:1.55">' . $this->escape($model['summary']) . '</p>'
            . $sectionHeading
            . $metadata . $itemsHeading . $items . $attachments . $note . $truncated
            . '<table role="presentation" width="100%" style="margin-top:26px"><tr><td align="center"><a class="cta" aria-label="Ver ticket" href="' . $this->escape($model['cta_url']) . '" style="display:inline-block;padding:13px 30px;background:#14579B;color:#FFFFFF;text-decoration:none;font-weight:bold;border-radius:7px">' . $this->escape($model['cta_label']) . '</a>' . $ctaFallback . '</td></tr></table>'
            . '</td></tr><tr><td style="padding:20px 24px;border-top:1px solid #CBD7E6;background:#F4F7FB;text-align:center;color:#465B74;font-size:12px;line-height:1.55"><strong style="color:#152238">' . $this->escape($model['system_name']) . ' · Correo automático</strong><br><span>' . $this->escape($model['footer']) . '</span>' . $footerNote . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    /** @param list<array{label:string,value:string}> $metadata */
    private function htmlMetadata(array $metadata): string
    {
        if ($metadata === []) {
            return '';
        }

        if (count($metadata) === 3) {
            $isApprovalSummary = strtolower($metadata[1]['label']) === 'partida'
                && strtolower($metadata[2]['label']) === 'resultado';
            $widths = $isApprovalSummary ? ['48%', '22%', '30%'] : ['48%', '27%', '25%'];
            $cells = '';
            foreach ($metadata as $index => $entry) {
                $isTotal = strtolower($entry['label']) === 'total de partidas';
                $isApprovalResult = $isApprovalSummary && strtolower($entry['label']) === 'resultado';
                $background = $isApprovalResult ? '#EAF8F3' : ($isTotal ? '#EAF4FF' : '#F4F7FB');
                $border = $isApprovalResult ? '#A7DCC8' : ($isTotal ? '#9DC8EF' : '#D9E2EC');
                $visibleLabel = $isTotal ? 'PARTIDAS' : $entry['label'];
                $cells .= '<td class="summary-cell" width="' . $widths[$index] . '" align="center" style="width:' . $widths[$index] . ';padding:2px;text-align:center;vertical-align:middle"><div style="padding:8px 10px;background:' . $background . ';border:1px solid ' . $border . ';border-radius:8px;overflow-wrap:anywhere"><span style="display:block;margin-bottom:2px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.65px;text-transform:uppercase;text-align:center;line-height:1.2">' . $this->escape($visibleLabel) . '</span><strong style="display:block;color:#152238;font-size:14px;line-height:1.2;overflow-wrap:anywhere;text-align:center">' . $this->escape($entry['value']) . '</strong></div></td>';
            }

            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:-3px -3px 14px;width:calc(100% + 6px);border-collapse:collapse;border-spacing:0;table-layout:fixed"><tr>' . $cells . '</tr></table>';
        }

        $isResolutionSummary = count($metadata) === 5
            && strtolower($metadata[2]['label']) === 'aprobadas'
            && strtolower($metadata[3]['label']) === 'rechazadas'
            && strtolower($metadata[4]['label']) === 'total de partidas';
        if ($isResolutionSummary) {
            return '<table role="presentation" width="100%" style="margin:-4px -4px 6px;width:calc(100% + 8px);border-collapse:collapse;border-spacing:0;table-layout:fixed"><tr>'
                . $this->summaryCells(array_slice($metadata, 0, 2), '50%')
                . '</tr></table><table role="presentation" width="100%" style="margin:-4px -4px 14px;width:calc(100% + 8px);border-collapse:collapse;border-spacing:0;table-layout:fixed"><tr>'
                . $this->summaryCells(array_slice($metadata, 2), '33.333%')
                . '</tr></table>';
        }

        $rows = '';
        $rowGroups = array_chunk($metadata, 2);
        foreach ($rowGroups as $row) {
            $rows .= '<tr>';
            $cellWidth = count($row) === 3 ? '33.333%' : '50%';
            foreach ($row as $entry) {
                $isTotal = strtolower($entry['label']) === 'total de partidas';
                $background = $isTotal ? '#EAF4FF' : '#F4F7FB';
                $border = $isTotal ? '#9DC8EF' : '#D9E2EC';
                $rows .= '<td class="summary-cell" width="' . $cellWidth . '" style="width:' . $cellWidth . ';padding:4px;vertical-align:top;box-sizing:border-box"><table role="presentation" width="100%" style="border-collapse:separate;border-spacing:0;table-layout:fixed"><tr><td style="padding:12px 13px;background:' . $background . ';border:1px solid ' . $border . ';border-radius:8px;vertical-align:top"><span style="display:block;margin-bottom:5px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.7px;text-transform:uppercase">' . $this->escape($entry['label']) . '</span><strong style="display:block;color:#152238;font-size:15px;line-height:1.35;overflow-wrap:anywhere">' . $this->escape($entry['value']) . '</strong></td></tr></table></td>';
            }
            if (count($row) === 1) {
                $rows .= '<td class="summary-cell" width="50%" style="width:50%;padding:4px;vertical-align:top"></td>';
            }
            $rows .= '</tr>';
        }

        return '<table role="presentation" width="100%" style="margin:-4px -4px 14px;width:calc(100% + 8px);border-collapse:collapse;border-spacing:0;table-layout:fixed">' . $rows . '</table>';
    }

    /** @param list<array{label:string,value:string}> $entries */
    private function summaryCells(array $entries, string $cellWidth): string
    {
        $cells = '';
        foreach ($entries as $entry) {
            $isTotal = strtolower($entry['label']) === 'total de partidas';
            $background = $isTotal ? '#EAF4FF' : '#F4F7FB';
            $border = $isTotal ? '#9DC8EF' : '#D9E2EC';
            $cells .= '<td class="summary-cell" width="' . $cellWidth . '" style="width:' . $cellWidth . ';padding:4px;vertical-align:top;box-sizing:border-box"><table role="presentation" width="100%" style="border-collapse:separate;border-spacing:0;table-layout:fixed"><tr><td style="padding:12px 13px;background:' . $background . ';border:1px solid ' . $border . ';border-radius:8px;vertical-align:top"><span style="display:block;margin-bottom:5px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.7px;text-transform:uppercase">' . $this->escape($entry['label']) . '</span><strong style="display:block;color:#152238;font-size:15px;line-height:1.35;overflow-wrap:anywhere">' . $this->escape($entry['value']) . '</strong></td></tr></table></td>';
        }

        return $cells;
    }

    /** @param list<array<string, mixed>> $items */
    private function htmlItems(array $items, string $event, bool $grouped = false): string
    {
        if ($event === 'TICKET_CREADO') {
            return $this->htmlCreatedItems($items);
        }

        if ($event === 'TICKET_RESUELTO_TOTAL' && !$grouped
            && count(array_filter($items, static fn (array $item): bool => (string) $item['item_status'] === 'APROBADA')) === count($items)) {
            return '<p style="margin:4px 0 8px;color:#285C41;font-size:12px;font-weight:bold">Partidas autorizadas</p>'
                . $this->htmlItems($items, $event, true);
        }

        if ($event === 'TICKET_RESUELTO_TOTAL' && !$grouped
            && count(array_filter($items, static fn (array $item): bool => (string) $item['item_status'] === 'RECHAZADA')) === count($items)) {
            return '<p style="margin:4px 0 8px;color:#8A3029;font-size:12px;font-weight:bold">Partidas rechazadas</p>'
                . $this->htmlItems($items, $event, true);
        }

        if ($event === 'TICKET_RESUELTO_PARCIAL' && !$grouped) {
            $approved = array_values(array_filter(
                $items,
                static fn (array $item): bool => (string) $item['item_status'] === 'APROBADA'
            ));
            $rejected = array_values(array_filter(
                $items,
                static fn (array $item): bool => (string) $item['item_status'] === 'RECHAZADA'
            ));
            $html = '';
            if ($approved !== []) {
                $html .= '<p style="margin:4px 0 8px;color:#285C41;font-size:12px;font-weight:bold">Partidas autorizadas</p>'
                    . $this->htmlItems($approved, 'TICKET_RESUELTO_PARCIAL', true);
            }
            if ($rejected !== []) {
                $html .= '<p style="margin:14px 0 8px;color:#8A3029;font-size:12px;font-weight:bold">Partidas rechazadas</p>'
                    . $this->htmlItems($rejected, 'TICKET_RESUELTO_PARCIAL', true);
            }

            return $html;
        }

        $html = '';
        foreach ($items as $item) {
            if (in_array($event, ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL'], true)
                && $grouped
                && (string) $item['item_status'] === 'APROBADA') {
                $html .= $this->htmlApprovedResolvedItem($item);
                continue;
            }
            $tone = match ($item['item_tone']) {
                'approved' => ['accent' => '#0A7A58', 'bg' => '#EAF8F3'],
                'rejected' => ['accent' => '#B42318', 'bg' => '#FFF1F0'],
                default => ['accent' => '#0D9EC4', 'bg' => '#EEF8FB'],
            };
            $reference = $this->optionalText($item['reference'] ?? null, 'items.reference');
            $details = '<tr>';
            $detailEntries = [
                'Resultado' => (string) $item['item_status_label'],
                'Unidad SAT' => $item['unidad_sat_label'] ?? null,
                'Clave SAT' => $item['clave_sat_label'] ?? null,
            ];
            $detailIndex = 0;
            foreach ($detailEntries as $label => $value) {
                $displayValue = is_string($value) && trim($value) !== '' ? $value : '—';
                $separator = $detailIndex < count($detailEntries) - 1 ? 'border-right:1px solid #CBD7E6;' : '';
                $details .= '<td class="item-detail-cell" width="33%" style="padding:9px 10px;' . $separator . 'vertical-align:top"><span style="display:block;margin-bottom:3px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.6px;text-transform:uppercase">' . $this->escape($label) . '</span><strong style="font-size:13px;line-height:1.35;overflow-wrap:anywhere">' . $this->escape($displayValue) . '</strong></td>';
                $detailIndex++;
            }
            $details .= '</tr>';
            $response = $this->optionalText($item['response'] ?? null, 'items.response');
            $reason = $this->optionalText($item['reason'] ?? null, 'items.reason');
            $extra = '';
            if ($reason !== null && in_array($event, ['PARTIDA_RECHAZADA', 'TICKET_RESUELTO_PARCIAL', 'TICKET_RESUELTO_TOTAL'], true) && (string) $item['item_status'] === 'RECHAZADA') {
                $extra .= '<table role="presentation" width="100%" style="margin-top:10px;border:1px solid #EABAB7;background:#FFF0EF;border-radius:8px;border-collapse:separate;border-spacing:0"><tr><td style="padding:8px 10px;color:#713534;font-size:12px;line-height:1.4;overflow-wrap:anywhere"><strong style="display:block;margin-bottom:2px;color:#A12727;font-size:10px;letter-spacing:.6px">MOTIVO DEL RECHAZO</strong>' . $this->escape($reason) . '</td></tr></table>';
            }
            if ($response !== null && in_array($event, ['TICKET_RESUELTO_TOTAL', 'PARTIDA_APROBADA', 'TICKET_RESUELTO_PARCIAL'], true) && (string) $item['item_status'] === 'APROBADA') {
                $extra .= '<table role="presentation" width="100%" style="margin-top:14px;border:1px solid #B7DEC4;background:#EEF9F2;border-radius:8px;border-collapse:separate;border-spacing:0"><tr><td style="padding:12px 14px;color:#285C41;line-height:1.5;overflow-wrap:anywhere"><strong style="display:block;margin-bottom:4px;color:#1F7A4D;font-size:11px;letter-spacing:.7px">RESPUESTA DE APROBACIÓN</strong>' . $this->escape($response) . '</td></tr></table>';
            } elseif ($response !== null) {
                $extra .= '<p style="margin:16px 0 0;line-height:1.5"><strong>Respuesta:</strong> ' . $this->escape($response) . '</p>';
            }

            $title = $reference === null ? '' : '<h3 style="margin:0 0 5px;font-size:17px;line-height:1.25;overflow-wrap:anywhere">' . $this->escape($reference) . '</h3>';
            $html .= '<table class="partida-card" role="presentation" width="100%" style="margin:0 0 12px;border:1px solid #CBD7E6;border-left:5px solid ' . $tone['accent'] . ';border-radius:9px;border-collapse:separate;border-spacing:0;background:#F4F7FB"><tr><td style="padding:14px 14px"><table role="presentation" width="100%" style="border-collapse:collapse;border-spacing:0"><tr><td style="vertical-align:top"><span style="display:block;margin-bottom:3px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.8px;text-transform:uppercase">Partida ' . (int) $item['partida_numero'] . '</span>' . $title . '</td><td style="text-align:right;vertical-align:top;padding-left:8px"><span style="display:inline-block;padding:4px 8px;border:1px solid ' . $tone['accent'] . ';border-radius:14px;background:' . $tone['bg'] . ';color:' . $tone['accent'] . ';font-size:10px;font-weight:bold;white-space:nowrap">' . $this->escape((string) $item['item_status_label']) . '</span></td></tr></table><p style="margin:0 0 10px;color:#465B74;line-height:1.4;overflow-wrap:anywhere">' . $this->escape((string) $item['description']) . '</p><table role="presentation" width="100%" style="background:#FFFFFF;border-collapse:collapse;border-spacing:0;table-layout:fixed">' . $details . '</table>' . $extra . '</td></tr></table>';
        }

        return $html;
    }

    /** @param array<string, mixed> $item */
    private function htmlApprovedResolvedItem(array $item): string
    {
        $resultFields = array_values(array_filter([
            ['Resultado', 'Aprobado documentalmente'],
            ['Unidad SAT', $this->optionalText($item['authorized_unit_sat_label'] ?? null, 'items.authorized_unit_sat_label')],
            ['Clave SAT', $this->optionalText($item['authorized_sat_key_label'] ?? null, 'items.authorized_sat_key_label')],
        ], static fn (array $field): bool => $field[1] !== null && trim((string) $field[1]) !== ''));
        $resultRows = '';
        foreach (array_chunk($resultFields, 3) as $row) {
            $width = (int) floor(100 / max(count($row), 1));
            foreach ($row as $index => [$label, $value]) {
                $separator = $index < count($row) - 1 ? 'border-right:1px solid #CFE6D9;' : '';
                $resultRows .= '<td class="item-detail-cell" width="' . $width . '%" style="padding:8px 9px;' . $separator . 'vertical-align:top"><span style="display:block;margin-bottom:2px;color:#527064;font-size:10px;font-weight:bold;letter-spacing:.6px;text-transform:uppercase">' . $this->escape($label) . '</span><strong style="font-size:13px;line-height:1.3;overflow-wrap:anywhere">' . $this->escape((string) $value) . '</strong></td>';
            }
        }
        $authorizedFields = array_values(array_filter([
            ['Clave autorizada', $this->optionalText($item['authorized_key'] ?? null, 'items.authorized_key')],
            ['Descripción autorizada', $this->optionalText($item['authorized_description'] ?? null, 'items.authorized_description')],
        ], static fn (array $field): bool => $field[1] !== null && trim((string) $field[1]) !== ''));
        $authorizedRows = '';
        foreach (array_chunk($authorizedFields, 2) as $row) {
            foreach ($row as [$label, $value]) {
                $authorizedRows .= '<td class="item-detail-cell" width="50%" style="padding:4px 6px;vertical-align:top"><span style="display:block;margin-bottom:1px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.6px;text-transform:uppercase">' . $this->escape($label) . '</span><strong style="font-size:13px;line-height:1.25;overflow-wrap:anywhere">' . $this->escape((string) $value) . '</strong></td>';
            }
            if (count($row) === 1) {
                $authorizedRows .= '<td class="item-detail-cell" width="50%" style="padding:4px 6px;vertical-align:top"></td>';
            }
            $authorizedRows .= '</tr>';
        }

        $resultBlock = $resultRows === '' ? '' : '<table role="presentation" width="100%" style="margin:8px 0 10px;background:#FFFFFF;border:1px solid #CFE6D9;border-collapse:collapse;border-spacing:0;table-layout:fixed"><tr>' . $resultRows . '</tr></table>';
        $authorizedBlock = $authorizedRows === '' ? '' : '<table role="presentation" width="100%" style="margin:8px 0 10px;background:#F7FBF8;border:1px solid #B7DEC4;border-radius:6px;border-collapse:separate;border-spacing:0"><tr><td style="padding:9px 10px"><span style="display:block;margin-bottom:5px;color:#285C41;font-size:10px;font-weight:bold;letter-spacing:.6px;text-transform:uppercase">Datos autorizados</span><table role="presentation" width="100%" style="border-collapse:collapse;border-spacing:0;table-layout:fixed">' . $authorizedRows . '</table></td></tr></table>';
        $response = $this->optionalText($item['response'] ?? null, 'items.response');
        $responseBlock = $response === null
            ? ''
            : '<table role="presentation" width="100%" style="margin-top:10px;border:1px solid #B7DEC4;background:#F2FAF4;border-radius:6px;border-collapse:separate;border-spacing:0"><tr><td style="padding:8px 10px;color:#285C41;font-size:12px;line-height:1.4;overflow-wrap:anywhere"><strong style="display:block;margin-bottom:2px;color:#1F7A4D;font-size:10px;letter-spacing:.6px">RESPUESTA</strong>' . $this->escape($response) . '</td></tr></table>';
        $description = $this->escape((string) $item['description']);

        return '<table class="partida-card" role="presentation" width="100%" style="margin:0 0 12px;border:1px solid #B7DEC4;border-left:5px solid #0A7A58;border-radius:9px;border-collapse:separate;border-spacing:0;background:#F4F7FB"><tr><td style="padding:12px 14px"><table role="presentation" width="100%" style="border-collapse:collapse;border-spacing:0"><tr><td style="vertical-align:top"><span style="display:block;margin-bottom:2px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.8px;text-transform:uppercase">Partida ' . (int) $item['partida_numero'] . '</span><h3 style="margin:0;font-size:17px;line-height:1.18;overflow-wrap:anywhere">' . $description . '</h3></td><td style="text-align:right;vertical-align:top;padding-left:8px"><span style="display:inline-block;padding:4px 8px;border:1px solid #0A7A58;border-radius:14px;background:#EAF8F3;color:#0A7A58;font-size:10px;font-weight:bold;white-space:nowrap">Autorizada</span></td></tr></table><table role="presentation" width="100%" style="margin:8px 0 3px;border-collapse:collapse;border-spacing:0"><tr><td style="font-size:10px;font-weight:bold;letter-spacing:.7px;color:#527064;text-transform:uppercase">Resultado</td><td></td></tr></table>' . $resultBlock . $authorizedBlock . $responseBlock . '</td></tr></table>';
    }

    /** @param list<array<string, mixed>> $items */
    private function htmlCreatedItems(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            $tone = ['accent' => '#0D9EC4', 'bg' => '#EEF8FB'];
            $fields = $this->createdLineFields($item);
            $detailRows = '';
            foreach (array_chunk($fields, 2) as $row) {
                $detailRows .= '<tr>';
                foreach ($row as [$label, $value]) {
                    $detailRows .= '<td class="item-detail-cell" width="50%" style="padding:4px 6px;vertical-align:top"><span style="display:block;margin-bottom:1px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.6px;text-transform:uppercase">' . $this->escape($label) . '</span><strong style="font-size:13px;line-height:1.25;overflow-wrap:anywhere">' . $this->escape($value) . '</strong></td>';
                }
                if (count($row) === 1) {
                    $detailRows .= '<td class="item-detail-cell" width="50%" style="padding:6px 8px;vertical-align:top"></td>';
                }
                $detailRows .= '</tr>';
            }

            $description = $this->escape((string) $item['description']);
            $html .= '<table class="partida-card" role="presentation" width="100%" style="margin:0 0 8px;border:1px solid #CBD7E6;border-left:5px solid ' . $tone['accent'] . ';border-radius:8px;border-collapse:separate;border-spacing:0;background:#F4F7FB"><tr><td style="padding:8px 10px"><table role="presentation" width="100%" style="border-collapse:collapse;border-spacing:0"><tr><td style="vertical-align:top"><span style="display:block;margin-bottom:1px;color:#64748B;font-size:10px;font-weight:bold;letter-spacing:.8px;text-transform:uppercase">Partida ' . (int) $item['partida_numero'] . '</span><h3 style="margin:0;font-size:17px;line-height:1.18;overflow-wrap:anywhere">' . $description . '</h3></td><td style="text-align:right;vertical-align:top;padding-left:6px"><span style="display:inline-block;padding:3px 7px;border:1px solid ' . $tone['accent'] . ';border-radius:14px;background:' . $tone['bg'] . ';color:' . $tone['accent'] . ';font-size:10px;font-weight:bold;white-space:nowrap">' . $this->escape((string) $item['item_status_label']) . '</span></td></tr></table>' . ($detailRows === '' ? '' : '<table role="presentation" width="100%" style="margin-top:4px;background:#FFFFFF;border-collapse:collapse;border-spacing:0;table-layout:fixed">' . $detailRows . '</table>') . '</td></tr></table>';
        }

        return $html;
    }

    /** @param array<string, mixed> $item @return list<array{0:string,1:string}> */
    private function createdLineFields(array $item): array
    {
        $fields = [
            ['Modelo', $this->optionalText($item['modelo'] ?? null, 'items.modelo')],
            ['Marca', $this->optionalText($item['marca'] ?? null, 'items.marca')],
            ['Proveedor', $this->optionalText($item['proveedor'] ?? null, 'items.proveedor')],
            ['Clave SAT', $this->optionalText($item['clave_sat_label'] ?? null, 'items.clave_sat_label')],
            ['Unidad SAT', $this->optionalText($item['unidad_sat_label'] ?? null, 'items.unidad_sat_label')],
            ['Moneda', $this->optionalText($item['moneda'] ?? null, 'items.moneda')],
            ['Costo', $this->formatMoney($item['costo'] ?? null)],
            ['Peso', $this->formatDecimal($item['peso'] ?? null)],
            ['Lleva serie', $this->serialLabel($item['lleva_serie'] ?? null)],
            ['Observaciones', $this->optionalText($item['observaciones'] ?? null, 'items.observaciones')],
        ];

        return array_values(array_filter(
            $fields,
            static fn (array $field): bool => $field[1] !== null && trim((string) $field[1]) !== ''
        ));
    }

    private function formatMoney(mixed $value): ?string
    {
        $value = $this->optionalText($value, 'items.costo');
        if ($value === null || preg_match('/^-?\d+(?:\.\d+)?$/', $value) !== 1) {
            return $value;
        }

        $parts = array_pad(explode('.', $value, 2), 2, '');
        $integer = $parts[0];
        $fraction = $parts[1];
        $negative = str_starts_with($integer, '-');
        $integer = ltrim($negative ? substr($integer, 1) : $integer, '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = str_pad($fraction, 3, '0');
        $cents = substr($fraction, 0, 2);
        if ((int) $fraction[2] >= 5) {
            $digits = str_split($integer . $cents);
            for ($index = count($digits) - 1; $index >= 0; $index--) {
                if ($digits[$index] !== '9') {
                    $digits[$index] = (string) ((int) $digits[$index] + 1);
                    break;
                }
                $digits[$index] = '0';
            }
            if ($index < 0) {
                array_unshift($digits, '1');
            }
            $digits = implode('', $digits);
            $integer = substr($digits, 0, -2);
            $cents = substr($digits, -2);
        }

        return ($negative ? '-' : '') . $integer . '.' . $cents;
    }

    private function formatDecimal(mixed $value): ?string
    {
        $value = $this->optionalText($value, 'items.peso');
        if ($value === null || preg_match('/^-?\d+(?:\.\d+)?$/', $value) !== 1) {
            return $value;
        }

        $parts = array_pad(explode('.', $value, 2), 2, '');
        $integer = $parts[0];
        $fraction = $parts[1];
        $negative = str_starts_with($integer, '-');
        $integer = ltrim($negative ? substr($integer, 1) : $integer, '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = rtrim($fraction, '0');

        return ($negative ? '-' : '') . $integer . ($fraction === '' ? '' : '.' . $fraction);
    }

    private function attachmentCopy(int $count): string
    {
        $noun = $count === 1 ? 'archivo' : 'archivos';
        $verb = $count === 1 ? 'revisarlo' : 'revisarlos';

        return 'Este ticket tiene ' . $count . ' ' . $noun
            . ' de soporte. Consulta el ticket para ' . $verb . '.';
    }

    private function serialLabel(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return in_array(strtolower((string) $value), ['1', 'true', 'sí', 'si'], true) ? 'Sí' : 'No';
    }

    /** @param array<string, mixed> $model */
    private function text(array $model): string
    {
        $lines = [
            $this->sanitizePlainTextValue((string) $model['system_name']),
            (string) $model['title'],
            'Folio: ' . $this->sanitizePlainTextValue((string) $model['folio']),
            'Estado: ' . $this->sanitizePlainTextValue((string) $model['status_label']),
            '',
            $this->sanitizePlainTextValue((string) $model['greeting']),
            '',
            $this->sanitizePlainTextValue((string) $model['summary']),
            '',
        ];

        foreach ($model['metadata'] as $entry) {
            $lines[] = $entry['label'] . ': '
                . $this->sanitizePlainTextValue((string) $entry['value']);
        }

        $lines[] = '';
        $lines[] = (string) $model['section'];
        if ($model['items'] !== []) {
            $lines[] = $model['event'] === 'TICKET_CREADO'
                ? 'PARTIDAS SOLICITADAS'
                : ($model['event'] === 'TICKET_RESUELTO_PARCIAL' ? 'RESULTADO POR PARTIDA' : 'PARTIDAS DEL TICKET');
            $groups = in_array($model['event'], ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL'], true)
                ? [
                    'Partidas autorizadas' => array_values(array_filter($model['items'], static fn (array $item): bool => (string) $item['item_status'] === 'APROBADA')),
                    'Partidas rechazadas' => array_values(array_filter($model['items'], static fn (array $item): bool => (string) $item['item_status'] === 'RECHAZADA')),
                ]
                : ['' => $model['items']];
            foreach ($groups as $groupLabel => $groupItems) {
                if ($groupItems === []) {
                    continue;
                }
                if ($groupLabel !== '') {
                    $lines[] = '';
                    $lines[] = $groupLabel;
                }
                foreach ($groupItems as $item) {
                $lines[] = '';
                $lines[] = 'Partida '
                    . $this->sanitizePlainTextValue((string) $item['partida_numero'])
                    . ': '
                    . $this->sanitizePlainTextValue((string) $item['description']);
                $lines[] = 'Resultado: '
                    . $this->sanitizePlainTextValue((string) $item['item_status_label']);
                $lineFields = $model['event'] === 'TICKET_CREADO'
                    ? $this->createdLineFields($item)
                    : (in_array($model['event'], ['TICKET_RESUELTO_TOTAL', 'TICKET_RESUELTO_PARCIAL'], true)
                        && (string) $item['item_status'] === 'APROBADA'
                        ? [
                            ['Resultado', 'Aprobado documentalmente'],
                            ['Unidad SAT autorizada', $item['authorized_unit_sat_label'] ?? null],
                            ['Clave SAT autorizada', $item['authorized_sat_key_label'] ?? null],
                            ['Clave autorizada', $item['authorized_key'] ?? null],
                            ['Descripción autorizada', $item['authorized_description'] ?? null],
                            ['Respuesta', $item['response'] ?? null],
                        ]
                        : ($model['event'] === 'TICKET_RESUELTO_TOTAL' && (string) $item['item_status'] === 'RECHAZADA'
                            ? [
                                ['Unidad SAT', $item['unidad_sat_label'] ?? null],
                                ['Clave SAT', $item['clave_sat_label'] ?? null],
                                ['Motivo del rechazo', $item['reason'] ?? null],
                                ['Respuesta', $item['response'] ?? null],
                            ]
                        : [
                            ['Referencia', $item['reference'] ?? null],
                            ['Unidad SAT', $item['unidad_sat_label'] ?? null],
                            ['Clave SAT', $item['clave_sat_label'] ?? null],
                            ['Motivo', $item['reason'] ?? null],
                            ['Respuesta', $item['response'] ?? null],
                        ]));
                foreach ($lineFields as [$label, $value]) {
                    if (is_string($value) && trim($value) !== '') {
                        $lines[] = $label . ': ' . $this->sanitizePlainTextValue($value);
                    }
                }
                }
            }
        }

        if ($model['attachments_count'] > 0) {
            $lines[] = '';
            $lines[] = 'Adjuntos: ' . $this->attachmentCopy((int) $model['attachments_count']);
        }
        if (is_string($model['note']) && trim($model['note']) !== '') {
            $lines[] = '';
            $lines[] = ($model['event'] === 'TICKET_CANCELADO' ? 'Motivo de cancelación: ' : 'Nota: ')
                . $this->sanitizePlainTextValue($model['note']);
        }
        if ($model['truncated']) {
            $lines[] = '';
            $lines[] = $model['event'] === 'TICKET_CREADO'
                ? '+ ' . (int) $model['omitted_items'] . ' ' . ((int) $model['omitted_items'] === 1 ? 'partida adicional' : 'partidas adicionales') . '. Consulta el ticket completo en R-ERP.'
                : 'Mostrando ' . count($model['items']) . ' de ' . (int) $model['total_items'] . ' partidas. Consulta el ticket completo en R-ERP.';
        }

        $lines[] = '';
        $lines[] = 'Ver ticket:';
        $lines[] = (string) $model['cta_url'];
        $lines[] = '';
        $lines[] = $this->sanitizePlainTextValue((string) $model['system_name'])
            . ' · Correo automático';
        $lines[] = $this->sanitizePlainTextValue((string) $model['footer']);
        if (is_string($model['footer_note']) && $model['footer_note'] !== '') {
            $lines[] = $this->sanitizePlainTextValue($model['footer_note']);
        }

        return implode("\r\n", $lines);
    }

    private function validateUrl(string $url): void
    {
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            throw new ProductTicketEmailTemplateValidationException('cta.url is invalid.');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new ProductTicketEmailTemplateValidationException('cta.url must be absolute.');
        }
        if (!in_array(strtolower((string) $parts['scheme']), ['https', 'http'], true)) {
            throw new ProductTicketEmailTemplateValidationException('cta.url scheme is not allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new ProductTicketEmailTemplateValidationException('cta.url contains disallowed components.');
        }
    }

    /** @param array<mixed> $value */
    private function assertNoForbiddenKeys(array $value, string $path): void
    {
        foreach ($value as $key => $nested) {
            if (is_string($key) && in_array(strtolower($key), self::FORBIDDEN_KEYS, true)) {
                throw new ProductTicketEmailTemplateValidationException($path . ' contains a prohibited field.');
            }
            if (is_array($nested)) {
                $this->assertNoForbiddenKeys($nested, $path);
            }
        }
    }

    private function requiredText(mixed $value, string $field): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new ProductTicketEmailTemplateValidationException($field . ' is required.');
        }
        $this->assertText($value, $field);
        return $value;
    }

    private function optionalText(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $this->assertText($value, $field);
        return $value;
    }

    private function assertText(string $value, string $field): void
    {
        if (preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            throw new ProductTicketEmailTemplateValidationException($field . ' contains invalid text.');
        }
    }

    private function assertHeaderValue(string $value, string $field): void
    {
        if (preg_match('/[\r\n\x00-\x1F\x7F]/', $value) === 1) {
            throw new ProductTicketEmailTemplateValidationException($field . ' contains invalid header characters.');
        }
    }

    private function dateValue(mixed $value): ?DateTimeImmutable
    {
        return $value instanceof DateTimeImmutable ? $value : null;
    }

    private function formatDate(mixed $value, string $timezone): string
    {
        if (!$value instanceof DateTimeImmutable) {
            throw new ProductTicketEmailTemplateValidationException('date value is required.');
        }
        return $value->setTimezone(new DateTimeZone($timezone))->format('d/m/Y H:i');
    }

    private function formatDateOnly(mixed $value, string $timezone): string
    {
        if (!$value instanceof DateTimeImmutable) {
            throw new ProductTicketEmailTemplateValidationException('date value is required.');
        }
        return $value->setTimezone(new DateTimeZone($timezone))->format('d/m/Y');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function sanitizePlainTextValue(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $value = str_replace("\n", ' ', $value);

        return str_replace(['<', '>'], ['&lt;', '&gt;'], $value);
    }
}
