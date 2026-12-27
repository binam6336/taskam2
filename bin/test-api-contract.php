<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/laravel/bootstrap/app.php';
require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Domain\DocsHelper;
$contractRoutes=[];
foreach(['api','workflows','meetings'] as $file)foreach(require BASE_PATH.'/laravel/routes/'.$file.'.php' as $route){
 if(!str_starts_with($route['path'],'/api/v1'))continue;
 $key=$route['method'].' '.(rtrim(substr($route['path'],7),'/')?:'/');
 if(isset($contractRoutes[$key]))throw new RuntimeException('Duplicate route: '.$key);
 if(!in_array('api',$route['mw'],true)||!method_exists(...$route['handler']))throw new RuntimeException('Invalid handler/auth boundary: '.$key);
 $contractRoutes[$key]=$route;
}
$spec=require BASE_PATH.'/config/api_spec.php';$visibility=require BASE_PATH.'/config/api_visibility.php';$hidden=array_merge(...array_values($visibility));$documented=[];$docUrls=[];$oa=DocsHelper::openapi($spec,require BASE_PATH.'/config/api_fields.php','https://example.invalid/api/v1');
foreach($spec['groups'] as $g)foreach($g['endpoints'] as $ep){
 $key=$ep['method'].' '.$ep['path'];
 if(!isset($contractRoutes[$key])||isset($documented[$key])||in_array($key,$hidden,true))throw new RuntimeException('Invalid public contract: '.$key);
 $documented[$key]=true;
 $docUrl='/docs/'.$g['id'].'/'.DocsHelper::slug($ep);if(isset($docUrls[$docUrl]))throw new RuntimeException('Ambiguous documentation page '.$docUrl);$docUrls[$docUrl]=true;
 if(empty($ep['authentication'])||empty($ep['authorization'])||!array_key_exists('example',$ep)||!DocsHelper::errors($ep,$g['id']))throw new RuntimeException('Incomplete documentation: '.$key);
 foreach([DocsHelper::sampleBody($ep),DocsHelper::sampleQuery($ep)] as $sample)foreach($sample as $name=>$value)if(($name==='id'||$name==='row_id'||str_ends_with($name,'_id'))&&!is_string($value))throw new RuntimeException('Numeric identifier sample '.$key);
 $op=$oa['paths'][$ep['path']][strtolower($ep['method'])];
 foreach($ep['params'] as $param){
  foreach(['name','in','type','required','desc','default'] as $field)if(!array_key_exists($field,$param))throw new RuntimeException('Missing parameter '.$field.' '.$key);
  if($param['in']==='path'&&!array_filter($op['parameters']??[],fn($p)=>$p['name']===$param['name']&&$p['in']==='path'&&$p['required']))throw new RuntimeException('Swagger path parameter missing '.$key);
 }
 foreach(DocsHelper::errors($ep,$g['id']) as [$status,$body])if(!isset($op['responses'][$status]['content']['application/json']['examples'][$body['error_code']]))throw new RuntimeException('Swagger dropped an error example '.$key);
}
foreach($contractRoutes as $key=>$route)if(!isset($documented[$key])&&!in_array($key,$hidden,true))throw new RuntimeException('Undocumented route '.$key);
foreach($hidden as $key)if(!isset($contractRoutes[$key]))throw new RuntimeException('Stale visibility policy '.$key);
foreach($oa['paths'] as $path=>$ops)if(preg_match('#workflow|member-add|member-remove|member-permissions|task-permissions|board-permissions|member-role#',$path))throw new RuntimeException('Internal API leaked into Swagger');
echo 'PASS '.count($contractRoutes).' routes, '.count($documented).' public contracts, '.count($visibility['internal']).' internal routes preserved; path parameters/auth/error examples agree with OpenAPI'.PHP_EOL;
