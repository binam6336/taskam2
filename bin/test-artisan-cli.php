<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/laravel/bootstrap/runtime.php';
if (!str_ends_with((string) env('DB_NAME'), '_test')) { exit(1); }

$php = escapeshellarg(getenv('PHP_BIN') ?: PHP_BINARY);
$ini = php_ini_loaded_file();
if ($ini !== false) { $php .= ' -c ' . escapeshellarg($ini); }
$artisan = escapeshellarg(BASE_PATH . '/laravel/artisan');
function artisanCheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException($label); }
    echo "PASS $label\n";
}
exec($php . ' ' . $artisan . ' route:list --json 2>&1', $lines, $code);
artisanCheck($code === 0, 'اجرای Artisan route:list مستقل موفق است: ' . implode("\n", $code === 0 ? [] : $lines));
$routes = json_decode(implode("\n", $lines), true, 512, JSON_THROW_ON_ERROR);
$uris = array_column($routes, 'uri');
foreach (['admin', 'dashboard', 'api/v1/tasks/list'] as $uri) {
    artisanCheck(in_array($uri, $uris, true), 'مسیر ثبت‌شده در Laravel: ' . $uri);
}
exec($php . ' ' . $artisan . ' schedule:list 2>&1', $schedule, $status);
artisanCheck($status === 0, 'فرمان‌های زمان‌بندی هم با ورودی مشترک Console اجرا می‌شوند');
