<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Core\Creator;
use KarlixLaravel\Shared\Core\Env;
use KarlixLaravel\Shared\Core\Request;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Auth\Authentication as Legacy;
use KarlixLaravel\Shared\Auth\Authentication as Native;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_USER_AGENT']='Creator test';$_SERVER['REQUEST_URI']='/login';$_SERVER['REQUEST_METHOD']='POST';
function creatorCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$file=tempnam('/tmp','kx-creator-config-');chmod($file,0600);$change=static function(array $vars)use($file):void{$out='';foreach($vars as $k=>$v)$out.=$k."='".$v."'\n";file_put_contents($file,$out);Env::load($file);};
DB::pdo()->beginTransaction();try{
 $dbPassword='Database-'.bin2hex(random_bytes(10));$password='Env-# $ ! '.bin2hex(random_bytes(12)).'\\';
 $root=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Database name','role'=>'admin','status'=>'active','password_hash'=>Legacy::hash($dbPassword)]);$mobile=DB::value('SELECT mobile FROM users WHERE id=?',[$root]);
 $other=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Other admin','role'=>'admin','admin_role'=>'internal','status'=>'active','password_hash'=>Legacy::hash($dbPassword)]);
 $vars=['CREATOR_USER_PID'=>pid('users',$root),'CREATOR_USER_ID'=>'','CREATOR_USERNAME'=>'creator.test','CREATOR_PASSWORD'=>$password,'CREATOR_NAME'=>'Environment Creator','CREATOR_EMAIL'=>'creator@example.invalid'];$change($vars);
 creatorCheck(Creator::ready()&&Creator::id()===$root,'شناسه پایدار از اتصال تنظیم‌شده و اعتبار ورود از env آماده است');
 creatorCheck(Creator::verify($password)&&!Creator::verify($dbPassword),'رمز دارای # و دلار و فاصله و بک‌اسلش بدون تغییر خوانده و رمز دیتابیس رد می‌شود');
 creatorCheck(Creator::user()['first_name']==='Environment Creator'&&Creator::user()['password_hash']==='','اطلاعات نمایشی از env و آرایه کاربر بدون رمز/هش ورود است');
 $req=Request::capture();
 foreach([Legacy::class,Native::class]as$auth){
  creatorCheck($auth::attempt('creator.test',$password,$req,false,false)['ok'],'ورود env در '.$auth.' موفق است');
  creatorCheck(!$auth::attempt('creator.test',$dbPassword,$req,false,false)['ok'],'رمز دیتابیس در '.$auth.' جایگزین نمی‌شود');
  creatorCheck(!$auth::attempt($mobile,$dbPassword,$req,false,false)['ok'],'ورود با موبایل و رمز قدیمی در '.$auth.' بسته است');
  creatorCheck($auth::superAdminId()===$root&&$auth::adminRole(Creator::user())==='super','تشخیص مدیر اصلی در '.$auth.' به first admin دیتابیس وابسته نیست');
 }
 $stamp=Legacy::passwordVersion(Creator::user());
 DB::update('users',['password_hash'=>Legacy::hash('Different-database-password'),'first_name'=>'Changed DB','status'=>'blocked','role'=>'user','admin_role'=>'support'],'id=?',[$root]);
 creatorCheck(Creator::user()['status']==='active'&&Creator::user()['role']==='admin'&&Creator::user()['first_name']==='Environment Creator'&&Legacy::passwordVersion(Creator::user())===$stamp,'تغییر اطلاعات/رمز/نقش دیتابیس روی هویت و رمز Creator اثر ندارد');
 creatorCheck(Legacy::verifyPassword(Creator::user(),$password)&&Native::verifyPassword(Creator::user(),$password),'تأیید رمز عملیات حساس در هر دو مسیر از env است');
 creatorCheck(Legacy::confirmTokenPassword($root,$password)===null&&Native::confirmTokenPassword($root,$dbPassword)!==null,'ساخت توکن نیز رمز env را می‌سنجد و رمز دیتابیس را نمی‌پذیرد');
 $ordinary=DB::value('SELECT mobile FROM users WHERE id=?',[$other]);creatorCheck(Native::attempt($ordinary,$dbPassword,$req,false,false)['ok'],'ورود سایر مدیران با دیتابیس حفظ شده است');
 $token=\KarlixLaravel\Shared\Persistence\Repositories\TokenModel::create($root,'Creator fixture',null);$hash=DB::value('SELECT token_hash FROM api_tokens WHERE id=?',[$token['id']]);
 creatorCheck(hash_equals(Creator::tokenHash($token['token']),$hash)&&!hash_equals(hash('sha256',$token['token']),$hash),'توکن Creator به نسخه اعتبار env گره می‌خورد و راز خام ذخیره نمی‌شود');
 $vars['CREATOR_PASSWORD']='New-'.bin2hex(random_bytes(20));$change($vars);
 creatorCheck(Legacy::passwordVersion(Creator::user())!==$stamp&&!hash_equals(Creator::tokenHash($token['token']),$hash),'تغییر رمز env نسخه نشست و اعتبار توکن قبلی را باطل می‌کند');
 $vars['CREATOR_PASSWORD']='';$change($vars);creatorCheck(!Creator::ready()&&!Native::attempt('creator.test',$dbPassword,$req,false,false)['ok'],'تنظیمات ناقص هیچ fallback به دیتابیس ندارد');
 $vars['CREATOR_PASSWORD']='null';$change($vars);creatorCheck(Creator::verify('null'),'رمز تحت‌اللفظی null به مقدار null تبدیل نمی‌شود');
 $vars['CREATOR_PASSWORD']=$password;$vars['CREATOR_USER_PID']='';$vars['CREATOR_USER_ID']=(string)$root;$change($vars);creatorCheck(Creator::id()===$root&&Creator::verify($password),'اتصال با ID صریح نیز به همان هویت و اعتبار env می‌رسد');
}finally{DB::pdo()->rollBack();unlink($file);Env::load(BASE_PATH.'/.env');}
