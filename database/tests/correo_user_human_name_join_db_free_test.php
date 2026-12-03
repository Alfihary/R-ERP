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

$builder = new ProductTicketEmailTemplatePayloadBuilder('http://localhost:8000', 'America/Mexico_City', true);
$renderer = new ProductTicketEmailTemplateRenderer();
$ticket = [
    'id' => 360,
    'folio' => 'QASMTP-000005',
    'estado' => 'EN_REVISION',
    'created_at' => '2026-01-01 10:00:00',
    'empresa_nombre' => 'Empresa QA',
    'almacen_codigo' => 'BO',
    'almacen_nombre' => 'Otumba',
    'total_partidas' => 0,
    'partidas_aprobadas' => 0,
    'partidas_rechazadas' => 0,
    'solicitante_username' => 'jesus.g',
];

$renderGreeting = static function (array $fields) use ($builder, $renderer, $ticket): string {
    $payload = $builder->build('TICKET_CREADO', array_merge($ticket, $fields), [], 0);
    return $renderer->render('TICKET_CREADO', $payload)->textBody;
};

$full = $renderGreeting([
    'solicitante_nombre' => 'Jesus',
    'solicitante_apellido_paterno' => 'Guevara',
]);
$firstOnly = $renderGreeting(['solicitante_nombre' => 'Ana', 'solicitante_apellido_paterno' => null]);
$displayFallback = $renderGreeting([
    'display_name' => 'Nombre Visible',
    'solicitante_nombre' => null,
    'solicitante_apellido_paterno' => null,
]);
$usernameFallback = $renderGreeting([
    'display_name' => null,
    'solicitante_nombre' => null,
    'solicitante_apellido_paterno' => null,
]);

$assert(str_contains($full, 'Hola Jesus Guevara,'), 'Full human greeting failed.');
$assert(str_contains($firstOnly, 'Hola Ana,'), 'First-name-only greeting failed.');
$assert(str_contains($displayFallback, 'Hola Nombre Visible,'), 'Display-name fallback failed.');
$assert(str_contains($usernameFallback, 'Hola jesus.g,'), 'Username fallback failed.');

$repositorySource = (string) file_get_contents(BASE_PATH . '/app/Infrastructure/Repositories/ProductTicketEmailOutboxRepository.php');
$serviceSource = (string) file_get_contents(BASE_PATH . '/app/Domain/Tickets/ProductTicketEmailOutboxService.php');
$bootstrapSource = (string) file_get_contents(BASE_PATH . '/bootstrap/app.php');
$assert(str_contains($repositorySource, 'findTicketContextWithRequesterProfile'), 'Extended lookup is missing.');
$assert(str_contains($repositorySource, 'LEFT JOIN perfiles_usuario p'), 'Extended profile join is missing.');
$assert(str_contains($serviceSource, 'requesterProfileContext'), 'Explicit lookup selection is missing.');
$assert(substr_count($repositorySource, 'LEFT JOIN perfiles_usuario p') === 1, 'Profile join was duplicated.');
$assert(str_contains($bootstrapSource, 'new ProductTicketEmailOutboxRepository($writeConnectionProvider)'), 'Write provider wiring is missing.');

echo json_encode([
    'pass' => true,
    'full_greeting' => true,
    'first_name_only_fallback' => true,
    'display_name_fallback' => true,
    'username_fallback' => true,
    'explicit_extended_lookup' => true,
    'single_profile_join' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
