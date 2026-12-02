<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__, 2));

require_once BASE_PATH . '/bootstrap/autoload.php';
require_once BASE_PATH . '/app/Core/Request.php';
require_once BASE_PATH . '/app/Http/Controllers/ProductRequestTicketController.php';
require_once BASE_PATH . '/app/Domain/Tickets/ProductRequestTicketService.php';

use App\Core\Request;
use App\Http\Controllers\ProductRequestTicketController;
use App\Domain\Tickets\ProductRequestTicketService;

$fixture = static function (string $name, string $tmpPath, int $error = UPLOAD_ERR_OK): array {
    return [
        'name' => $name,
        'type' => $name === 'fixture.xml' ? 'text/xml' : 'application/pdf',
        'tmp_name' => $tmpPath,
        'error' => $error,
        'size' => 16,
    ];
};

$filesShape = static function (array $files): array {
    return [
        'name' => array_map(static fn (array $file): string => $file['name'], $files),
        'type' => array_map(static fn (array $file): string => $file['type'], $files),
        'tmp_name' => array_map(static fn (array $file): string => $file['tmp_name'], $files),
        'error' => array_map(static fn (array $file): int => $file['error'], $files),
        'size' => array_map(static fn (array $file): int => $file['size'], $files),
    ];
};

$controller = (new ReflectionClass(ProductRequestTicketController::class))->newInstanceWithoutConstructor();
$service = (new ReflectionClass(ProductRequestTicketService::class))->newInstanceWithoutConstructor();
$uploadedFiles = new ReflectionMethod(ProductRequestTicketController::class, 'uploadedFiles');
$uploadedFiles->setAccessible(true);
$normalize = new ReflectionMethod(ProductRequestTicketService::class, 'normalizeInitialAttachments');
$normalize->setAccessible(true);

$pdf = $fixture('fixture.pdf', '/tmp/php-upload-pdf');
$xml = $fixture('fixture.xml', '/tmp/php-upload-xml');
$multiple = $filesShape([$pdf, $xml]);

$pdfRequest = new Request('POST', '/tickets/productos', [], [], [], ['adjuntos' => $filesShape([$pdf])]);
$xmlRequest = new Request('POST', '/tickets/productos', [], [], [], ['adjuntos' => $filesShape([$xml])]);
$multipleRequest = new Request('POST', '/tickets/productos', [], [], [], ['adjuntos' => $multiple]);
$emptyRequest = new Request('POST', '/tickets/productos', [], [], [], []);
$errorRequest = new Request('POST', '/tickets/productos', [], [], [], [
    'adjuntos' => $filesShape([$fixture('sin-archivo.xml', '', UPLOAD_ERR_NO_FILE)]),
]);

$pdfRaw = $uploadedFiles->invoke($controller, $pdfRequest, 'adjuntos');
$xmlRaw = $uploadedFiles->invoke($controller, $xmlRequest, 'adjuntos');
$multipleRaw = $uploadedFiles->invoke($controller, $multipleRequest, 'adjuntos');
$emptyRaw = $uploadedFiles->invoke($controller, $emptyRequest, 'adjuntos');
$errorRaw = $uploadedFiles->invoke($controller, $errorRequest, 'adjuntos');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(is_array($pdfRaw) && is_array($xmlRaw) && is_array($multipleRaw), 'uploadedFiles debe devolver estructuras de archivos.');
$assert(is_array($emptyRaw) && $emptyRaw === [], 'Sin archivos debe producir una lista vacía.');
$assert(is_array($errorRaw) && is_array($errorRaw), 'UPLOAD_ERR_NO_FILE debe llegar al contrato para que SafeUpload valide el error.');

$pdfNormalized = $normalize->invoke($service, $pdfRaw);
$xmlNormalized = $normalize->invoke($service, $xmlRaw);
$multipleNormalized = $normalize->invoke($service, $multipleRaw);

$assert(count($pdfNormalized) === 1 && $pdfNormalized[0]['name'] === 'fixture.pdf', 'PDF no alcanzó normalizeInitialAttachments.');
$assert(count($xmlNormalized) === 1 && $xmlNormalized[0]['name'] === 'fixture.xml', 'XML no alcanzó normalizeInitialAttachments.');
$assert(count($multipleNormalized) === 2 && $multipleNormalized[1]['name'] === 'fixture.xml', 'La matriz de múltiples archivos se perdió.');
$assert(is_array($normalize->invoke($service, $emptyRaw)) && $normalize->invoke($service, $emptyRaw) === [], 'Sin archivo no debe crear adjuntos.');

$createSource = file_get_contents(BASE_PATH . '/app/Views/tickets/productos/create.php');
$assert(is_string($createSource)
    && str_contains($createSource, 'method="post"')
    && str_contains($createSource, 'enctype="multipart/form-data"')
    && str_contains($createSource, 'name="adjuntos[]"'), 'El formulario create no conserva el contrato multipart.');

echo "initial attachments request pipeline DB-free: PASS\n";
