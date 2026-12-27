<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences as P;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);});
final class PreferencePushFixture{public static int $calls=0;public static function send(...$args):int{self::$calls++;return 201;}}
class_alias(PreferencePushFixture::class,'KarlixLaravel\\Shared\\Domain\\Notifications\\Services\\WebPush');class_alias(PreferencePushFixture::class,'KarlixLaravel\\Shared\\Domain\\Notifications\\Services\\WebPush');
$n=0;function prefCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);$GLOBALS['n']++;}
DB::pdo()->beginTransaction();try{
 $uid=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Preference fixture','status'=>'active','password_hash'=>'fixture']);
 $other=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Other fixture','status'=>'active','password_hash'=>'fixture']);
 prefCheck(P::get($uid)===P::DEFAULTS,'default enabled');$keys=array_keys(P::DEFAULTS);
 for($mask=0;$mask<32;$mask++){
  foreach($keys as$i=>$key)P::set($uid,$key,(bool)($mask&(1<<$i)));
  foreach(['due'=>'reminders','overdue'=>'overdue','chat'=>'colleagues','system'=>'karlix','support'=>'karlix']as$kind=>$key)prefCheck(P::allows($uid,$kind)===(P::get($uid)['enabled']&&P::get($uid)[$key]),'channel matrix');
 }
 prefCheck(P::get($other)===P::DEFAULTS,'other account unaffected');
 foreach(['App','KarlixLaravel']as$root){$model=$root==='App'?'KarlixLaravel\\Shared\\Persistence\\Repositories\\TaskModel':'KarlixLaravel\\Shared\\Persistence\\Repositories\\TaskModel';$push=$root.'\\Services\\Push';
  foreach($keys as$key)P::set($uid,$key,true);
  $task=DB::insert('tasks',['user_id'=>$uid,'assignee_id'=>$uid,'title'=>'Reminder preference fixture','due_date'=>date('Y-m-d',time()-60),'due_time'=>date('H:i:s',time()-60),'reminder_every'=>10,'reminder_unit'=>'minute','board_status'=>'todo']);
  $row=DB::one('SELECT * FROM tasks WHERE id=?',[$task]);prefCheck(P::reminderKind($row)==='due','first reminder type');
  P::set($uid,'reminders',false);prefCheck(!array_filter($model::dueNotifications($uid),fn($t)=>(int)$t['id']===$task),'disabled initial reminder omitted');prefCheck($model::claimNotifications($uid,[$task])===[],'disabled initial ack cannot bypass');
  DB::update('tasks',['due_date'=>date('Y-m-d',time()-3600),'due_time'=>date('H:i:s',time()-3600)],'id=?',[$task]);$row=DB::one('SELECT * FROM tasks WHERE id=?',[$task]);prefCheck(P::reminderKind($row)==='overdue','overdue starts even if first reminder disabled');prefCheck((bool)array_filter($model::dueNotifications($uid),fn($t)=>(int)$t['id']===$task),'overdue independent from initial');
  P::set($uid,'overdue',false);prefCheck($model::claimNotifications($uid,[$task])===[],'overdue ack cannot bypass');
  P::set($uid,'reminders',true);prefCheck(!array_filter($model::dueNotifications($uid),fn($t)=>(int)$t['id']===$task),'overdue off does not turn into normal reminder');
  P::set($uid,'overdue',true);prefCheck($model::claimNotifications($uid,[$task])===[$task],'enabled overdue claim');prefCheck($model::claimNotifications($uid,[$task])===[],'same occurrence claimed once');
  P::set($uid,'enabled',false);$before=DB::value('SELECT notified_at FROM tasks WHERE id=?',[$task]);prefCheck($model::claimNotifications($uid,[$task])===[]&&DB::value('SELECT notified_at FROM tasks WHERE id=?',[$task])===$before,'master off cannot consume occurrence');
  DB::insert('push_subscriptions',['user_id'=>$uid,'endpoint'=>'https://fcm.googleapis.com/pref-test-'.bin2hex(random_bytes(6)),'endpoint_hash'=>hash('sha256','pref-'.$root),'p256dh'=>'fixture','auth'=>'fixture']);
  $deliver=new ReflectionMethod($push,'deliver');$before=PreferencePushFixture::$calls;prefCheck($deliver->invoke(null,$uid,['title'=>'test','kind'=>'chat'])===0&&PreferencePushFixture::$calls===$before,'master off suppresses actual transport');
  P::set($uid,'enabled',true);P::set($uid,'colleagues',false);prefCheck($deliver->invoke(null,$uid,['title'=>'test','kind'=>'chat'])===0,'colleagues disabled transport');prefCheck($deliver->invoke(null,$uid,['title'=>'test','kind'=>'system'])>0,'Karlix independent transport');
  P::set($uid,'karlix',false);prefCheck($deliver->invoke(null,$uid,['title'=>'test','kind'=>'system'])===0,'Karlix disabled transport');P::set($uid,'colleagues',true);prefCheck($deliver->invoke(null,$uid,['title'=>'test','kind'=>'chat'])>0,'colleagues independent transport');
 }
 $dayOnly=['due_date'=>date('Y-m-d'),'due_time'=>null,'notified_at'=>null,'reminder_every'=>1,'reminder_unit'=>'minute'];prefCheck(P::reminderKind($dayOnly)==='due','date-only ends at midnight');
 $month=['due_date'=>'2025-01-31','due_time'=>'12:00:00','notified_at'=>null,'reminder_every'=>1,'reminder_unit'=>'month'];prefCheck(P::reminderKind($month)==='overdue','month interval supported');
}finally{DB::pdo()->rollBack();}echo "PASS $n notification preference assertions; native/legacy models and Push, stub transport without external send\n";
