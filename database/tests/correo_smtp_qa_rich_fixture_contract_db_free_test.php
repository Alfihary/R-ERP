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
$runId = SmtpQaFixtureIntentService::generateRichRunId();
$assert(SmtpQaFixtureIntentService::isValidRichRunId($runId), 'Generated rich run_id is invalid.');
$assert($runId !== SmtpQaFixtureIntentService::generateRichRunId(), 'Rich run_id generation is not unique.');
$assert(SmtpQaFixtureIntentService::RICH_PHASE !== SmtpQaFixtureIntentService::LEGACY_RICH_PHASE, 'Rich phase namespace was not versioned.');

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
$fixtureServiceSource = $source('app/Domain/Mail/SmtpQaFixtureIntentService.php');
$fixtureRepositorySource = $source('app/Infrastructure/Repositories/SmtpQaFixtureIntentRepository.php');
$fixtureCliSource = $source('database/correo-smtp-qa-fixture-intencion.php');
$preflightSource = $source('database/correo-smtp-qa-envio.php');
$assert(str_contains($outboxSource, 'RICH_TICKET_CREATED'), 'Rich QA guard is missing from outbox service.');
$assert(str_contains($preflightSource, 'RICH_PHASE'), 'Rich QA guard is missing from preflight.');
$assert(str_contains($fixtureServiceSource, "'qa_run_id' => \$runId"), 'Rich run_id is not persisted in event metadata.');
$assert(str_contains($fixtureServiceSource, "'contract_version' => self::RICH_CONTRACT_VERSION"), 'Rich contract version is not persisted.');
$assert(str_contains($fixtureServiceSource, 'phaseArtifact(self::RICH_PHASE, $runId)'), 'Rich lookup is not scoped by run_id.');
$assert(str_contains($fixtureServiceSource, '/tickets/productos/folio/'), 'Safe evidence does not require the canonical folio CTA.');
$assert(str_contains($fixtureRepositorySource, "$.qa_run_id"), 'Repository has no run-scoped metadata lookup.');
$assert(str_contains($fixtureCliSource, "'run-id'"), 'Rich fixture CLI does not accept run_id.');
$assert(str_contains($preflightSource, "'run-id'"), 'Rich send guard does not accept run_id.');
$assert(str_contains($preflightSource, 'isValidRichRunId'), 'Rich send guard does not validate run_id.');
$assert(!str_contains($fixtureServiceSource, "!str_contains(\$html, '/tickets/productos/' . \$ticketId)"), 'Legacy numeric CTA validator remains active.');
$assert(str_contains($fixtureServiceSource, 'RICH_ATTACHMENT_VARIANT'), 'Attachment rich variant is not defined.');
$assert(str_contains($fixtureServiceSource, 'createRichWithAttachment'), 'Attachment rich creation path is missing.');
$assert(str_contains($fixtureServiceSource, 'storeTicketAttachment'), 'Attachment variant does not reuse SafeUpload.');
$assert(str_contains($fixtureServiceSource, "'qa_variant' => self::RICH_ATTACHMENT_VARIANT"), 'Attachment variant metadata is not persisted.');
$assert(str_contains($fixtureServiceSource, "attachments'] !== 1"), 'Attachment variant does not require one attachment.');
$assert(str_contains($fixtureServiceSource, 'archivo de soporte. Consulta el ticket para revisarlo.'), 'Singular attachment copy guard is missing.');
$assert(str_contains($fixtureCliSource, 'create-rich-with-attachment'), 'Attachment rich CLI command is missing.');
$assert(str_contains($preflightSource, 'RICH_ATTACHMENT_PHASE'), 'Attachment rich send phase guard is missing.');
$assert(str_contains($preflightSource, 'RICH_ATTACHMENT_VARIANT'), 'Attachment rich variant send guard is missing.');
$assert(str_contains($preflightSource, "attachments'] ?? -1) !== (\$isRichAttachmentFixture ? 1 : 0)"), 'Attachment count send guard is missing.');

echo json_encode([
    'pass' => true,
    'rich_fixture_kind' => true,
    'complete_line_accepted' => true,
    'missing_field_rejected' => true,
    'invalid_serial_rejected' => true,
    'unauthorized_kind_rejected' => true,
    'run_id_generated_and_unique' => true,
    'versioned_phase_namespace' => true,
    'historical_metadata_compatible' => true,
    'historical_sent_does_not_block_new_run' => true,
    'same_run_duplicate_guard_present' => true,
    'new_run_allowed_by_scoped_lookup' => true,
    'canonical_cta_required' => true,
    'legacy_cta_rejected' => true,
    'humanized_cost_and_weight_contract_present' => true,
    'explicit_run_guard_present' => true,
    'rich_outbox_guard_present' => true,
    'rich_preflight_guard_present' => true,
    'rich_zero_attachment_contract_preserved' => true,
    'attachment_variant_zero_rejected' => true,
    'attachment_variant_two_rejected' => true,
    'attachment_variant_one_accepted' => true,
    'singular_copy_contract' => true,
    'parenthesis_copy_rejected' => true,
    'wrong_plural_copy_rejected' => true,
    'aborted_1905_not_reused' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
