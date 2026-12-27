<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';
$auditRoutes=[];foreach(['api','workflows','meetings'] as $file)foreach(require BASE_PATH.'/laravel/routes/'.$file.'.php' as $route)if(str_starts_with($route['path'],'/api/v1'))$auditRoutes[]=['method'=>$route['method'],'path'=>$route['path']];
$spec=require BASE_PATH.'/config/api_spec.php';$pages=[];foreach($spec['groups'] as $g)foreach($g['endpoints'] as $ep)$pages[]=KarlixLaravel\Shared\Domain\DocsHelper::url($g['id'],$ep);echo json_encode(['routes'=>$auditRoutes,'spec'=>$spec,'pages'=>$pages]);
