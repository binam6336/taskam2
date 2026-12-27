<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||getenv('KARLIX_SCANNER_TEST')!=='1'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
if(!str_ends_with((string)env('DB_NAME'),'_test')){http_response_code(404);exit;}
header('Content-Type: application/json');if($_SERVER['REQUEST_METHOD']==='GET'){echo '{}';exit;}
$mode=(string)($_POST['mode']??'error');$settings=['VIRUS_SCAN'=>$mode==='missing'?'':'clamscan','VIRUS_SCAN_REQUIRED'=>'true'];
$r=new ReflectionProperty(KarlixLaravel\Shared\Core\Env::class,'vars');$vars=$r->getValue();foreach($settings as$k=>$v)$vars[$k]=$v;$r->setValue(null,$vars);
putenv('KX_SCAN_TEST_EXIT='.(['clean'=>'0','infected'=>'1','error'=>'2'][$mode]??'2'));
$class=($_POST['engine']??'')==='legacy'?KarlixLaravel\Shared\Files\Uploader::class:KarlixLaravel\Shared\Files\Uploader::class;
$db=KarlixLaravel\Shared\Database\DB::class;$uid=$db::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Upload scanner fixture','status'=>'active','password_hash'=>'fixture']);
$dir=$class::dir('task_attachments');$before=count(glob($dir.'/kx_security_test_*')?:[]);
$res=$class::saveAttachment($_FILES['attachment'],'task_attachments','kx_security_test',$class::ATTACH_TYPES,$class::ATTACH_MAX,$uid);$stored=false;
if($res['ok']){$path=$dir.'/'.$res['name'];$stored=is_file($path)&&file_get_contents($path)==='SYNTHETIC SCANNED FILE';unlink($path);}
$db::run('DELETE FROM users WHERE id=?',[$uid]);
echo json_encode(['ok'=>$res['ok'],'stored'=>$stored,'no_promoted_file'=>count(glob($dir.'/kx_security_test_*')?:[])===$before,'error'=>$res['error']??null]);
