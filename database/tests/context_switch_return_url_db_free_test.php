<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$layout = $read('app/Views/layouts/app.php');
$routes = $read('routes/web.php');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($layout, 'name="return_to"'), 'Context form must submit an explicit return path.');
$assert(str_contains($layout, 'REQUEST_URI') && str_contains($layout, 'contextReturnTo'), 'Return path must derive from the current request URI.');
$assert(str_contains($layout, 'action="/app/contexto"') && str_contains($layout, 'method="post"'), 'Context switch must preserve POST PRG.');
$assert(str_contains($layout, 'csrf_field($csrf)'), 'Context switch must preserve CSRF.');
$assert(str_contains($routes, '$returnTo = $request->input(\'return_to\');'), 'Route must consume the submitted return path.');
$assert(str_contains($routes, 'parse_url($returnTo)'), 'Return path must be parsed before redirecting.');
$assert(str_contains($routes, '!str_starts_with($path, \'//\')'), 'Protocol-relative open redirects must be rejected.');
$assert(str_contains($routes, 'isset($parts[\'scheme\'])') && str_contains($routes, 'isset($parts[\'host\'])'), 'Absolute external URLs must be rejected.');
$assert(str_contains($routes, '!isset($parts[\'fragment\'])'), 'Fragments must not be accepted in return paths.');
$assert(str_contains($routes, '$redirectTarget = $fallback;'), 'Empty or invalid return paths must use the safe fallback.');
$assert(str_contains($routes, 'Response::redirect($redirectTarget)'), 'Valid internal return paths must use PRG.');
$assert(str_contains($routes, '$scopeContext->changeForUser('), 'Existing context authorization must remain unchanged.');
$assert(str_contains($routes, 'Response::redirect($fallback . \'?result=context_invalid\')'), 'Invalid context pairs must retain the existing safe fallback.');
$assert(!preg_match('/https?:\/\/|javascript:|data:/i', $layout . $routes), 'No external or script redirect target may be introduced.');

echo "CONTEXT_SWITCH_RETURN_URL_DB_FREE_PASS\n";
