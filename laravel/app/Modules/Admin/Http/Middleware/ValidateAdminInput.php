<?php
namespace KarlixLaravel\Modules\Admin\Http\Middleware;
final class ValidateAdminInput
{
    public function handle(\Illuminate\Http\Request $request, \Closure $next)
    {
        app(\KarlixLaravel\Modules\Admin\Http\Requests\AdminRequest::class);
        return $next($request);
    }
}
