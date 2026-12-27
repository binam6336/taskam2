<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
define('BASE_PATH', dirname(__DIR__));
define('STORAGE_PATH', sys_get_temp_dir() . '/karlix-log-test-' . bin2hex(random_bytes(6)));
function env(string $key, mixed $default=null): mixed { return ['AI_LOG_RETENTION_DAYS'=>7,'LOG_RETENTION_DAYS'=>0][$key] ?? $default; }
require_once BASE_PATH . '/laravel/app/Shared/Core/Log.php';require_once BASE_PATH . '/laravel/app/Shared/Domain/AI/Services/AiLog.php';require_once BASE_PATH . '/laravel/app/Shared/Domain/AI/Services/AiLog.php';
function logCheck(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label);echo "PASS $label\n"; }
$old=date('Y-m-d',time()-20*86400);mkdir(STORAGE_PATH.'/logs/AI',0700,true);file_put_contents(STORAGE_PATH.'/logs/AI/'.$old.'.log','old sensitive sample');
try {
 $secret='CONFIDENTIAL-TEXT-'.bin2hex(random_bytes(6));
 foreach(['KarlixLaravel\\Shared\\Domain\\AI\\Services\\AiLog','KarlixLaravel\\Shared\\Domain\\AI\\Services\\AiLog'] as $class)$class::failure(['feature'=>'board','error'=>'bad_json','user'=>123,'real_user'=>456,'http'=>200,'ms'=>10,'prompt'=>$secret,'message'=>$secret,'request'=>['model'=>$secret,'bytes'=>120,'messages'=>[['role'=>'user','content'=>$secret]]],'response'=>$secret,'context'=>['project_name'=>$secret],'exception'=>new RuntimeException($secret)]);
 $file=STORAGE_PATH.'/logs/AI/'.date('Y-m-d').'.log';$data=file_get_contents($file);
 logCheck(!str_contains($data,$secret),'prompt/context/model/response/exception message are never logged');
 logCheck(str_contains($data,'bad_json')&&str_contains($data,'"http":200')&&str_contains($data,'"message_count":1'),'diagnostic code and numeric metadata retained');
 logCheck(!str_contains(file_get_contents(STORAGE_PATH.'/logs/'.date('Y-m-d').'.log'),$secret),'general log contains no sensitive text');
 logCheck((fileperms($file)&0777)===0600&&(fileperms(dirname($file))&0777)===0700,'AI log file and directory permissions restricted');
 logCheck(!is_file(STORAGE_PATH.'/logs/AI/'.$old.'.log'),'AI retention remains active when general retention is unlimited');
 logCheck(!str_contains(file_get_contents(dirname((new ReflectionClass(\KarlixLaravel\Shared\Domain\AI\Services\AiLog::class))->getFileName()).'/BoardAgent.php'),'KX_DEBUG_RAW'),'raw model dump removed from canonical agent');
}finally{foreach(glob(STORAGE_PATH.'/logs/AI/*')?:[]as$f)unlink($f);foreach(glob(STORAGE_PATH.'/logs/*')?:[]as$f)if(is_file($f))unlink($f);@unlink(STORAGE_PATH.'/logs/.cleaned');rmdir(STORAGE_PATH.'/logs/AI');rmdir(STORAGE_PATH.'/logs');rmdir(STORAGE_PATH);}
