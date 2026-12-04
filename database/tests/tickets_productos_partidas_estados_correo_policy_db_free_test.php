<?php

declare(strict_types=1);

$base = dirname(__DIR__, 2);

spl_autoload_register(static function (string $class) use ($base): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }

    $path = $base . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$serviceSource = file_get_contents($base . '/app/Domain/Tickets/ProductRequestTicketService.php') ?: '';
$renderer = new App\Domain\Mail\ProductTicketEmailTemplateRenderer();
$builder = new App\Domain\Mail\ProductTicketEmailTemplatePayloadBuilder('http://localhost', 'UTC', true);

$ticket = static function (string $state): array {
    return [
        'id' => 901,
        'folio' => 'BO-000901',
        'estado' => $state,
        'created_at' => '2026-12-03 12:00:00',
        'cancelado_at' => null,
        'empresa_nombre' => 'Empresa QA',
        'almacen_nombre' => 'Almacén QA',
        'observaciones_generales' => 'Prueba',
        'partidas_aprobadas' => 1,
        'partidas_rechazadas' => 1,
        'total_partidas' => 2,
        'motivo_cancelacion' => null,
        'cancelado_por_username' => null,
        'solicitante_username' => 'solicitante',
        'solicitante_nombre' => 'Jesus',
        'solicitante_apellido_paterno' => 'Guevara',
    ];
};

$line = static function (int $number, string $status): array {
    return [
        'partida_id' => $number,
        'numero_partida' => $number,
        'descripcion' => 'Producto QA ' . $number,
        'modelo' => 'QA-MOD-' . str_pad((string) $number, 3, '0', STR_PAD_LEFT),
        'marca_texto' => 'Marca QA',
        'proveedor_texto' => 'Proveedor QA',
        'clave_sat_codigo' => '43211731',
        'clave_sat_descripcion' => 'Analizador de datos',
        'unidad_sat_codigo' => 'H87',
        'unidad_sat_nombre' => 'Pieza',
        'moneda_codigo' => 'MXN',
        'moneda_nombre' => 'Peso mexicano',
        'costo_sugerido' => '324.00',
        'peso' => '1.23',
        'lleva_serie' => 1,
        'observaciones' => $status === 'APROBADA' ? 'Observación QA autorizada' : null,
        'clave_autorizada' => $status === 'APROBADA' ? 'QA-PROD-' . $number : null,
        'descripcion_autorizada' => $status === 'APROBADA'
            ? ($number === 1 ? 'Analizador QA autorizado para captura en catálogo' : 'Controlador QA autorizado para captura en catálogo')
            : null,
        'unidad_sat_autorizada_codigo' => $status === 'APROBADA' ? 'H87' : null,
        'unidad_sat_autorizada_nombre' => $status === 'APROBADA' ? 'Pieza' : null,
        'clave_sat_autorizada_codigo' => $status === 'APROBADA' ? ($number === 1 ? '43211731' : '39121004') : null,
        'clave_sat_autorizada_descripcion' => $status === 'APROBADA'
            ? ($number === 1 ? 'Analizador de datos' : 'Fuentes de alimentación')
            : null,
        'estado' => $status,
        'item_status' => $status,
        'motivo_rechazo' => $status === 'RECHAZADA' ? 'Motivo QA' : null,
        'comentario_resolucion' => $status === 'APROBADA'
            ? ($number === 1 ? 'Autorización QA confirmada' : 'Partida autorizada documentalmente')
            : null,
        'respuesta_autorizacion' => null,
        'resuelto_at' => '2026-12-03 12:01:00',
    ];
};

