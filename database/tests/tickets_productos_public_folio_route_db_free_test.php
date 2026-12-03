<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 2);

$read = static function (string $relativePath) use ($basePath): string {
    $path = $basePath . '/' . $relativePath;
    $source = file_get_contents($path);

    if ($source === false) {
        throw new RuntimeException('Unable to read ' . $relativePath . '.');
    }

    return $source;
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$routes = $read('routes/web.php');
$controller = $read('app/Http/Controllers/ProductRequestTicketController.php');
$service = $read('app/Domain/Tickets/ProductRequestTicketService.php');
$repository = $read('app/Infrastructure/Repositories/ProductRequestTicketRepository.php');
$payloadBuilder = $read('app/Domain/Mail/ProductTicketEmailTemplatePayloadBuilder.php');
$listing = $read('app/Views/tickets/productos/index.php');

$folioPattern = '/^[A-Z0-9]+-[0-9]{6}$/D';
$assert(preg_match($folioPattern, 'BO-000065') === 1, 'BO folio contract failed.');
$assert(preg_match($folioPattern, 'QASMTP-000005') === 1, 'QA folio contract failed.');
$assert(preg_match($folioPattern, '360') !== 1, 'Numeric folio must be rejected.');
$assert(strlen('BO-000065') >= 9 && strlen('BO-000065') <= 30, 'Folio length contract failed.');

$canonicalRoute = "'/tickets/productos/folio/{folio}'";
$legacyRoute = "'/tickets/productos/{id}'";
$canonicalPosition = strpos($routes, $canonicalRoute);
$legacyPosition = strpos($routes, $legacyRoute);
$assert($canonicalPosition !== false, 'Canonical folio route is missing.');
$assert($legacyPosition !== false, 'Legacy ID route is missing.');
$assert($canonicalPosition < $legacyPosition, 'Canonical route must precede the ID wildcard.');
$assert(str_contains($routes, 'showByFolio($request, $params)'), 'Canonical route handler is missing.');
$assert(str_contains($routes, "'tickets_productos.ver'"), 'Canonical route permission is missing.');

$assert(str_contains($repository, 'public function findTicketByFolio('), 'Repository folio lookup is missing.');
$assert(str_contains($repository, 'WHERE tp.folio = :folio'), 'Repository lookup is not exact by folio.');
$assert(str_contains($repository, 'AND tp.deleted_at IS NULL'), 'Repository lookup misses deleted-ticket guard.');
$assert(str_contains($repository, 'buildScopePredicate($scope, \'tp\', $params)'), 'Repository lookup misses scope predicate.');

$assert(str_contains($service, 'public function obtenerTicketPorFolio('), 'Service folio lookup is missing.');
$assert(str_contains($service, "preg_match('/^[A-Z0-9]+-[0-9]{6}$/D', \$folio)"), 'Service folio validation is missing.');
$assert(str_contains($service, '$this->tickets->findTicketByFolio($folio, $scope)'), 'Service does not delegate the scoped folio lookup.');

$assert(str_contains($controller, 'public function showByFolio('), 'Controller folio action is missing.');
$assert(str_contains($controller, '$this->tickets->obtenerTicketPorFolio('), 'Controller does not use service folio lookup.');
$assert(str_contains($controller, "'/tickets/productos/folio/' . rawurlencode(\$folio)"), 'Canonical redirect helper is missing.');
$assert(substr_count($controller, '$this->ticketRedirect($ticket)') >= 6, 'Create and post-action redirects are not canonical.');
$assert(str_contains($controller, "'/tickets/productos/' . \$this->id(\$params['id'] ?? null)" ) === false, 'A post-action still redirects to numeric ID.');

$assert(str_contains($payloadBuilder, "'/tickets/productos/folio/'"), 'Mail CTA does not use folio path.');
$assert(str_contains($payloadBuilder, "rawurlencode((string) \$ticket['folio'])"), 'Mail CTA does not encode the folio.');
$assert(!str_contains($payloadBuilder, "'/tickets/productos/' . \$ticketId"), 'Numeric ID mail CTA remains.');

$assert(substr_count($listing, '/tickets/productos/folio/') >= 3, 'Listing links do not consistently use folio.');
$assert(!str_contains($listing, '/tickets/productos/<?= e((string) ($ticket[\'id\'] ?? \'\')) ?>'), 'Listing exposes numeric ID in detail links.');

echo "PASS tickets_productos_public_folio_route_db_free_test\n";
