<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$files = [
    'app/Http/Controllers/AdminUserController.php', 'app/Views/layouts/app.php',
    'app/Views/admin/users/index.php', 'app/Views/admin/users/form.php',
    'app/Views/admin/users/detail.php', 'app/Views/admin/users/permissions.php',
    'app/Views/admin/users/history.php', 'public/css/modules/users-ui.css',
    'public/js/modules/admin-users.js', 'public/js/modules/context-switcher.js',
];
$missing = array_values(array_filter($files, static fn (string $file): bool => !is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file))));
$read = static fn (string $file): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
$assertions = [
    'views_present' => $missing === [],
    'csrf_forms' => str_contains($read('app/Views/admin/users/form.php'), 'csrf_field') && str_contains($read('app/Views/admin/users/detail.php'), 'csrf_field'),
    'scope_contract' => str_contains($read('app/Views/admin/users/form.php'), 'scope_assignments['),
    'read_only_permissions' => str_contains($read('app/Views/admin/users/permissions.php'), 'granting_roles'),
    'history_filters' => str_contains($read('app/Views/admin/users/history.php'), 'date_from') && str_contains($read('app/Views/admin/users/history.php'), 'date_to'),
    'context_contract' => str_contains($read('app/Views/layouts/app.php'), '/app/contexto') && str_contains($read('app/Views/layouts/app.php'), 'csrf_field'),
    'external_dependencies_absent' => !preg_match('/tailwindcss\.com|fonts\.googleapis\.com|material-symbols/i', implode("\n", array_map($read, $files))),
    'no_inline_handlers' => !preg_match('/\bon(click|change|submit)\s*=/i', implode("\n", array_map($read, $files))),
];
$failed = array_keys(array_filter($assertions, static fn (bool $value): bool => !$value));
echo 'USERS_UI_2_IMPLEMENTATION_DB_FREE_PASS=' . ($failed === [] ? 'true' : 'false') . PHP_EOL;
echo 'MISSING=' . implode(',', $missing) . PHP_EOL;
echo 'FAILED=' . implode(',', $failed) . PHP_EOL;
exit($failed === [] ? 0 : 1);
