<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$payload=json_decode($argv[1]??'{}',true);
// Reuse guarded synthetic users and cleanup; this helper never targets a production database.
ob_start();require __DIR__.'/audit-driver.php';$base=ob_get_clean();
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease as W;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
if(($payload['action']??'')==='fixture'){
 $f=json_decode($base,true);
 foreach(['ceo','unit'] as $name){$password='Fixture'.bin2hex(random_bytes(8));$uid=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'آزمایش '.$name,'status'=>'active','password_hash'=>password_hash($password,PASSWORD_DEFAULT),'tour'=>'done']);$f['users'][$name]=['id'=>$uid,'pid'=>pid('users',$uid),'password'=>$password,'mobile'=>DB::value('SELECT mobile FROM users WHERE id=?',[$uid]),'token'=>KarlixLaravel\Shared\Persistence\Repositories\TokenModel::create($uid,'Lifecycle fixture',null)['token']];}
 foreach(['A','B'] as $key){$p=KarlixLaravel\Shared\Core\Pid::id('projects',$f['projects'][$key]);foreach(['ceo'=>'admin','unit'=>'unit_manager','staff'=>'supervisor'] as $name=>$role){[$t,$pr,$b,$all]=Access::rolePackage($role);$fields=['permissions'=>json_encode($pr),'task_permissions'=>json_encode($t),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"'];if($name==='staff')DB::update('project_members',$fields,'project_id=? AND user_id=?',[$p,$f['users'][$name]['id']]);else DB::insert('project_members',$fields+['project_id'=>$p,'user_id'=>$f['users'][$name]['id']]);}
  Access::forgetProjectRoles();$draft=RoleWorkflow::defaults();$draft['permissions']=RoleWorkflow::defaultPermissions();
  if($key==='B'){$draft['start']='plan';$draft['statuses']=array_map(fn($id)=>['id'=>$id,'label'=>['plan'=>'برنامه‌ریزی','supervisor_wait'=>'در انتظار تأیید سرپرست','doing'=>'در حال انجام','final_check'=>'بررسی نهایی','done'=>'انجام‌شده','cancelled'=>'کنسل‌شده'][$id],'enabled'=>true],['plan','supervisor_wait','doing','final_check','done','cancelled']);$draft['transitions']=[];foreach([['plan','supervisor_wait',['expert']],['supervisor_wait','doing',['supervisor']],['doing','final_check',['expert','supervisor']],['final_check','done',['supervisor']],['doing','cancelled',['supervisor']],['cancelled','plan',['supervisor']],['done','doing',['supervisor']]] as [$from,$to,$roles])$draft['transitions'][]=['from'=>$from,'to'=>$to,'roles'=>$roles];$draft['permissions']['unit_manager']=['view'=>'visible'];$draft['statuses'][0]['exit_roles']=['expert'];}
  $current=W::publication($p);W::publish($p,$f['users'][$key==='A'?'actor':'owner']['id'],$current['revision'],$draft,false,$key==='B'?['planning'=>'plan','todo'=>'plan','backlog'=>'plan']:[]);
  if($key==='B'){$config=json_decode(DB::value('SELECT workflow_config FROM projects WHERE id=?',[$p]),true);$config['role_workflow']['owner_pid']=$f['users']['unit']['pid'];DB::update('projects',['workflow_config'=>json_encode($config)],'id=?',[$p]);}
 }
 foreach($f['users'] as $testUser) DB::update('users',['task_quota_tier'=>'special'],'id=?',[$testUser['id']]);
 $foreign=DB::insert('projects',['user_id'=>$f['users']['outsider']['id'],'title'=>'پروژهٔ مرز دسترسی']);[$t,$pr,$b,$all]=Access::rolePackage('member');DB::insert('project_members',['project_id'=>$foreign,'user_id'=>$f['users']['ceo']['id'],'task_permissions'=>json_encode($t),'permissions'=>json_encode($pr),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"']);$task=DB::insert('tasks',['user_id'=>$f['users']['outsider']['id'],'project_id'=>$foreign,'title'=>'تسک غیرمدیریتی','board_status'=>'todo']);$f['foreign']=['project'=>pid('projects',$foreign),'task'=>pid('tasks',$task)];echo json_encode($f);
}elseif(($payload['action']??'')==='revoke_fixture_member'){
 $project=DB::one('SELECT id,title FROM projects WHERE pid=?',[$payload['project']]);$user=DB::one('SELECT id,first_name FROM users WHERE pid=?',[$payload['user']]);
 if(!$project||!$user||!str_starts_with($project['title'],'پروژهٔ ممیزی')||!str_starts_with($user['first_name'],'ممیزی '))throw new RuntimeException('Not a synthetic fixture');
 DB::run('DELETE FROM project_members WHERE project_id=? AND user_id=?',[$project['id'],$user['id']]);echo '{}';
}elseif(($payload['action']??'')==='inspect'){
 $task=DB::one('SELECT id,pid,user_id,assignee_id,project_id,board_status,is_completed,completed_at,workflow_state FROM tasks WHERE pid=?',[$payload['task']]);if($task){$task['events']=DB::all('SELECT type,data,user_id FROM task_events WHERE task_id=? ORDER BY id',[$task['id']]);$task['project_tasks']=(int)DB::value('SELECT COUNT(*) FROM tasks WHERE project_id=?',[$task['project_id']]);}echo json_encode($task);
}else echo $base;
