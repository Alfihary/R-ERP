<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static function (string $path) use ($root): string {
    $source = file_get_contents($root . '/' . $path);
    if (!is_string($source)) {
        throw new RuntimeException('Could not read ' . $path . '.');
    }
    return $source;
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$routes = $read('routes/web.php');
$controller = $read('app/Http/Controllers/AdminUserController.php');
$service = $read('app/Domain/Users/UserAdminService.php');
$bootstrap = $read('bootstrap/app.php');
$csrf = $read('app/Http/Middlewares/CsrfMiddleware.php');
$router = $read('app/Core/Router.php');

foreach ([
    "'/admin/usuarios'",
    "'/admin/usuarios/crear'",
    "'/admin/usuarios/{id}'",
    "'/admin/usuarios/{id}/editar'",
    "'/admin/usuarios/{id}/estado'",
    "'/admin/usuarios/{id}/eliminar'",
    "'/admin/usuarios/{id}/roles'",
    "'/admin/usuarios/{id}/scope'",
    "'/admin/usuarios/{id}/password'",
    "'/admin/usuarios/{id}/permisos'",
    "'/admin/usuarios/{id}/historial'",
    "'/app/contexto'",
] as $route) {
    $assert(str_contains($routes, $route), 'Missing user HTTP route: ' . $route);
}

foreach (['detail', 'permissions', 'history', 'scope', 'listFilters', 'historyFilters'] as $method) {
    $assert(str_contains($controller, 'function ' . $method), 'Missing controller contract: ' . $method);
}
$assert(str_contains($controller, 'scope_assignments'), 'Scope request contract missing.');
$assert(str_contains($controller, 'page_size'), 'HTTP page_size normalization missing.');
$assert(str_contains($controller, 'Response::json'), 'Read endpoints must expose a stable read contract.');
$assert(str_contains($service, 'public function updateScope'), 'Scope endpoint must delegate to service logic.');
$assert(str_contains($service, 'replaceUserScopeAssignments'), 'Scope mutation must use the transactional scope operation.');
$assert(str_contains($routes, "'seguridad.rbac.ver'"), 'Effective permission authorization missing.');
$assert(str_contains($routes, "'auditoria.ver'"), 'History authorization missing.');
$assert(str_contains($csrf, 'CsrfTokenService'), 'CSRF middleware contract missing.');
$assert(str_contains($bootstrap, 'router->middleware(new CsrfMiddleware'), 'Global CSRF middleware wiring missing.');
$assert(str_contains($bootstrap, 'new UserReadService'), 'User read service wiring missing.');
$assert(str_contains($router, 'dynamicRoutes'), 'Router contract could not be verified.');
$assert(str_contains($controller, 'unset($body[\'password\']'), 'Password old-input guard missing.');
$assert(str_contains($controller, "FILTER_VALIDATE_INT"), 'Positive ID normalization missing.');
$assert(str_contains($controller, 'scopeRequestWithinLimits'), 'Request collection limits missing.');

echo "USERS_1G_HTTP_CONTROLLERS_DB_FREE_PASS\n";
