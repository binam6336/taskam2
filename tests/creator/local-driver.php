<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Core\Creator;
use KarlixLaravel\Shared\Core\Env;
use KarlixLaravel\Shared\Auth\Authentication as Auth;use KarlixLaravel\Shared\Database\DB;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
$in=json_decode($argv[1]??'{}',true);
if(($in['action']??'')==='fixture'){
 $backup=tempnam('/tmp','kx-creator-env-backup-');file_put_contents($backup,file_get_contents(BASE_PATH.'/.env'));chmod($backup,0600);
 $pass='Other-'.bin2hex(random_bytes(12));$other=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Other admin fixture','role'=>'admin','admin_role'=>'internal','status'=>'active','password_hash'=>Auth::hash($pass)]);
 $ordinaryToken=\KarlixLaravel\Shared\Persistence\Repositories\TokenModel::create($other,'Other creator fixture',null);
 $plain='tk_'.bin2hex(random_bytes(24));$old=DB::insert('api_tokens',['user_id'=>Creator::id(),'name'=>'Creator legacy fixture','token_hash'=>hash('sha256',$plain),'token_prefix'=>substr($plain,0,10)]);
 echo json_encode(['backup'=>$backup,'creator'=>['username'=>Creator::username(),'password'=>Env::raw('CREATOR_PASSWORD'),'pid'=>Creator::user()['pid'],'name'=>Creator::user()['first_name']],'other'=>['id'=>$other,'mobile'=>DB::value('SELECT mobile FROM users WHERE id=?',[$other]),'password'=>$pass,'token'=>$ordinaryToken['token']],'old'=>['id'=>$old,'token'=>$plain]]);
}elseif(($in['action']??'')==='rotate'){
 $new='Rotated-'.bin2hex(random_bytes(24));$path=BASE_PATH.'/.env';$text=file_get_contents($path);$text=preg_replace('/^CREATOR_PASSWORD=.*$/m',"CREATOR_PASSWORD='".$new."'",$text);file_put_contents($path,$text);chmod($path,0600);echo json_encode(['password'=>$new]);
}elseif(($in['action']??'')==='cleanup'){
 if(str_starts_with($in['backup']??'','/tmp/kx-creator-env-backup-')&&is_file($in['backup'])){file_put_contents(BASE_PATH.'/.env',file_get_contents($in['backup']));chmod(BASE_PATH.'/.env',0600);unlink($in['backup']);}
 DB::run('DELETE FROM users WHERE id=?',[(int)$in['other']]);DB::run('DELETE FROM api_tokens WHERE id=?',[(int)$in['old']]);DB::run("DELETE FROM api_tokens WHERE user_id=? AND name='Swagger (تست API)' AND created_at>=?",[Creator::id(),$in['started']]);echo '{}';
}
