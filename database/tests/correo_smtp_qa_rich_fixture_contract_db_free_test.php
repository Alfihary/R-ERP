<?php

declare(strict_types=1);

use App\Domain\Mail\QaMailContext;
use App\Domain\Mail\QaMailValidationException;
use App\Domain\Mail\SmtpQaFixtureIntentService;

define('BASE_PATH', dirname(__DIR__, 2));
require BASE_PATH . '/bootstrap/autoload.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$context = QaMailContext::fromCli(
    'qa.fixture@example.test',
    'local',
    QaMailContext::DATABASE,
    QaMailContext::DATABASE,
    QaMailContext::DATABASE,
    QaMailContext::DATABASE,
    QaMailContext::EVENT,
    'YES',
    QaMailContext::RICH_TICKET_CREATED
);
$assert($context->fixtureKind() === QaMailContext::RICH_TICKET_CREATED, 'Rich fixture kind was not preserved.');

$line = [
    'descripcion' => 'Analizador QA para correo',
    'modelo' => 'QA-MOD-001',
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
    'observaciones' => 'Partida QA controlada.',
];
$assert(SmtpQaFixtureIntentService::isCompleteRichLine($line), 'Complete rich line was rejected.');

$missing = $line;
unset($missing['costo_sugerido']);
$assert(!SmtpQaFixtureIntentService::isCompleteRichLine($missing), 'Missing rich line field was accepted.');

$invalidSerial = $line;
$invalidSerial['lleva_serie'] = 'true';
$assert(!SmtpQaFixtureIntentService::isCompleteRichLine($invalidSerial), 'Invalid serial flag was accepted.');

$invalidKindRejected = false;
try {
    QaMailContext::fromCli(
        'qa.fixture@example.test',
        'local',
        QaMailContext::DATABASE,
        QaMailContext::DATABASE,
        QaMailContext::DATABASE,
        QaMailContext::DATABASE,
        QaMailContext::EVENT,
        'YES',
        'UNAUTHORIZED_KIND'
    );
} catch (QaMailValidationException) {
    $invalidKindRejected = true;
}
$assert($invalidKindRejected, 'Unauthorized fixture kind was accepted.');

$source = static fn (string $path): string => (string) file_get_contents(BASE_PATH . '/' . $path);
$outboxSource = $source('app/Domain/Tickets/ProductTicketEmailOutboxService.php');
$preflightSource = $source('database/correo-smtp-qa-envio.php');
$assert(str_contains($outboxSource, 'RICH_TICKET_CREATED'), 'Rich QA guard is missing from outbox service.');
$assert(str_contains($preflightSource, 'RICH_PHASE'), 'Rich QA guard is missing from preflight.');

echo json_encode([
    'pass' => true,
    'rich_fixture_kind' => true,
    'complete_line_accepted' => true,
    'missing_field_rejected' => true,
    'invalid_serial_rejected' => true,
    'unauthorized_kind_rejected' => true,
    'rich_outbox_guard_present' => true,
    'rich_preflight_guard_present' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
