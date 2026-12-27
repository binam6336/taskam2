<?php
namespace KarlixLaravel\Shared\Http\Middleware;
final class ResolvePanelRoute
{
    public function handle(\Illuminate\Http\Request $request, \Closure $next)
    {
        $request->setLaravelSession(app('session.store'));
        $route=$request->route();$params=[];
        if ((\KarlixLaravel\Shared\Core\Request::capture()->method() === 'HEAD' ? 'GET' : \KarlixLaravel\Shared\Core\Request::capture()->method()) !== $route->defaults['_panel_method']) { throw new \KarlixLaravel\Shared\Core\HttpException(405,'متد درخواست مجاز نیست.','METHOD_NOT_ALLOWED'); }
        preg_match_all('/\{(\w+)\}/',$route->defaults['_panel_path'],$names);
        foreach($names[1] as $name){
            $value=(string)$route->parameter($name);
            if(isset(\KarlixLaravel\Shared\Core\Pid::ROUTE[$name])){
                $id=\KarlixLaravel\Shared\Core\Pid::id(\KarlixLaravel\Shared\Core\Pid::ROUTE[$name],$value);
                if($id===null)throw new \KarlixLaravel\Shared\Core\HttpException(404,'صفحه‌ی مورد نظر یافت نشد.','NOT_FOUND');
                $value=(string)$id;
            }
            $params[$name]=$value;
            $route->setParameter($name, $value);
        }
        foreach(array_keys($route->parameters()) as $key) if(str_starts_with($key,'_panel_')) $route->forgetParameter($key);
        \KarlixLaravel\Shared\Core\Request::capture()->params=$params;
        return $next($request);
    }
}
