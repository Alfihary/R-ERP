<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$view = file_get_contents($root . '/app/Views/admin/users/detail.php');

if ($view === false) {
    fwrite(STDERR, "USERS_DETAIL_SUMMARY_DB_FREE_PASS=FAIL file_unreadable\n");
    exit(1);
}

$failures = [];
$expect = static function (bool $condition, string $name) use (&$failures): void {
    if (!$condition) $failures[] = $name;
};

$summaryStart = strpos($view, 'id="detail-panel-summary"');
$rolesStart = strpos($view, 'id="detail-panel-roles"');
$summaryMarkup = ($summaryStart !== false && $rolesStart !== false) ? substr($view, $summaryStart, $rolesStart - $summaryStart) : '';

$expect(strpos($view, '$summaryFullName') !== false, 'summary_name_variable');
$expect(strpos($view, '$detail[\'full_name\']') !== false, 'full_name_payload_support');
$expect(strpos($view, "'No disponible'") !== false, 'summary_name_fallback');
$expect(strpos($summaryMarkup, '<?= e($summaryFullName) ?>') !== false, 'summary_uses_real_name_value');
$expect(strpos($summaryMarkup, '<?= e($profileName !== \'\' ? $profileName : $username) ?>') === false, 'summary_full_name_does_not_fallback_username');
$expect(strpos($summaryMarkup, 'Nombre completo') !== false && strpos($summaryMarkup, 'Username') !== false, 'username_remains_separate');
$expect(strpos($view, '$displayName = $fullName !== \'\' ? $fullName : ($username !== \'\' ? $username') !== false, 'header_fallback_unchanged');

if ($failures !== []) {
    fwrite(STDERR, "USERS_DETAIL_SUMMARY_DB_FREE_PASS=FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "USERS_DETAIL_SUMMARY_DB_FREE_PASS=PASS\n";
