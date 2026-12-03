<?php

declare(strict_types=1);

use App\Domain\Mail\ProductTicketEmailTemplatePayloadBuilder;
use App\Domain\Mail\ProductTicketEmailTemplateRenderer;

define('BASE_PATH', dirname(__DIR__, 2));
require BASE_PATH . '/bootstrap/autoload.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$builder = new ProductTicketEmailTemplatePayloadBuilder(
    'http://localhost:8000',
    'America/Mexico_City',
    true
);
$renderer = new ProductTicketEmailTemplateRenderer();

$ticket = static function (array $overrides = []): array {
    return array_replace([
        'id' => 903,
        'folio' => 'QA-900003',
        'estado' => 'EN_REVISION',
        'empresa_nombre' => 'Empresa QA & Refrigeración',
        'almacen_nombre' => 'Almacén Norte',
        'almacen_codigo' => 'NTE',
        'solicitante_username' => 'qa.user',
        'observaciones_generales' => null,
        'total_partidas' => 1,
        'partidas_aprobadas' => 0,
        'partidas_rechazadas' => 0,
        'cancelado_at' => null,
        'motivo_cancelacion' => null,
        'cancelado_por_username' => null,
        'created_at' => '2026-12-03 10:00:00',
    ], $overrides);
};

$line = [
    'numero_partida' => 1,
    'estado' => 'EN_REVISION',
    'modelo' => 'QA-MOD-001',
    'marca_texto' => 'Marca QA',
    'descripcion' => 'Analizador QA para correo',
    'proveedor_texto' => 'Proveedor QA',
    'moneda_codigo' => 'MXN',
    'moneda_nombre' => 'Peso mexicano',
    'costo_sugerido' => '324.00',
    'peso' => '1.23',
    'lleva_serie' => 1,
    'observaciones' => 'Observación QA',
    'unidad_sat_codigo' => 'H87',
    'unidad_sat_nombre' => 'Pieza',
    'clave_sat_codigo' => '43211731',
    'clave_sat_descripcion' => 'Analizador de datos',
];

$render = static function (array $data) use ($builder, $renderer): string {
    $payload = $builder->build('TICKET_CREADO', $data, [$GLOBALS['visual_3b_line']], 0);
    return $renderer->render('TICKET_CREADO', $payload)->textBody . "\n---HTML---\n" . $renderer->render('TICKET_CREADO', $payload)->htmlBody;
};

$GLOBALS['visual_3b_line'] = $line;
$greetingPrimary = $render($ticket([
    'solicitante_nombre' => 'JESÚS',
    'solicitante_apellido_paterno' => 'GUEVARA',
]))
;
$greetingNameOnly = $render($ticket(['solicitante_nombre' => 'JESÚS']));
$greetingDisplayName = $render($ticket(['display_name' => 'Equipo QA']));
$greetingUsername = $render($ticket());

$assert(str_contains($greetingPrimary, 'Hola Jesús Guevara,'), 'First-name plus paternal greeting failed.');
$assert(str_contains($greetingNameOnly, 'Hola Jesús,'), 'Name-only greeting fallback failed.');
$assert(str_contains($greetingDisplayName, 'Hola Equipo QA,'), 'Display-name greeting fallback failed.');
$assert(str_contains($greetingUsername, 'Hola qa.user,'), 'Username greeting fallback failed.');

