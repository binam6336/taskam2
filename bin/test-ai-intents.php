<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/laravel/bootstrap/app.php';$native=!in_array('--legacy',$argv,true);require BASE_PATH.'/laravel/bootstrap/app.php';
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
final class IntentModelFixture {
    public static array $plan=[];public static array $messages=[];
    public static function enabled():bool{return true;}public static function timeout():int{return 5;}public static function model():string{return 'local-intent-fixture';}
    public static function chat(array $messages,int $maxTokens=700,array $meta=[]):array{self::$messages=$messages;return ['ok'=>true,'tokens'=>10,'content'=>json_encode(self::$plan,JSON_UNESCAPED_UNICODE)];}
}
$ns=$native?'KarlixLaravel\\Services\\':'App\\Services\\';$db=$native?KarlixLaravel\Shared\Database\DB::class:KarlixLaravel\Shared\Database\DB::class;$tasks=$native?KarlixLaravel\Shared\Persistence\Repositories\TaskModel::class:KarlixLaravel\Shared\Persistence\Repositories\TaskModel::class;
// هر نام سازگاری به همین کلاس واقعی می‌رسد؛ fixture باید نام canonical را جایگزین کند.
if (!class_alias(IntentModelFixture::class, \KarlixLaravel\Shared\Domain\AI\Services\Agnes::class)) throw new RuntimeException('Canonical AI fixture could not be installed');
$assistant=$ns.'Karlix\\Assistant';$actions=$ns.'Karlix\\Actions';$agent=$ns.'Karlix\\BoardAgent';$ops=$ns.'Karlix\\BoardOps';$context=$ns.'Karlix\\BoardContext';$access=$ns.'Access';$boardConfig=$ns.'BoardConfig';
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);});
$n=0;function intentCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);++$GLOBALS['n'];echo "PASS $msg\n";}
$db::pdo()->beginTransaction();try{
 $users=[];foreach(['owner','member','past','outsider'] as $role)$users[$role]=$db::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>$role,'password_hash'=>'fixture','status'=>'active']);
 [$owner,$member,$past,$outsider]=array_values($users);$p=$db::insert('projects',['user_id'=>$owner,'title'=>'زمان‌بندی هوش مصنوعی','priority_type'=>'percent']);
 foreach([$member,$past] as $uid)$db::insert('project_members',['project_id'=>$p,'user_id'=>$uid,'permissions'=>'["view"]','task_permissions'=>'["notes"]','board_view_users'=>'"all"']);
 $task=$db::insert('tasks',['project_id'=>$p,'user_id'=>$owner,'assignee_id'=>$member,'title'=>'تسک محرمانه آزمایشی']);
 $execute=static function(array $plan,int $actor,string $ask='پرسش')use($db,$task,$assistant,$actions){IntentModelFixture::$plan=$plan;$note=$db::insert('task_notes',['task_id'=>$task,'user_id'=>$actor,'note'=>'@کارلیکس '.$ask]);$db::insert('ai_requests',['task_id'=>$task,'note_id'=>$note,'user_id'=>$actor,'status'=>'pending']);$r=$assistant::run($actor,$task,$note,null,true);if($r['data']['state']==='confirmation'){$preview=KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::preview($actions,$actor,$task,$note);$decision=KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::decide($actions,$actor,$task,$note,'confirm',$preview['token']);$r['data']['state']=$decision['state'];}$reply=$db::one('SELECT * FROM ai_requests WHERE note_id=?',[$note]);return [$r['data']['state'],(string)$db::value('SELECT note FROM task_notes WHERE id=?',[$reply['reply_note_id']])];};
 $plan=static fn($type,$extra=[])=>['reply_type'=>'actions','actions'=>[['type'=>$type]+$extra],'message'=>''];
 [$state]=$execute($plan('set_confidential',['enabled'=>true]),$member,'این تسک رو محرمانه کن');intentCheck($state==='failed'&&!(int)$tasks::raw($task)['is_confidential'],'مدل نمی‌تواند مجوز محرمانگی سازنده را به عضو بدهد');
 $db::insert('task_viewers',['task_id'=>$task,'user_id'=>$past,'added_by'=>$owner]);
 [$state]=$execute($plan('set_confidential',['enabled'=>true]),$owner,'این تسک رو محرمانه کن');intentCheck($state==='done'&&(int)$tasks::raw($task)['is_confidential']===1&&(int)$db::value('SELECT COUNT(*) FROM task_viewers WHERE task_id=?',[$task])===1,'محرمانگی واقعی همراه حفظ بیننده‌های قبلی ثبت می‌شود');
 intentCheck(str_contains(IntentModelFixture::$messages[0]['content'],'این تسک رو محرمانه کن')&&str_contains(IntentModelFixture::$messages[0]['content'],'block_task')&&str_contains(IntentModelFixture::$messages[0]['content'],'چه کسایی روی این تسک کار کردن'),'واژگان محاوره‌ای و ابزارهای جدید در پرامپت واقعی وجود دارند');
 $db::insert('task_events',['task_id'=>$task,'user_id'=>$past,'type'=>'assignee','data'=>json_encode(['from'=>$past,'to'=>$member])]);$db::insert('task_notes',['task_id'=>$task,'user_id'=>$past,'note'=>'گزارش پیشرفت']);
 [$state,$reply]=$execute($plan('task_participants'),$owner,'چه کسایی روی این تسک کار کردن؟');intentCheck($state==='done'&&str_contains($reply,'past')&&str_contains($reply,'مسئول در تاریخچه')&&str_contains($reply,'یادداشت')&&!str_contains($reply,'outsider'),'پاسخ مشارکت‌کنندگان از سوابق واقعی است؛ عضو بی‌ربط افشا نمی‌شود');
 [$state]=$execute($plan('task_participants'),$outsider);intentCheck($state==='refused','کاربر خارج پروژه حتی با طرح معتبر مدل به سوابق دسترسی ندارد');
 [$state]=$execute($plan('block_task'),$member,'تسک رو مسدود کن');intentCheck($state==='failed'&&$tasks::raw($task)['blocked_at']===null,'مسدودکردن بدون مجوز رد می‌شود');
 [$state]=$execute($plan('block_task'),$owner,'تسک رو مسدود کن');intentCheck($state==='done'&&$tasks::raw($task)['blocked_at']!==null&&(int)$db::value("SELECT COUNT(*) FROM task_events WHERE task_id=? AND type='blocked'",[$task])===1,'مسدودی واقعی بدون حذف داده با تاریخچه ثبت می‌شود');
 [$ok,$bad]=$actions::validate([['type'=>'set_confidential','enabled'=>'true'],['type'=>'run_sql']],['labels'=>[],'members'=>[],'statuses'=>[],'project_id'=>$p]);intentCheck(!$ok&&count($bad)===2,'بولین نامعتبر و عملیات خارج فهرست سفید رد می‌شوند');
 $ids=[];foreach([20,95,50,80,95] as $i=>$pct)$ids[]=$db::insert('tasks',['project_id'=>$p,'user_id'=>$owner,'assignee_id'=>$member,'title'=>'پخش '.$i,'board_status'=>'in_progress','priority'=>'high','priority_percent'=>$pct,'due_time'=>'11:30']);
 $project=$db::one('SELECT * FROM projects WHERE id=?',[$p]);$c=$agent::session($owner,null,$p,null,true);
 IntentModelFixture::$plan=['done'=>true,'message'=>'پیش‌نمایش زمان‌بندی','tool_calls'=>[['name'=>'preview_schedule','args'=>['target'=>['column'=>'in_progress'],'start_after_days'=>5,'per_day'=>2,'priority_order'=>'desc']]]];
 // قرارداد مدل در مسیر واقعی BoardAgent
 $r=$agent::message($c,'تسک‌های بورد در حال انجام را از ۵ روز دیگر، روزی ۲ تا با اولویت بیشتر نزدیک‌تر پخش کن',[],[]);
 intentCheck($r['ok'],'پیام بورد از حلقهٔ واقعی مدل و ابزار عبور می‌کند');
 $act=$db::one('SELECT * FROM ai_actions WHERE session_id=? ORDER BY id DESC LIMIT 1',[$c->session['id']]);intentCheck($act!==null,'ابزار زمان‌بندی پیش‌نمایش واقعی قابل تأیید می‌سازد');
 $payload=json_decode($act['payload'],true);$expected=[$ids[1],$ids[4],$ids[3],$ids[2],$ids[0]];$today=new DateTimeImmutable('today',new DateTimeZone('Asia/Tehran'));
 intentCheck(array_column($payload['tasks'],'id')===$expected,'اولویت درصدی نزولی با شکستن تساوی پایدار مرتب می‌شود');
 foreach($payload['tasks'] as $i=>$it)intentCheck($it['after']['due_date']===$today->modify('+'.(5+intdiv($i,2)).' days')->format('Y-m-d'),'روز صحیح برای تسک '.($i+1));
 intentCheck($tasks::raw($ids[0])['due_date']===null,'پیش‌نمایش به‌تنهایی هیچ تاریخی را تغییر نمی‌دهد');
 $token=$ops::reissue((int)$act['id']);$applied=$ops::apply($c,$act['pid'],$token);intentCheck($applied['ok']&&$applied['data']['block']['ok']===5,'تأیید توکن یک‌بارمصرف پنج موعد را از سرویس اصلی ثبت می‌کند');
 foreach($expected as $i=>$id)intentCheck($tasks::raw($id)['due_date']===$today->modify('+'.(5+intdiv($i,2)).' days')->format('Y-m-d')&&$tasks::raw($id)['due_time']==='11:30:00','مقدار واقعی پایگاه داده و حفظ ساعت تسک '.($i+1));
 intentCheck(!$ops::apply($c,$act['pid'],$token)['ok'],'تأیید دوباره همان برنامه اجرا نمی‌شود');
 intentCheck(str_contains(IntentModelFixture::$messages[0]['content'],'start_after_days:5')&&str_contains(IntentModelFixture::$messages[0]['content'],'NOT assigning users'),'پرامپت بورد پخش تاریخ را از تقسیم مسئولیت جدا می‌کند');
 $c->filters=['mine'=>false,'q'=>'پخش 3'];$filtered=$ops::previewSchedule($c,['target'=>['column'=>'in_progress'],'start_after_days'=>8,'per_day'=>1]);intentCheck(($filtered['data']['schedule']['tasks']??0)===1,'فیلتر فعال بورد در زمان‌بندی رعایت می‌شود');$c->filters=['mine'=>false,'q'=>''];
 $memberC=$agent::session($member,null,$p,null,true);$denied=$ops::previewSchedule($memberC,['target'=>['column'=>'in_progress'],'start_after_days'=>5,'per_day'=>2]);intentCheck(($denied['data']['affected']??-1)===0&&$denied['data']['not_allowed']===5,'بدون edit_due پیش‌نمایش قابل اجرا ساخته نمی‌شود');
 foreach([['per_day'=>0],['per_day'=>1.5],['start_after_days'=>-1],['start_date'=>'2026-02-30','start_after_days'=>null],['target'=>['column'=>'done']],['target'=>['column'=>'foreign']],['target'=>['column'=>'in_progress','selected'=>true]]] as $invalid){$a=array_replace(['target'=>['column'=>'in_progress'],'start_after_days'=>5,'per_day'=>2],$invalid);$result=$ops::previewSchedule($c,$a);intentCheck(isset($result['data']['error']),'پارامتر یا محدودهٔ نامعتبر بدون تغییر رد می‌شود');}
 $db::update('projects',['priority_type'=>'category'],'id=?',[$p]);foreach($ids as $i=>$id)$db::update('tasks',['priority'=>['low','high','medium','high','low'][$i]],'id=?',[$id]);$c->refresh();$cat=$ops::previewSchedule($c,['target'=>['column'=>'in_progress'],'start_after_days'=>9,'per_day'=>2]);$catAct=$ops::find($c,$cat['blocks'][0]['action']);$data=json_decode($catAct['payload'],true);intentCheck(array_column($data['tasks'],'id')===[$ids[1],$ids[3],$ids[2],$ids[0],$ids[4]],'پروژه با اولویت دسته‌بندی هم با ترتیب صحیح پخش می‌شود');
 $c->filters=['mine'=>false,'q'=>'هیچ-تسکی-نیست'];intentCheck(isset($ops::previewSchedule($c,['target'=>['column'=>'in_progress'],'start_after_days'=>5,'per_day'=>2])['data']['error']),'محدودهٔ خالی برنامهٔ بی‌معنی نمی‌سازد');
 $c->filters=['mine'=>false,'q'=>''];
 $db::update('project_members',['task_permissions'=>'["notes","edit_due"]'],'project_id=? AND user_id=?',[$p,$member]);$access::forgetProjectRoles();
 $memberC=$agent::session($member,null,$p,null,true);$pending=$ops::previewSchedule($memberC,['target'=>['column'=>'in_progress'],'start_after_days'=>12,'per_day'=>2]);
 intentCheck(($pending['data']['affected']??0)===5,'مجوز فعلی هنگام ساخت پیش‌نمایش بررسی می‌شود');
 $snap=array_map(static fn($id)=>$tasks::raw($id)['due_date'],$ids);
 $db::update('project_members',['task_permissions'=>'["notes"]'],'project_id=? AND user_id=?',[$p,$member]);$access::forgetProjectRoles();
 $block=$pending['blocks'][0];$revoked=$ops::apply($memberC,$block['action'],$block['token']);
 intentCheck($revoked['data']['block']['ok']===0&&$revoked['data']['block']['fail']===5&&$snap===array_map(static fn($id)=>$tasks::raw($id)['due_date'],$ids),'لغو مجوز پس از پیش‌نمایش هنگام تأیید دوباره بررسی می‌شود');
 $export=$ns.'Karlix\\Export';intentCheck(!$export::make($c,'workload','csv')['ok'],'گزارش بار کاری هنگام غیرفعال بودن قابلیت ساخته نمی‌شود');
 for($i=0;$i<101;$i++)$db::insert('tasks',['project_id'=>$p,'user_id'=>$owner,'assignee_id'=>$member,'title'=>'زیاد '.$i,'board_status'=>'todo']);
 $c->refresh();$large=$ops::previewSchedule($c,['target'=>['column'=>'todo'],'start_after_days'=>5,'per_day'=>2]);
 intentCheck(isset($large['data']['error'])&&!empty($large['blocks']),'بیش از سقف صد تسک به‌وضوح رد می‌شود و بخشی بی‌اطلاع حذف نمی‌شود');
 echo "OK $n checks (".($native?'Laravel':'legacy')."); fake model; no paid provider call\n";
}finally{if($db::pdo()->inTransaction())$db::pdo()->rollBack();}
