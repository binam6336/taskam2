<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
function architectureCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); echo "PASS $message\n"; }
$before=json_decode(file_get_contents(BASE_PATH.'/docs/migration/modular/baseline.json'),true);
architectureCheck(hash_file('sha256',BASE_PATH.'/database/schema.sql')===$before['schema_sha256'],'database schema unchanged');
foreach(['Core','Controllers','Models','Services','Middleware','Views'] as $directory) architectureCheck(!is_dir(BASE_PATH.'/app/'.$directory),'no old MVC '.$directory);
architectureCheck(!is_file(BASE_PATH.'/config/routes.php'),'no old route catalog');
$routes=app('panel.routes');$index=[];$modules=[];
foreach($routes as $route){
 $key=$route['method'].' '.$route['path'];$index[$key]=$route;
 [$class,$method]=$route['handler'];$reflection=new ReflectionClass($class);
 if(!is_subclass_of($class,Illuminate\Routing\Controller::class)||!str_starts_with($reflection->getFileName(),BASE_PATH.'/laravel/app/')||!$reflection->getMethod($method)->isPublic())throw new RuntimeException('Non-native endpoint '.$key);
 if(preg_match('/\\\\Modules\\\\(\w+)/',$class,$m))$modules[$m[1]]=($modules[$m[1]]??0)+1;
}
foreach(json_decode(file_get_contents(BASE_PATH.'/docs/migration/modular/routes-before.json'),true) as $old){
 // v10: دو عملیات خواندنی با JSON عمداً از GET به POST تغییر کرده‌اند.
 $method=in_array($old['path'],['/api/v1/tasks/list','/api/v1/tasks/show'],true)?'POST':$old['method'];
 $key=$method.' '.$old['path'];
 if(!isset($index[$key])||$index[$key]['mw']!==$old['mw'])throw new RuntimeException('Contract changed '.$key);
}
architectureCheck(true,count($routes).' native endpoint handlers; original paths/middleware retained; two documented task POST methods');
foreach(get_included_files() as $file)if(str_starts_with($file,BASE_PATH.'/app/'))throw new RuntimeException('Old runtime file loaded: '.$file);
architectureCheck(true,'no old MVC file loaded by Laravel');
$edges=[];
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH.'/laravel/app/Modules',FilesystemIterator::SKIP_DOTS)) as $file){
 if($file->getExtension()!=='php')continue;
 $owner=explode('/',substr($file->getPathname(),strlen(BASE_PATH.'/laravel/app/Modules/')))[0];$edges[$owner]??=[];
 preg_match_all('/KarlixLaravel\\\\Modules\\\\(\w+)/',str_replace('\\\\','\\',file_get_contents($file->getPathname())),$matches);
 foreach($matches[1] as $target)if($target!==$owner)$edges[$owner][$target]=true;
}
$visit=function($node,$chain=[])use(&$visit,$edges){if(isset($chain[$node]))throw new RuntimeException('Module cycle: '.implode(' -> ',array_keys($chain)).' -> '.$node);$chain[$node]=true;foreach(array_keys($edges[$node]??[]) as $next)$visit($next,$chain);};
foreach(array_keys($edges) as $node)$visit($node);
architectureCheck(true,'module dependency graph is acyclic');
$aliases=require BASE_PATH.'/laravel/bootstrap/class-map.php';
foreach($aliases as $old=>$canonical){if(!class_exists($canonical)&&!interface_exists($canonical))throw new RuntimeException('Missing canonical class '.$old.' -> '.$canonical);(new ReflectionClass($canonical))->getConstants();}
architectureCheck(true,count($aliases).' compatibility names resolve to canonical Laravel classes');
echo json_encode(['modules'=>$modules,'dependencies'=>array_map('array_keys',$edges)],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),"\n";