$html = substr($greetingPrimary, strpos($greetingPrimary, '---HTML---') + 10);
$assert(str_contains($html, 'Almacén Norte'), 'Warehouse was removed from the visual contract.');
$assert(!str_contains($html, 'Empresa QA &amp; Refrigeración'), 'Company must remain hidden for TICKET_CREADO.');
$assert(str_contains($html, 'width="50%"'), 'Desktop two-column grid contract was removed.');
$assert(str_contains($html, 'display:block!important'), 'Mobile stack contract was removed.');
$assert(str_contains($html, 'PARTIDAS SOLICITADAS'), 'Requested-lines heading was removed.');
foreach (['Modelo', 'Marca', 'Proveedor', 'Clave SAT', 'Unidad SAT', 'Moneda', 'Costo', 'Peso', 'Lleva serie', 'Observaciones'] as $label) {
    $assert(str_contains($html, $label), 'Line field missing: ' . $label);
}
$assert(str_contains($html, 'padding:8px 10px'), 'Line card was not compacted.');
$assert(str_contains($html, 'padding:4px 6px'), 'Line detail rows were not compacted.');
$assert(str_contains($html, 'margin-top:4px'), 'Line grid spacing was not compacted.');
$attachmentsPayload = $builder->build('TICKET_CREADO', $ticket([
    'solicitante_nombre' => 'JESÚS',
    'solicitante_apellido_paterno' => 'GUEVARA',
]), [$line], 1);
$attachmentsHtml = $renderer->render('TICKET_CREADO', $attachmentsPayload)->htmlBody;
$assert(str_contains($attachmentsHtml, 'margin-top:12px;border:1px solid #D9E2EC'), 'Attachments block was not visually softened.');
$assert(str_contains($attachmentsHtml, 'padding:9px 12px'), 'Attachments block was not compacted.');
$assert(str_contains($attachmentsHtml, 'font-size:11px;letter-spacing:.5px'), 'Attachments title hierarchy was not reduced.');
$assert(str_contains($attachmentsHtml, 'font-size:12px;line-height:1.35'), 'Attachments body hierarchy was not reduced.');
$assert(str_contains($html, 'REFRIGERACIÓN'), 'UTF-8 brand text failed.');
$assert(str_contains($html, 'Sí'), 'UTF-8 serial label failed.');
$assert(!str_contains($html, 'Costo sugerido'), 'Old cost label reappeared.');

$renderVariant = static function (string $cost, string $weight, int $attachments) use ($builder, $renderer, $ticket, $line): array {
    $variantLine = array_replace($line, [
        'costo_sugerido' => $cost,
        'peso' => $weight,
    ]);
    $payload = $builder->build('TICKET_CREADO', $ticket(), [$variantLine], $attachments);
    $rendered = $renderer->render('TICKET_CREADO', $payload);

    return [$rendered->htmlBody, $rendered->textBody];
};

[$costHtml, $costText] = $renderVariant('324.000000', '1.230000', 0);
$assert(str_contains($costHtml, '>324.00<') && str_contains($costText, 'Costo: 324.00'), 'Cost precision was not humanized.');
[$costHtml, $costText] = $renderVariant('324.500000', '1.000000', 0);
$assert(str_contains($costHtml, '>324.50<') && str_contains($costText, 'Costo: 324.50'), 'Half-cent cost formatting failed.');
[$costHtml, $costText] = $renderVariant('0.000000', '1.200000', 0);
$assert(str_contains($costHtml, '>0.00<') && str_contains($costText, 'Costo: 0.00'), 'Zero cost formatting failed.');
$assert(str_contains($costHtml, '>1.2<') && str_contains($costText, 'Peso: 1.2'), 'Variable weight formatting failed.');
[$costHtml, $costText] = $renderVariant('10.00', '0.125000', 0);
$assert(str_contains($costHtml, '>0.125<') && str_contains($costText, 'Peso: 0.125'), 'Precise weight formatting failed.');

[$attachmentHtml, $attachmentText] = $renderVariant('324.00', '1.23', 1);
$assert(str_contains($attachmentHtml, 'Este ticket tiene 1 archivo de soporte. Consulta el ticket para revisarlo.'), 'Singular attachment copy failed in HTML.');
$assert(str_contains($attachmentText, 'Adjuntos: Este ticket tiene 1 archivo de soporte. Consulta el ticket para revisarlo.'), 'Singular attachment copy failed in text.');
[$attachmentHtml, $attachmentText] = $renderVariant('324.00', '1.23', 2);
$assert(str_contains($attachmentHtml, 'Este ticket tiene 2 archivos de soporte. Consulta el ticket para revisarlos.'), 'Plural attachment copy failed in HTML.');
$assert(str_contains($attachmentText, 'Adjuntos: Este ticket tiene 2 archivos de soporte. Consulta el ticket para revisarlos.'), 'Plural attachment copy failed in text.');
$assert(!str_contains($attachmentHtml, 'archivo(s)'), 'Parenthesized attachment copy remains in HTML.');
$assert(!str_contains($attachmentText, 'archivo(s)'), 'Parenthesized attachment copy remains in text.');
$assert(!str_contains($costHtml, 'Adjuntos:'), 'Zero attachment policy was changed.');

echo json_encode([
    'pass' => true,
    'greeting_first_name_paternal' => true,
    'greeting_name_fallback' => true,
    'greeting_display_name_fallback' => true,
    'greeting_username_fallback' => true,
    'company_hidden' => true,
    'warehouse_visible' => true,
    'line_fields_preserved' => true,
    'desktop_grid_preserved' => true,
    'mobile_stack_preserved' => true,
    'compact_density' => true,
    'utf8' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