$approved = $renderer->render(
    'TICKET_RESUELTO_TOTAL',
    $builder->build('TICKET_RESUELTO_TOTAL', $ticket('APROBADO'), [$line(1, 'APROBADA'), $line(2, 'APROBADA')], 0)
);
$rejectedLineOne = $line(1, 'RECHAZADA');
$rejectedLineOne['descripcion'] = 'Analizador QA para correo 1';
$rejectedLineOne['motivo_rechazo'] = 'No cumple con la especificación solicitada.';
$rejectedLineTwo = $line(2, 'RECHAZADA');
$rejectedLineTwo['descripcion'] = 'Controlador QA para correo 2';
$rejectedLineTwo['clave_sat_codigo'] = '39121004';
$rejectedLineTwo['clave_sat_descripcion'] = 'Fuentes de alimentación';
$rejectedLineTwo['motivo_rechazo'] = 'La información técnica proporcionada es insuficiente.';
$rejected = $renderer->render(
    'TICKET_RESUELTO_TOTAL',
    $builder->build('TICKET_RESUELTO_TOTAL', $ticket('RECHAZADO'), [$rejectedLineOne, $rejectedLineTwo], 0)
);
$partial = $renderer->render(
    'TICKET_RESUELTO_PARCIAL',
    $builder->build('TICKET_RESUELTO_PARCIAL', $ticket('RESUELTO_PARCIAL'), [$line(1, 'APROBADA'), $line(2, 'RECHAZADA')], 0)
);
$cancelledTicket = $ticket('CANCELADO');
$cancelledTicket['folio'] = 'BO-000904';
$cancelledTicket['cancelado_at'] = '2026-12-04 14:00:00';
$cancelledTicket['motivo_cancelacion'] = 'Solicitud cancelada porque ya no se requiere el alta del producto.';
$cancelledTicket['cancelado_por_username'] = 'admin.qa';
$cancelled = $renderer->render(
    'TICKET_CANCELADO',
    $builder->build('TICKET_CANCELADO', $cancelledTicket, [$line(1, 'EN_REVISION'), $line(2, 'EN_REVISION')], 0)
);

