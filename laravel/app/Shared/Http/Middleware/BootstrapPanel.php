<?php
namespace KarlixLaravel\Shared\Http\Middleware;
final class BootstrapPanel {
    public function handle(\Illuminate\Http\Request $request, \Closure $next) {
        \KarlixLaravel\Runtime::prepare();
        return $next($request);
    }
}
