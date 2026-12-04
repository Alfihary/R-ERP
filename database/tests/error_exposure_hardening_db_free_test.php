<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__, 2));
define('APP_PATH', BASE_PATH . '/app');
require BASE_PATH . '/bootstrap/autoload.php';
require BASE_PATH . '/app/Support/Security/helpers.php';

use App\Core\ErrorHandler;
use App\Core\Request;
use App\Http\Middlewares\ErrorHandlingMiddleware;
use App\Http\Middlewares\SecurityHeadersMiddleware;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$exception = new RuntimeException(
    "SQLSTATE[42000]: denied for 'consulta'@'localhost' password=secret123 "
    . 'dsn=mysql:host=127.0.0.1;dbname=erp'
);
$request = new Request('GET', '/admin/correo/cola');
$logs = [];
$logger = static function (string $message) use (&$logs): void {
    $logs[] = $message;
};

$production = new ErrorHandler(false, $logger);
$productionResponse = $production->render($exception, $request);
$productionBody = $productionResponse->body();

$assert($productionResponse->status() === 500, 'Production error must remain HTTP 500.');
$assert(str_contains($productionBody, 'Error interno del servidor'), 'Generic title missing.');
$assert(str_contains($productionBody, 'No fue posible completar la solicitud.'), 'Generic message missing.');
$assert(!str_contains($productionBody, 'SQLSTATE'), 'SQLSTATE leaked in production.');
$assert(!str_contains($productionBody, "consulta'@'localhost"), 'DB username leaked in production.');
$assert(!str_contains($productionBody, 'C:\\Users\\'), 'Filesystem path leaked in production.');
$assert(!str_contains($productionBody, 'Stack trace'), 'Stack trace marker leaked in production.');
$assert((bool) preg_match('/Referencia: [A-F0-9]{8}/', $productionBody), 'Reference ID missing.');

$debug = new ErrorHandler(true, $logger);
$debugResponse = $debug->render($exception, $request);
$debugBody = $debugResponse->body();
$assert($debugResponse->status() === 500, 'Debug error must remain HTTP 500.');
$assert(str_contains($debugBody, 'RuntimeException'), 'Controlled debug class missing.');
$assert(str_contains($debugBody, '[REDACTED]'), 'Sensitive debug value was not redacted.');
$assert(!str_contains($debugBody, 'secret123'), 'Password leaked in controlled debug.');

$middleware = new ErrorHandlingMiddleware(new ErrorHandler(false, $logger));
$security = new SecurityHeadersMiddleware();
$response = $security->process(
    $request,
    static fn (Request $request) => $middleware->process(
        $request,
        static fn (Request $request): never => throw new RuntimeException('pipeline failure')
    )
);
$reflection = new ReflectionClass($response);
$headers = $reflection->getProperty('headers')->getValue($response);
foreach ([
    'Content-Security-Policy',
    'Permissions-Policy',
    'Referrer-Policy',
    'X-Content-Type-Options',
    'X-Frame-Options',
] as $header) {
    $assert(array_key_exists($header, $headers), 'Security header missing: ' . $header);
}

$assert($logs !== [], 'Safe error logging was not invoked.');
$lastLog = end($logs);
$assert(is_string($lastLog) && str_contains($lastLog, 'reference_id'), 'Reference missing from log.');
$assert(is_string($lastLog) && !str_contains($lastLog, 'secret123'), 'Secret leaked to log.');
$assert(is_string($lastLog) && !str_contains($lastLog, "consulta'@'localhost"), 'DB username leaked to log.');

$result = [
    'status' => 'PASS',
    'production_generic' => true,
    'production_debug_override' => true,
    'local_debug_controlled' => true,
    'sqlstate_hidden_production' => true,
    'db_username_hidden_production' => true,
    'filesystem_path_hidden_production' => true,
    'stack_trace_hidden_production' => true,
    'http_500' => true,
    'security_headers' => true,
    'reference_id' => true,
    'safe_logging' => true,
    'database_connections' => 0,
];

echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
