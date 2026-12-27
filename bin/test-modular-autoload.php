<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/laravel/bootstrap/runtime.php';
function autoloadCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
$loader = require BASE_PATH . '/laravel/vendor/autoload.php';
$generated = require BASE_PATH . '/laravel/vendor/composer/autoload_classmap.php';
$actual = $loader->getClassMap();
autoloadCheck(array_map('realpath', $actual) === array_map('realpath', $generated), 'runtime static class map matches generated class map');
$missing = array_filter($generated, static fn(string $path): bool => !is_file($path));
autoloadCheck($missing === [], 'all Composer class map paths exist: ' . implode(', ', array_keys($missing)));
$expected = 0;
foreach ($generated as $class => $path) if (str_starts_with($class, 'KarlixLaravel\\')) $expected++;
autoloadCheck($expected > 0, "optimized map includes $expected application classes");
$aliases = require BASE_PATH . '/laravel/bootstrap/class-map.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
}, E_WARNING | E_USER_WARNING);
try {
    foreach ($aliases as $old => $canonical) {
        if ($old === $canonical) continue;
        if (isset($generated[$old])) throw new RuntimeException('Compatibility alias shadows Composer class: ' . $old);
        if (!isset($generated[$canonical])) throw new RuntimeException('Missing optimized canonical class: ' . $canonical);
        // Request the old name before explicitly resolving its target to detect precedence errors.
        if (!class_exists($old) && !interface_exists($old)) throw new RuntimeException('Missing compatibility alias: ' . $old);
        if ((new ReflectionClass($old))->getName() !== $canonical) throw new RuntimeException('Alias target mismatch: ' . $old);
    }
} finally { restore_error_handler(); }
autoloadCheck(true, count($aliases) . ' compatibility aliases resolve to canonical Laravel classes without warnings');