$assert(str_contains($serviceSource, "'TICKET_RESUELTO_PARCIAL'"), 'Partial aggregate notification is missing.');
$assert(str_contains($serviceSource, "'TICKET_RESUELTO_TOTAL'"), 'Total aggregate notification is missing.');
$assert(!str_contains($serviceSource, "elseif (\$event === 'PARTIDA_RECHAZADA')"), 'Intermediate rejection notification is still wired.');
$assert($approved->subject === '[R-ERP] Ticket BO-000901 aprobado', 'Approved subject is invalid.');
$assert(str_contains($approved->htmlBody, 'Ticket aprobado'), 'Full approval header title is missing.');
$assert(str_contains($approved->htmlBody, 'La solicitud fue revisada y todas sus partidas fueron autorizadas.'), 'Full approval subtitle is missing.');
$assert(str_contains($approved->htmlBody, '>Aprobado<'), 'Human approved badge is missing.');
$assert(!str_contains($approved->htmlBody, '>APROBADO<') && !str_contains($approved->htmlBody, 'TICKET_RESUELTO_TOTAL'), 'Technical full approval status leaked into HTML.');
$assert(str_contains($approved->htmlBody, 'Aprobadas') && str_contains($approved->htmlBody, 'Total de partidas'), 'Full approval summary counts are missing.');
$assert(!str_contains($approved->htmlBody, 'Rechazadas'), 'Zero rejected count should be hidden for full approval.');
$assert(!str_contains($approved->textBody, 'Rechazadas: 0'), 'Zero rejected count should be hidden from full approval plain text.');
$assert(substr_count($approved->htmlBody, 'Datos autorizados') === 2, 'Full approval must render two authorized result cards.');
$assert(substr_count($approved->htmlBody, 'Partidas autorizadas') === 1 && !str_contains($approved->htmlBody, 'Partidas rechazadas'), 'Full approval grouping is incorrect.');
$assert(str_contains($approved->htmlBody, 'Aprobado documentalmente') && str_contains($approved->textBody, 'Resultado: Aprobado documentalmente'), 'Full approval documentary result is missing.');
$assert(str_contains($approved->htmlBody, '/tickets/productos/folio/BO-000901'), 'Full approval folio CTA is missing.');
$assert(str_contains($approved->textBody, 'Partidas autorizadas') && substr_count($approved->textBody, 'Clave autorizada: QA-PROD-1') === 1, 'Full approval plain text is incomplete.');
$assert($rejected->subject === '[R-ERP] Ticket BO-000901 rechazado', 'Rejected subject is invalid.');
$assert(str_contains($rejected->htmlBody, 'Ticket rechazado'), 'Full rejection header title is missing.');
$assert(str_contains($rejected->htmlBody, 'La solicitud fue revisada y todas sus partidas fueron rechazadas.'), 'Full rejection subtitle is missing.');
$assert(str_contains($rejected->htmlBody, '>Rechazado<'), 'Human rejected badge is missing.');
$assert(!str_contains($rejected->htmlBody, '>RECHAZADO<') && !str_contains($rejected->htmlBody, 'TICKET_RESUELTO_TOTAL'), 'Technical full rejection status leaked into HTML.');
$assert(str_contains($rejected->htmlBody, 'Rechazadas') && str_contains($rejected->htmlBody, 'Total de partidas'), 'Full rejection summary counts are missing.');
$assert(!str_contains($rejected->htmlBody, 'Aprobadas'), 'Zero approved count should be hidden for full rejection.');
$assert(!str_contains($rejected->textBody, 'Aprobadas: 0'), 'Zero approved count should be hidden from full rejection plain text.');
$assert(substr_count($rejected->htmlBody, 'Partidas rechazadas') === 1 && !str_contains($rejected->htmlBody, 'Partidas autorizadas'), 'Full rejection grouping is incorrect.');
$assert(substr_count($rejected->htmlBody, 'RESULTADO POR PARTIDA') === 1, 'Full rejection result heading is duplicated.');
$assert(substr_count($rejected->htmlBody, 'MOTIVO DEL RECHAZO') === 2, 'Full rejection reasons are missing.');
$assert(str_contains($rejected->htmlBody, 'No cumple con la especificación solicitada.') && str_contains($rejected->htmlBody, 'La información técnica proporcionada es insuficiente.'), 'Full rejection reasons are incomplete.');
$assert(!str_contains($rejected->htmlBody, 'Datos autorizados') && !str_contains($rejected->htmlBody, 'Clave autorizada'), 'Authorized result fields leaked into rejection cards.');
$assert(str_contains($rejected->textBody, 'Resultado: Rechazada') && str_contains($rejected->textBody, 'Motivo del rechazo: No cumple con la especificación solicitada.'), 'Full rejection plain text is incomplete.');
$assert(str_contains($rejected->htmlBody, '/tickets/productos/folio/BO-000901'), 'Full rejection folio CTA is missing.');
$assert($partial->subject === '[R-ERP] Ticket BO-000901 resuelto parcialmente', 'Partial subject is invalid.');
$assert(str_contains($partial->htmlBody, 'Ticket resuelto parcialmente'), 'Partial header title is missing.');
$assert(str_contains($partial->htmlBody, 'Partidas autorizadas'), 'Approved section is missing.');
$assert(str_contains($partial->htmlBody, 'Partidas rechazadas'), 'Rejected section is missing.');
$assert(str_contains($partial->htmlBody, '>Autorizada<'), 'Human approved status is missing.');
$assert(str_contains($partial->htmlBody, '>Rechazada<'), 'Human rejected status is missing.');
$assert(str_contains($partial->htmlBody, 'Motivo QA'), 'Rejection reason is missing.');
$assert(!str_contains($partial->htmlBody, 'RESUELTO_PARCIAL'), 'Technical partial status leaked into HTML.');
$assert(str_contains($partial->textBody, 'Partidas autorizadas'), 'Approved plain-text section is missing.');
$assert(str_contains($partial->textBody, 'Partidas rechazadas'), 'Rejected plain-text section is missing.');
$assert(str_contains($partial->textBody, 'Motivo: Motivo QA'), 'Rejection reason is missing from plain text.');
$assert(str_contains($partial->htmlBody, '/tickets/productos/folio/BO-000901'), 'Partial folio CTA is missing.');
$assert(str_contains($partial->textBody, 'Hola Jesus Guevara'), 'Human greeting is missing from plain text.');
$assert(str_contains($partial->htmlBody, 'Aprobado documentalmente'), 'Documentary approval result is missing.');
$assert(str_contains($partial->htmlBody, 'Datos autorizados'), 'Authorized data block is missing.');
$assert(str_contains($partial->htmlBody, 'Clave autorizada') && str_contains($partial->htmlBody, 'QA-PROD-1'), 'Authorized key is missing.');
$assert(str_contains($partial->htmlBody, 'Descripción autorizada') && str_contains($partial->htmlBody, 'Analizador QA autorizado para captura en catálogo'), 'Authorized description is missing.');
$assert(str_contains($partial->htmlBody, 'Unidad SAT') && str_contains($partial->htmlBody, 'H87') && str_contains($partial->htmlBody, 'Clave SAT') && str_contains($partial->htmlBody, '43211731'), 'Authorized SAT data is incomplete.');
$assert(str_contains($partial->htmlBody, '>RESPUESTA<') && str_contains($partial->htmlBody, 'Autorización QA confirmada'), 'Approval response is missing.');
$assert(str_contains($partial->htmlBody, 'font-size:12px;line-height:1.4;overflow-wrap:anywhere') && str_contains($partial->htmlBody, 'padding:8px 10px'), 'Approval response tone is not compact enough.');
$assert((bool) preg_match('/<tr>.*Aprobadas.*Rechazadas.*Total de partidas.*<\/tr>/s', $partial->htmlBody), 'Resolution summary counts are not aligned in one desktop row.');
$assert(substr_count($partial->htmlBody, 'width="33.333%"') === 3, 'Resolution summary counts do not use three equal columns.');
$assert(str_contains($partial->htmlBody, 'MOTIVO DEL RECHAZO</strong>Motivo QA') && substr_count($partial->htmlBody, 'padding:8px 10px;color:#713534;font-size:12px;line-height:1.4') === 1, 'Rejection reason tone is not aligned with the approval response.');
$assert(!str_contains($partial->htmlBody, '>Producto autorizado<'), 'Master product label must not be used.');
$assert(!str_contains($partial->htmlBody, 'QA-MOD-001') && !str_contains($partial->htmlBody, 'Marca QA') && !str_contains($partial->htmlBody, 'Proveedor QA'), 'Requested-only fields leaked into approved result card.');
$assert(!str_contains($partial->htmlBody, 'MXN') && !str_contains($partial->htmlBody, '324.00') && !str_contains($partial->htmlBody, '1.23') && !str_contains($partial->htmlBody, 'Sí') && !str_contains($partial->htmlBody, 'Observación QA'), 'Requested-only financial or descriptive fields leaked into approved result card.');
$assert(str_contains($partial->textBody, 'Resultado: Aprobado documentalmente') && str_contains($partial->textBody, 'Clave autorizada: QA-PROD-1') && str_contains($partial->textBody, 'Descripción autorizada: Analizador QA autorizado para captura en catálogo'), 'Authorized plain-text result is incomplete.');
$assert(!str_contains($partial->textBody, 'Modelo: QA-MOD-001') && !str_contains($partial->textBody, 'Moneda: MXN') && !str_contains($partial->textBody, 'Costo: 324.00'), 'Requested-only fields leaked into approved plain text.');
$assert($cancelled->subject === '[R-ERP] Ticket BO-000904 cancelado', 'Cancelled subject is invalid.');
$assert(str_contains($cancelled->htmlBody, 'Ticket cancelado') && str_contains($cancelled->htmlBody, '>Cancelado<'), 'Cancelled header is missing.');
$assert(str_contains($cancelled->htmlBody, 'La solicitud fue cancelada y ya no continuará con el proceso de revisión.'), 'Cancelled summary is missing.');
$assert(str_contains($cancelled->htmlBody, 'Almacén'), 'Cancelled warehouse metadata is incomplete.');
$assert(str_contains($cancelled->htmlBody, 'Fecha'), 'Cancelled date metadata is incomplete.');
$assert(str_contains($cancelled->htmlBody, 'PARTIDAS') && str_contains($cancelled->htmlBody, '>2<'), 'Cancelled total metadata is incomplete.');
$assert(!str_contains($cancelled->htmlBody, 'Aprobadas') && !str_contains($cancelled->htmlBody, 'Rechazadas') && !str_contains($cancelled->htmlBody, 'RESULTADO POR PARTIDA'), 'Resolution sections leaked into cancelled email.');
$assert(str_contains($cancelled->htmlBody, 'MOTIVO DE LA CANCELACIÓN') && str_contains($cancelled->htmlBody, 'Solicitud cancelada porque ya no se requiere el alta del producto.'), 'Cancellation reason block is missing.');
$assert(str_contains($cancelled->textBody, 'Motivo de cancelación: Solicitud cancelada porque ya no se requiere el alta del producto.'), 'Cancellation reason is missing from plain text.');
$assert(str_contains($cancelled->htmlBody, '/tickets/productos/folio/BO-000904'), 'Cancelled folio CTA is missing.');

echo "PASS tickets_productos_partidas_estados_correo_policy_db_free\n";
