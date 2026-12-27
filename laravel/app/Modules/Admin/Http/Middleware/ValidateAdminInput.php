<?php
namespace KarlixLaravel\Modules\Admin\Http\Middleware;
final class ValidateAdminInput
{
    public function handle(\Illuminate\Http\Request $request, \Closure $next)
    {
        // AdminRequest uses only optional (sometimes) input rules on GET/HEAD.
        // Leave authentication, authorization, route/PID resolution and session
        // middleware untouched; any supplied input (including query arrays)
        // and every mutation must still use the full native FormRequest.
        if (!in_array($request->method(), ['GET', 'HEAD'], true) || $request->all() !== []) {
            app(\KarlixLaravel\Modules\Admin\Http\Requests\AdminRequest::class);
        }
        return $next($request);
    }
}
