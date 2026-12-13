<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/admin/reports/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../admin/reports/reports_data.php';

$cases = [
    'today' => ['today', '2026-12-13', ['2026-12-13', '2026-12-13']],
    'week starts Monday' => ['week', '2026-12-13', ['2026-12-07', '2026-12-13']],
    'month to date' => ['month', '2026-12-13', ['2026-12-01', '2026-12-13']],
    'year to date' => ['year', '2026-12-13', ['2026-01-01', '2026-12-13']],
];

$failed = 0;
foreach ($cases as $label => [$period, $today, $expected]) {
    $actual = report_period_range($period, $today);
    if ($actual !== $expected) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}; expected " . implode(' to ', $expected)
            . ', got ' . implode(' to ', $actual) . PHP_EOL);
        continue;
    }
    echo "PASS: {$label}\n";
}

try {
    report_period_range('invalid', '2026-12-13');
    $failed++;
    fwrite(STDERR, "FAIL: invalid period was accepted\n");
} catch (InvalidArgumentException $e) {
    echo "PASS: invalid period rejected\n";
}

exit($failed === 0 ? 0 : 1);
