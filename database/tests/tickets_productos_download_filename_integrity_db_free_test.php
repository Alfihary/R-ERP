<?php

declare(strict_types=1);

use App\Core\Response;

define('BASE_PATH', dirname(__DIR__, 2));

require_once BASE_PATH . '/bootstrap/autoload.php';
require_once BASE_PATH . '/app/Http/Controllers/ProductRequestTicketController.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$filenameMethod = new ReflectionMethod(
    App\Domain\Tickets\ProductRequestTicketService::class,
    'safeDownloadFilename'
);
$filenameMethod->setAccessible(true);
$dispositionMethod = new ReflectionMethod(
    App\Http\Controllers\ProductRequestTicketController::class,
    'contentDisposition'
);
$dispositionMethod->setAccessible(true);

$xmlBody = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<producto><id>QA-DOWNLOAD</id></producto>\n";
$pdfBody = "%PDF-1.4\nfixture\n%%EOF\n";

$xmlFilename = $filenameMethod->invoke(null, 'INV_2026_00093.xml');
$pdfFilename = $filenameMethod->invoke(null, 'reporte mensual.pdf');
$accentFilename = $filenameMethod->invoke(null, 'cotización área.xml');
$dangerousFilename = $filenameMethod->invoke(null, "..\\evil\r\nContent-Disposition: inline; filename=evil.xml");

$xmlDisposition = $dispositionMethod->invoke(null, $xmlFilename);
$pdfDisposition = $dispositionMethod->invoke(null, $pdfFilename);
$accentDisposition = $dispositionMethod->invoke(null, $accentFilename);
$dangerousDisposition = $dispositionMethod->invoke(null, $dangerousFilename);

$xmlResponse = Response::binary($xmlBody, 'text/xml', [
    'Content-Disposition' => $xmlDisposition,
]);
$pdfResponse = Response::binary($pdfBody, 'application/pdf', [
    'Content-Disposition' => $pdfDisposition,
]);
$headers = new ReflectionProperty($xmlResponse, 'headers');
$headers->setAccessible(true);
$xmlHeaders = $headers->getValue($xmlResponse);
$pdfHeaders = $headers->getValue($pdfResponse);

$assert($xmlFilename === 'INV_2026_00093.xml', 'XML filename lost its extension.');
$assert($pdfFilename === 'reporte mensual.pdf', 'PDF filename was not preserved.');
$assert($accentFilename === 'cotización área.xml', 'Accented filename was not preserved.');
$assert(!str_contains($dangerousDisposition, "\r") && !str_contains($dangerousDisposition, "\n"), 'Dangerous filename injected a header.');
$assert(preg_match('/^attachment; filename="[^"]*"; filename\*=UTF-8\'\'[A-Za-z0-9%._~\-]+$/', $dangerousDisposition) === 1, 'Dangerous filename escaped the header structure.');

$assert($xmlResponse->body() === $xmlBody, 'XML response body changed.');
$assert(hash('sha256', $xmlResponse->body()) === hash('sha256', $xmlBody), 'XML response SHA-256 mismatch.');
$assert(($xmlHeaders['Content-Length'] ?? '') === (string) strlen($xmlBody), 'XML Content-Length mismatch.');
$assert(($xmlHeaders['Content-Type'] ?? '') === 'text/xml', 'XML Content-Type changed.');
$assert(($xmlHeaders['X-Content-Type-Options'] ?? '') === 'nosniff', 'Download is missing nosniff.');
$assert(str_contains($xmlHeaders['Content-Disposition'] ?? '', 'filename="INV_2026_00093.xml"'), 'XML disposition filename missing.');
$assert(!str_contains($xmlHeaders['Content-Disposition'] ?? '', 'adjunto'), 'XML still uses generic filename.');

$assert($pdfResponse->body() === $pdfBody, 'PDF response body changed.');
$assert(str_contains($pdfHeaders['Content-Disposition'] ?? '', 'filename="reporte mensual.pdf"'), 'PDF disposition filename missing.');

echo "PASS tickets_productos_download_filename_integrity_db_free\n";
