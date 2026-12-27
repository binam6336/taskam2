<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n");exit(1);});
function scanEnv(string $k,string $v):void{putenv($k.'='.$v);$_ENV[$k]=$v;$r=new ReflectionProperty(KarlixLaravel\Shared\Core\Env::class,'vars');$vars=$r->getValue();$vars[$k]=$v;$r->setValue(null,$vars);}
function scanCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$dir=sys_get_temp_dir().'/karlix-scanner-'.bin2hex(random_bytes(6));mkdir($dir,0700);$oldPath=(string)getenv('PATH');$oldScan=(string)env('VIRUS_SCAN','');$oldReq=(string)env('VIRUS_SCAN_REQUIRED','false');
try{
 file_put_contents($dir.'/clamscan',"#!/bin/sh\nexit \"\${KX_SCAN_TEST_EXIT:-0}\"\n");chmod($dir.'/clamscan',0700);scanEnv('PATH',$dir.':'.$oldPath);
 foreach(['KarlixLaravel\\Shared\\Files\\Uploader','KarlixLaravel\\Shared\\Files\\Uploader']as$class){$scan=new ReflectionMethod($class,'virusScan');
  scanEnv('VIRUS_SCAN','');scanEnv('VIRUS_SCAN_REQUIRED','false');scanCheck($scan->invoke(null,$dir.'/file.txt')===null,"$class explicit optional/disabled policy");
  scanEnv('VIRUS_SCAN_REQUIRED','true');scanCheck(is_string($scan->invoke(null,$dir.'/file.txt')),"$class required scanner cannot be absent");
  scanEnv('VIRUS_SCAN','clamscan');scanEnv('VIRUS_SCAN_REQUIRED','false');
  if(in_array('--disabled',$argv,true)){scanCheck(!function_exists('exec')&&is_string($scan->invoke(null,$dir.'/file.txt')),"$class disabled exec rejects configured scan");continue;}
  scanEnv('KX_SCAN_TEST_EXIT','0');scanCheck($scan->invoke(null,$dir.'/file with spaces;not-a-command.txt')===null,"$class successful clean scan accepted");
  scanEnv('KX_SCAN_TEST_EXIT','1');scanCheck($scan->invoke(null,$dir.'/file.txt')==='فایل آلوده تشخیص داده شد',"$class infected file rejected");
  foreach(['2','127']as$exit){scanEnv('KX_SCAN_TEST_EXIT',$exit);scanCheck(is_string($scan->invoke(null,$dir.'/file.txt')),"$class scanner error $exit rejected even in optional mode");}
  scanEnv('VIRUS_SCAN','not-a-scanner');scanCheck(is_string($scan->invoke(null,$dir.'/file.txt')),"$class invalid configured scanner rejected");
 }
}finally{scanEnv('PATH',$oldPath);scanEnv('VIRUS_SCAN',$oldScan);scanEnv('VIRUS_SCAN_REQUIRED',$oldReq);@unlink($dir.'/clamscan');rmdir($dir);}
