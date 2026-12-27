<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require dirname(__DIR__).'/laravel/bootstrap/app.php';
require BASE_PATH.'/laravel/vendor/autoload.php';
if (!str_ends_with((string)env('DB_NAME'),'_test')) { exit(1); }
$app=KarlixLaravel\Bridge::application();
$app->instance('request', Illuminate\Http\Request::create('/'));
$routes=$app->make('panel.routes');
$baseline = json_decode(file_get_contents(BASE_PATH.'/docs/migration/user-routes.json'), true, 512, JSON_THROW_ON_ERROR);
if (count($baseline) > count($routes)) { throw new RuntimeException('route count differs'); }
$byContract=[]; foreach($routes as $route) $byContract[$route['method'].' '.$route['path']]=$route;
foreach($baseline as $expected){
    $key=$expected['method'].' '.$expected['path'];
    if(!isset($byContract[$key]) || $byContract[$key]['mw']!==$expected['middleware']) throw new RuntimeException('route contract differs: '.$key);
}
// Session روی هر دو driver اصلی و بدون دست زدن به هویت نشست کار می‌کند.
$store = $app->make('session.store');
$store->put('nested.name', 'مقدار');
$store->flash('notice', 'پیام');
$store->save();
$store->save(); // ذخیره دوباره نباید flash را همین حالا پاک کند
$store = new KarlixLaravel\Shared\Session\SharedStore();
if ($store->get('nested.name') !== 'مقدار' || $store->get('notice') !== 'پیام') { throw new RuntimeException('session persistence failed'); }
KarlixLaravel\Shared\Core\Session::scope('native-test-window');
$scoped = new KarlixLaravel\Shared\Session\SharedStore();
if ($scoped->has('notice')) { throw new RuntimeException('session scope leak'); }
$scoped->put('nested.name', 'پنجره'); $scoped->save();
KarlixLaravel\Shared\Core\Session::scope(null);
$store = new KarlixLaravel\Shared\Session\SharedStore();
if ($store->get('nested.name') !== 'مقدار') { throw new RuntimeException('root session modified'); }
KarlixLaravel\Shared\Core\Session::destroy();

foreach($routes as $route){
 $c=$route['handler'][0];
 if(!str_starts_with($c,'KarlixLaravel\\')||!is_subclass_of($c,Illuminate\Routing\Controller::class))throw new RuntimeException('legacy controller '.$c);
}
echo "PASS route contracts/shared Store persistence/flash/impersonation scopes\n";
echo 'PASS native Laravel handlers: '.count($routes)."\n";
try {
 KarlixLaravel\Shared\Database\DB::pdo()->beginTransaction();
 $owner=KarlixLaravel\Shared\Database\DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'بومی','password_hash'=>'test','status'=>'active']);
 $member=KarlixLaravel\Shared\Database\DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'عضو','password_hash'=>'test','status'=>'active']);
 $p=KarlixLaravel\Shared\Database\DB::insert('projects',['user_id'=>$owner,'title'=>'سیاست']);
 $t=KarlixLaravel\Shared\Database\DB::insert('tasks',['user_id'=>$owner,'assignee_id'=>$owner,'project_id'=>$p,'title'=>'متن بومی']);
 if (KarlixLaravel\Shared\Core\ContentCipher::enabled() && !str_starts_with((string) KarlixLaravel\Shared\Database\DB::pdo()->query('SELECT title FROM tasks WHERE id='.(int)$t)->fetchColumn(), KarlixLaravel\Shared\Core\ContentCipher::PREFIX)) { throw new RuntimeException('native repository stored plaintext'); }
 $user=KarlixLaravel\Shared\Persistence\Models\User::find($owner);$task=KarlixLaravel\Shared\Persistence\Models\Task::find($t);
 if($task->title!=='متن بومی'||$task->toArray()['title']!=='متن بومی')throw new RuntimeException('model decryption failed');
 if(!Illuminate\Support\Facades\Gate::forUser($user)->allows('update',$task))throw new RuntimeException('owner policy rejected');
 if(Illuminate\Support\Facades\Gate::forUser(KarlixLaravel\Shared\Persistence\Models\User::find($member))->allows('update',$task))throw new RuntimeException('policy allowed unrelated user');
 if($user->toArray()['password_hash']??false)throw new RuntimeException('hash leaked');
 Illuminate\Support\Facades\Auth::guard('karlix')->setUser($user);
 if(Illuminate\Support\Facades\Auth::id()!==$owner)throw new RuntimeException('guard failed');

 KarlixLaravel\Shared\Database\DB::update('users', ['task_link_access'=>'all'], 'id=?', [$owner]);
 KarlixLaravel\Shared\Database\DB::update('tasks', ['is_confidential'=>1], 'id=?', [$t]);
 $n=KarlixLaravel\Shared\Database\DB::insert('task_notes',['task_id'=>$t,'user_id'=>$owner,'note'=>'خصوصی']);
 $fileController=new KarlixLaravel\Shared\Http\Controllers\FileController(KarlixLaravel\Shared\Core\Request::capture());
 $allowed=new ReflectionMethod($fileController,'allowed');
 foreach (['task_attachments'=>['task_id',$t], 'note_attachments'=>['note_id',$n]] as $type=>[$column,$parent]) {
     $name='native_security_'.bin2hex(random_bytes(6)).'.txt';
     KarlixLaravel\Shared\Database\DB::insert($type,[$column=>$parent,'user_id'=>$owner,'file_name'=>'secret.txt','file_path'=>$name,'file_size'=>1,'file_ext'=>'txt','file_mime'=>'text/plain']);
     if ($allowed->invoke($fileController,$type,$name,$member)) { throw new RuntimeException('confidential attachment leaked via shared link'); }
     if (!$allowed->invoke($fileController,$type,$name,$owner)) { throw new RuntimeException('owner attachment rejected'); }
 }
 echo "PASS Eloquent/decryption/hidden hashes/native Policies and Guard/shared transaction\n";
 echo "PASS confidential task/note attachments remain private with public share links\n";
}finally{if(KarlixLaravel\Shared\Database\DB::pdo()->inTransaction())KarlixLaravel\Shared\Database\DB::pdo()->rollBack();}
