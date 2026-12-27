<?php
// تنظیمات فرآیند برای وب و API؛ مجوز در هر درخواست از عضویت همان پروژه سنجیده می‌شود.
$routes = [];
foreach (['' => false, '/api/v1' => true] as $prefix => $api) {
    foreach (['GET' => 'show', 'POST' => 'save'] as $method => $action) {
        $path = $prefix . '/projects/{project}/workflow';
        $routes[] = ['method' => $method, 'path' => $path, 'regex' => '#^' . $prefix . '/projects/(?P<project>[^/]+)/workflow$#u',
            'handler' => [KarlixLaravel\Modules\Workflows\Http\Controllers\WorkflowController::class, $action], 'mw' => $api ? ['api'] : ($method === 'POST' ? ['panel','csrf'] : ['panel'])];
    }
    $routes[] = ['method' => 'POST', 'path' => $prefix . '/projects/{project}/workflow/preview',
        'regex' => '#^' . $prefix . '/projects/(?P<project>[^/]+)/workflow/preview$#u',
        'handler' => [KarlixLaravel\Modules\Workflows\Http\Controllers\WorkflowController::class, 'previewRoleWorkflow'],
        'mw' => $api ? ['api'] : ['panel','csrf']];
    $routes[] = ['method' => 'POST', 'path' => $prefix . '/projects/{project}/workflow/status-key',
        'regex' => '#^' . $prefix . '/projects/(?P<project>[^/]+)/workflow/status-key$#u',
        'handler' => [KarlixLaravel\Modules\Workflows\Http\Controllers\WorkflowController::class, 'allocateStatus'],
        'mw' => $api ? ['api'] : ['panel','csrf']];
    if (!$api) {
        $routes[] = ['method' => 'POST', 'path' => '/projects/{project}/workflow/validate',
            'regex' => '#^/projects/(?P<project>[^/]+)/workflow/validate$#u',
            'handler' => [KarlixLaravel\Modules\Workflows\Http\Controllers\WorkflowController::class, 'previewRoleWorkflow'],
            'mw' => ['panel','csrf']];
    }
    $routes[] = ['method' => 'POST', 'path' => $prefix . '/projects/{project}/workflow/publish',
        'regex' => '#^' . $prefix . '/projects/(?P<project>[^/]+)/workflow/publish$#u',
        'handler' => [KarlixLaravel\Modules\Workflows\Http\Controllers\WorkflowController::class, 'publishRoleWorkflow'],
        'mw' => $api ? ['api'] : ['panel','csrf']];
}
return $routes;
