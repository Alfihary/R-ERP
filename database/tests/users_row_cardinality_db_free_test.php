<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . DIRECTORY_SEPARATOR . $path);
$repository = $read('app/Infrastructure/Repositories/UserRepository.php');
$view = $read('app/Views/admin/users/index.php');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($repository, 'INNER JOIN (') && str_contains($repository, 'page_users'), 'Unique user page subquery is missing.');
$assert(
    str_contains($repository, 'SELECT DISTINCT u_page.id, u_page.username'),
    'Pagination must select unique user IDs and the deterministic order column.'
);
$assert(
    str_contains($repository, 'SELECT DISTINCT u_page.id, u_page.username')
    && str_contains($repository, 'ORDER BY u_page.username, u_page.id'),
    'DISTINCT pagination ordering must be compatible with MySQL 8 and deterministic.'
);
$assert(str_contains($repository, 'GROUP_CONCAT(DISTINCT e.nombre'), 'Company assignments must remain in one row.');
$assert(str_contains($repository, 'GROUP_CONCAT(DISTINCT a.nombre'), 'Warehouse assignments must remain in one row.');
$assert(str_contains($repository, 'GROUP_CONCAT(DISTINCT r.nombre'), 'Roles must remain in one row.');
$assert(str_contains($repository, 'COUNT(DISTINCT u.id)'), 'Total count must remain user-distinct.');
$assert(str_contains($repository, "LIMIT ' . \$perPage . ' OFFSET ' . \$offset . '"), 'Page size must apply to unique users.');
$assert(substr_count($view, 'foreach ($rows as $row)') === 1, 'View must have one row loop and no assignment row loop.');
$assert(substr_count($view, '<tr>') === 3, 'View must contain only the header row, empty state row and user row template.');
$assert(str_contains($view, 'admin-users-company-summary') && str_contains($view, 'admin-users-role-list'), 'Assignments must remain summarized in their cells.');
$assert(!preg_match('/foreach\s*\([^)]*(?:companies|warehouses|roles|assignments)[^)]*\).*?<tr/s', $view), 'View must not expand assignments into table rows.');

echo "USERS_ROW_CARDINALITY_DB_FREE_PASS\n";
