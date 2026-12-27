<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\AI\Services\BoardAgent;
use KarlixLaravel\Shared\Domain\AI\Services\Export;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n");exit(1);});
$in=json_decode($argv[1]??'{}',true);$f=$in['fixture'];$actor=(int)$f['users']['actor']['id'];$owner=(int)$f['users']['owner']['id'];
if(!str_starts_with((string)DB::value('SELECT mobile FROM users WHERE id=?',[$actor]),'099'))exit(1);
$project=KarlixLaravel\Shared\Core\Pid::id('projects',$f['projects']['B']);
if(in_array($in['action']??'', ['completion','local_completion'],true)){
 DB::update('users',['task_quota_tier'=>'professional'],'id=?',[$actor]);
 $task=KarlixLaravel\Shared\Core\Pid::id('tasks',$f['tasks']['A']);$note=DB::insert('task_notes',['task_id'=>$task,'user_id'=>$actor,'note'=>($in['action']==='local_completion'?'**@کارلیکس** اکی شده ببند تسک رو':'@کارلیکس تسک تکمیله')]);$id=DB::insert('ai_requests',['task_id'=>$task,'note_id'=>$note,'user_id'=>$actor,'status'=>$in['action']==='local_completion'?'pending':'running']);
 if($in['action']==='completion') KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::propose(DB::one('SELECT * FROM ai_requests WHERE id=?',[$id]),DB::one('SELECT * FROM tasks WHERE id=?',[$task]),[['type'=>'change_status','status'=>'done','reason'=>'','expected_from'=>DB::value('SELECT board_status FROM tasks WHERE id=?',[$task])]],[]);
 echo json_encode(['note'=>pid('task_notes',$note),'task'=>$f['tasks']['A']]);
}elseif(($in['action']??'')==='inspect_completion'){
 echo json_encode(DB::one('SELECT board_status,is_completed FROM tasks WHERE pid=?',[$f['tasks']['A']]));
}elseif(($in['action']??'')==='notification_messages'){
 $baseline=KarlixLaravel\Shared\Persistence\Repositories\ChatModel::create($owner,$actor,'Preference baseline');
 KarlixLaravel\Shared\Persistence\Repositories\ChatModel::create(KarlixLaravel\Shared\Persistence\Repositories\UserModel::botId(),$actor,'SYNTHETIC KARLIX MESSAGE');
 KarlixLaravel\Shared\Persistence\Repositories\ChatModel::create($owner,$actor,'SYNTHETIC COLLEAGUE MESSAGE');
 echo json_encode(['baseline'=>pid('chat_messages',$baseline)]);
}elseif(($in['action']??'')==='notification_inspect'){
 echo json_encode(['actor'=>KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::get($actor),'owner'=>KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::get($owner),'messages'=>(int)DB::value('SELECT COUNT(*) FROM chat_messages WHERE receiver_id=?',[$actor])]);
}elseif(($in['action']??'')==='confirmation'){
 $task=KarlixLaravel\Shared\Core\Pid::id('tasks',$f['tasks']['A']);$note=DB::insert('task_notes',['task_id'=>$task,'user_id'=>$actor,'note'=>'@کارلیکس تغییر حساس نیازمند تأیید']);$id=DB::insert('ai_requests',['task_id'=>$task,'note_id'=>$note,'user_id'=>$actor,'status'=>'running']);
 KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::propose(DB::one('SELECT * FROM ai_requests WHERE id=?',[$id]),DB::one('SELECT * FROM tasks WHERE id=?',[$task]),[['type'=>'set_confidential','enabled'=>true]],[]);
 echo json_encode(['note'=>pid('task_notes',$note),'task'=>$f['tasks']['A']]);
}elseif(($in['action']??'')==='inspect_confirmation'){
 echo json_encode(['confidential'=>(int)DB::value('SELECT is_confidential FROM tasks WHERE pid=?',[$f['tasks']['A']])]);
}elseif(($in['action']??'')==='seed'){
 DB::update('users',['task_quota_tier'=>'professional'],'id=?',[$actor]);
 $secret='WITHDRAWN-HTTP-'.bin2hex(random_bytes(6));DB::update('tasks',['title'=>$secret],'pid=?',[$f['tasks']['B']]);
 $c=BoardAgent::session($actor,null,$project,null,true);$id=BoardAgent::note($c,$secret,[['type'=>'text','segs'=>[['t'=>'s','v'=>$secret]]],['type'=>'table','title'=>$secret,'cols'=>['x'],'rows'=>[[$secret]]]]);
 DB::run('UPDATE ai_board_messages SET client_ref=? WHERE id=?',['ABCDEF0123456789',$id]);$e=Export::make($c,'board','csv');
 $ticket=DB::insert('support_tickets',['user_id'=>$owner,'subject'=>'Security HTTP fixture']);$name=bin2hex(random_bytes(16)).'.txt';
 file_put_contents(KarlixLaravel\Shared\Files\Uploader::dir('support_files').'/'.$name,'SYNTHETIC SUPPORT FILE');DB::insert('support_messages',['ticket_id'=>$ticket,'sender_id'=>$owner,'message'=>'test','attachment'=>$name]);
 echo json_encode(['secret'=>$secret,'session'=>$c->session['pid'],'download'=>$e['block']['url'],'support'=>$name]);
}elseif($in['action']==='revoke'){DB::update('tasks',['is_confidential'=>1],'pid=?',[$f['tasks']['B']]);echo '{}';
}elseif($in['action']==='admin'){DB::update('users',['role'=>'admin','admin_role'=>'internal','admin_permissions'=>json_encode($in['allowed']?['support_view']:[])],'id=?',[$actor]);echo '{}';
}elseif($in['action']==='remove_member'){DB::update('users',['role'=>'user','admin_role'=>null,'admin_permissions'=>null],'id=?',[$actor]);DB::run('DELETE FROM project_members WHERE project_id=? AND user_id=?',[$project,$actor]);echo '{}';
}elseif($in['action']==='cleanup'){
 foreach(DB::column('SELECT file FROM ai_exports WHERE user_id=?',[$actor])as$file)@unlink(STORAGE_PATH.'/app/ai-exports/'.basename($file));
 foreach(DB::column('SELECT attachment FROM support_messages WHERE ticket_id IN (SELECT id FROM support_tickets WHERE user_id=?)',[$owner])as$name)if(preg_match('/^[a-f0-9]{32}\.txt$/',(string)$name))@unlink(KarlixLaravel\Shared\Files\Uploader::dir('support_files').'/'.$name);
 echo '{}';
}
