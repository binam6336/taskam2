<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
$routes = app('panel.routes');
$out = [];
foreach ($routes as $route) {
 if (str_starts_with($route['path'], '/admin')) { continue; }
 $out[] = ['method' => $route['method'], 'path' => $route['path'], 'middleware' => $route['mw'], 'handler' => implode('::', $route['handler'])];
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
