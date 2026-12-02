<?php

declare(strict_types=1);

use App\Support\SafeUpload;

define('BASE_PATH', dirname(__DIR__, 2));

require_once BASE_PATH . '/app/Domain/Tickets/ProductRequestTicketValidationException.php';
require_once BASE_PATH . '/app/Support/SafeUpload.php';

$upload = new SafeUpload();
$ticketId = 987654321;
$createdPath = null;
$temporaryPaths = [];

$makeUpload = static function (string $name, string $contents) use (&$temporaryPaths): array {
    $path = tempnam(sys_get_temp_dir(), 'tp_xml_');
    if ($path === false) {
        throw new RuntimeException('No se pudo crear el archivo temporal.');
    }

    $temporaryPaths[] = $path;
    file_put_contents($path, $contents);

    return [
        'name' => $name,
        'tmp_name' => $path,
        'size' => filesize($path),
        'error' => UPLOAD_ERR_OK,
    ];
};

$mustReject = static function (callable $callback): bool {
    try {
        $callback();
    } catch (Throwable) {
        return true;
    }

    return false;
};

try {
    $valid = $upload->storeTicketAttachment(
        $makeUpload('ficha.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<producto><id>QA</id></producto>"),
        $ticketId
    );
    $createdPath = BASE_PATH . '/storage/' . $valid['ruta_relativa'];

    $xmlAccepted = $valid['extension'] === 'xml'
        && in_array($valid['mime'], ['application/xml', 'text/xml'], true)
        && str_starts_with($valid['ruta_relativa'], 'private/tickets_productos/')
        && is_file($createdPath);

    $mimeMismatchRejected = $mustReject(
        fn () => $upload->storeTicketAttachment($makeUpload('texto.xml', 'plain text'), $ticketId)
    );
    $disguisedFileRejected = $mustReject(
        fn () => $upload->storeTicketAttachment($makeUpload('malware.exe.xml', "MZ\0\0not xml"), $ticketId)
    );
    $oversizeRejected = $mustReject(
        fn () => $upload->storeTicketAttachment($makeUpload('grande.xml', str_repeat('A', 5 * 1024 * 1024 + 1)), $ticketId)
    );

    $safeUploadSource = file_get_contents(BASE_PATH . '/app/Support/SafeUpload.php');
    $serviceSource = file_get_contents(BASE_PATH . '/app/Domain/Tickets/ProductRequestTicketService.php');
    $controllerSource = file_get_contents(BASE_PATH . '/app/Http/Controllers/ProductRequestTicketController.php');
    $createSource = file_get_contents(BASE_PATH . '/app/Views/tickets/productos/create.php');
    $showSource = file_get_contents(BASE_PATH . '/app/Views/tickets/productos/show.php');

    $staticContract = is_string($safeUploadSource)
        && is_string($serviceSource)
        && is_string($controllerSource)
        && is_string($createSource)
        && is_string($showSource)
        && str_contains($safeUploadSource, "'pdf' => ['application/pdf']")
        && str_contains($safeUploadSource, "'jpg' => ['image/jpeg']")
        && str_contains($safeUploadSource, "'jpeg' => ['image/jpeg']")
        && str_contains($safeUploadSource, "'png' => ['image/png']")
        && str_contains($safeUploadSource, "'webp' => ['image/webp']")
        && str_contains($safeUploadSource, "'xml' => ['application/xml', 'text/xml']")
        && str_contains($serviceSource, "'application/xml'")
        && str_contains($serviceSource, "'text/xml'")
        && str_contains($controllerSource, 'Content-Disposition')
        && substr_count($showSource, '.xml') >= 2
        && str_contains($createSource, '.xml')
        && !preg_match('/simplexml_load|DOMDocument|XSLT|DOCTYPE/i', $safeUploadSource);

    if (!$xmlAccepted || !$mimeMismatchRejected || !$disguisedFileRejected || !$oversizeRejected || !$staticContract) {
        throw new RuntimeException('El contrato XML no pasó las comprobaciones DB-free.');
    }

    echo "XML attachment DB-free test: PASS\n";
} finally {
    foreach ($temporaryPaths as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }

    if ($createdPath !== null && is_file($createdPath)) {
        unlink($createdPath);
    }

    $targetDirectory = BASE_PATH . '/storage/private/tickets_productos/' . $ticketId;
    if (is_dir($targetDirectory)) {
        rmdir($targetDirectory);
    }
}
