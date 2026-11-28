<?php
// تنظیمات فرآیند برای وب و API؛ مجوز در هر درخواست از عضویت همان پروژه سنجیده می‌شود.
$routes = [];
foreach (['' => false, '/api/v1' => true] as $prefix => $api) {
    foreach (['GET' => 'show', 'POST' => 'save'] as $method => $action) {
        $path = $prefix . '/projects/{project}/workflow';
        $routes[] = ['method' => $method, 'path' => $path, 'regex' => '#^' . $prefix . '/projects/(?P<project>[^/]+)/workflow$#u',
            'handler' => [KarlixLaravel\Http\Controllers\WorkflowController::class, $action], 'mw' => $api ? ['api'] : ($method === 'POST' ? ['panel','csrf'] : ['panel'])];
    }
}
return $routes;
