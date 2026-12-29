<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
$in=json_decode($argv[1]??'{}',true);
if(($in['action']??'')==='fixture'){
 $users=[];$nonce=bin2hex(random_bytes(6));$pass='Audit'.bin2hex(random_bytes(10)).'!';
 foreach(['actor','owner','staff','target','outsider','restricted'] as $name){$id=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'ممیزی '.$name,'email'=>$name.'-'.$nonce.'@example.invalid','status'=>'active','password_hash'=>password_hash($pass,PASSWORD_DEFAULT),'tour'=>(!empty($in['ux_fresh'])?null:'done'),'task_quota_tier'=>'special']);$users[$name]=['pid'=>pid('users',$id),'id'=>$id,'mobile'=>DB::value('SELECT mobile FROM users WHERE id=?',[$id]),'password'=>$pass,'token'=>KarlixLaravel\Shared\Persistence\Repositories\TokenModel::create($id,'Audit',null)['token']];}
 if(!empty($in['ui_colleagues'])) foreach(['owner','staff','target'] as $name){DB::insert('colleagues',['user_id'=>$users['actor']['id'],'colleague_user_id'=>$users[$name]['id']]);DB::insert('colleagues',['user_id'=>$users[$name]['id'],'colleague_user_id'=>$users['actor']['id']]);}
 $projects=[];
 foreach(['A'=>'actor','B'=>'owner','old'=>'owner','overflow'=>'owner'] as $key=>$name){$p=DB::insert('projects',['user_id'=>$users[$name]['id'],'title'=>'پروژهٔ ممیزی '.$key]);$projects[$key]=pid('projects',$p);
  foreach(['actor'=>'member','staff'=>'unit_manager','target'=>'member','restricted'=>'none'] as $member=>$role){if($member===$name)continue;[$t,$pr,$b,$all]=Access::rolePackage($role);DB::insert('project_members',['project_id'=>$p,'user_id'=>$users[$member]['id'],'task_permissions'=>json_encode($t),'permissions'=>json_encode($pr),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"']);}
  if(in_array($key,['A','B'],true)){$draft=RoleWorkflow::defaults();$draft['permissions']=RoleWorkflow::defaultPermissions();unset($draft['permissions']['unit_manager']['manage_permissions'],$draft['permissions']['unit_manager']['edit_project']);if($key==='B'){$draft['permissions']['expert']['edit_info']='own';$draft['permissions']['expert']['edit_due']='own';unset($draft['permissions']['expert']['reassign']);}if($key==='B')foreach($draft['transitions'] as &$edge)if($edge['from']==='planning'&&$edge['to']==='todo')$edge['roles']=['ceo'];unset($edge);RoleWorkflowRelease::publish($p,$users[$name]['id'],'',$draft,false);}
 }
 $tasks=[];foreach(['A','B','old','overflow'] as $key){$p=KarlixLaravel\Shared\Core\Pid::id('projects',$projects[$key]);$id=DB::insert('tasks',['user_id'=>$users[$key==='A'?'actor':'owner']['id'],'assignee_id'=>$users[$key==='A'?'actor':'target']['id'],'project_id'=>$p,'title'=>'تسک ممیزی '.$key,'description'=>'<img src=x onerror=window.auditXss=true>','board_status'=>in_array($key,['old','overflow'],true)?'todo':'planning']);$tasks[$key]=pid('tasks',$id);}
 DB::insert('tasks',['user_id'=>$users['owner']['id'],'assignee_id'=>$users['target']['id'],'project_id'=>KarlixLaravel\Shared\Core\Pid::id('projects',$projects['old']),'title'=>'وضعیت بازیابی‌شدهٔ قدیمی','board_status'=>'c_historical']);
 $private=DB::insert('tasks',['user_id'=>$users['owner']['id'],'project_id'=>KarlixLaravel\Shared\Core\Pid::id('projects',$projects['B']),'title'=>'محرمانهٔ ممیزی','is_confidential'=>1]);$tasks['private']=pid('tasks',$private);
 $file='audit-'.bin2hex(random_bytes(12)).'.txt';file_put_contents(KarlixLaravel\Shared\Files\Uploader::dir('task_attachments').'/'.$file,'SYNTHETIC AUDIT FILE');DB::insert('task_attachments',['task_id'=>KarlixLaravel\Shared\Core\Pid::id('tasks',$tasks['B']),'user_id'=>$users['owner']['id'],'file_name'=>'audit.txt','file_path'=>$file,'file_size'=>20]);
 if (!empty($in['ui_bugs'])) DB::update('tasks', ['title'=>str_repeat('عنوان بسیار طولانی تسک آزمایشی ', 6), 'due_date'=>date('Y-m-d'), 'board_status'=>'todo'], 'pid=?', [$tasks['A']]);
 if (!empty($in['ui_dashboard'])) {
     $uid = $users['actor']['id'];
     $projectId = KarlixLaravel\Shared\Core\Pid::id('projects', $projects['A']);
     for ($day = 1; $day <= 6; $day++) {
         DB::insert('tasks', [
             'user_id' => $uid, 'assignee_id' => $uid, 'project_id' => $projectId,
             'title' => 'تسک عقب‌افتادهٔ آزمایشی ' . $day,
             'due_date' => date('Y-m-d', strtotime("-$day days")), 'board_status' => 'todo',
         ]);
     }
 }
 $users['actor']['read_token']=KarlixLaravel\Shared\Persistence\Repositories\TokenModel::create($users['actor']['id'],'Audit read',null,'read')['token'];
 echo json_encode(['users'=>$users,'projects'=>$projects,'tasks'=>$tasks,'file'=>$file]);
}elseif(($in['action']??'')==='legacy_workflow_snapshots'){
 $snapshots=[];
 foreach(['A','B','old','overflow'] as $key){
  $source=$in['users'][$key==='A'?'actor':'owner']['pid'];$target=$in['users']['staff']['pid'];
  $state=['routes'=>KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow::DEFAULTS,'revision'=>'abcdef0123456789','stage'=>'supervisor','start_role'=>'member','approved_count'=>0];
  if(in_array($key,['A','old'],true))$state+=['source_user'=>$source,'target_user'=>$target,'graph'=>['nodes'=>[$source=>['role'=>'member','next'=>$target,'x'=>0,'y'=>0],$target=>['role'=>'supervisor','next'=>'done','x'=>0,'y'=>200]]]];
  $raw=json_encode($state,JSON_UNESCAPED_UNICODE);$snapshots[$in['tasks'][$key]]=$raw;
  DB::update('tasks',['workflow_state'=>$raw,'board_status'=>'review'],'pid=?',[$in['tasks'][$key]]);
 }
 $task=DB::one('SELECT * FROM tasks WHERE pid=?',[$in['tasks']['A']]);
 $archived=DB::insert('tasks',['user_id'=>$task['user_id'],'assignee_id'=>$task['assignee_id'],'project_id'=>$task['project_id'],'title'=>'سابقه قدیمی آرشیوشده','workflow_state'=>$task['workflow_state'],'board_status'=>'done','is_completed'=>1,'archived_at'=>'2026-12-01 10:00:00']);
 $snapshots[pid('tasks',$archived)]=$task['workflow_state'];echo json_encode($snapshots);
}elseif(($in['action']??'')==='workflow_snapshots'){
 $out=[];foreach($in['tasks'] as $pid)$out[$pid]=DB::value('SELECT workflow_state FROM tasks WHERE pid=?',[$pid]);echo json_encode($out);
}elseif(($in['action']??'')==='snapshot'){
 $t=DB::one('SELECT title,board_status,is_completed,assignee_id,user_id,project_id FROM tasks WHERE pid=?',[$in['task']]);echo json_encode($t);
}elseif(($in['action']??'')==='columns'){
 $project=KarlixLaravel\Shared\Core\Pid::id('projects',$in['project']);$cfg=BoardConfig::project($project);for($i=0;count($cfg['columns'])<BoardConfig::MAX_COLUMNS;$i++)$cfg['columns'][]=['key'=>'c_audit'.$i,'label'=>'ستون آزمایشی '.$i,'icon'=>'fa-list','tone'=>'info'];BoardConfig::saveProject($project,(int)DB::value('SELECT user_id FROM projects WHERE id=?',[$project]),$cfg);echo '{}';
}elseif(($in['action']??'')==='cleanup'){
 foreach($in['users'] as $user){foreach(DB::column('SELECT a.file_path FROM task_attachments a JOIN tasks t ON t.id=a.task_id JOIN users u ON u.id=t.user_id WHERE u.pid=?',[$user['pid']]) as $name){if(preg_match('/^audit-[a-f0-9]{24}\.txt$/',$name))@unlink(KarlixLaravel\Shared\Files\Uploader::dir('task_attachments').'/'.$name);}}
 foreach($in['users'] as $user)DB::run('DELETE FROM users WHERE pid=?',[$user['pid']]);echo '{}';
}
