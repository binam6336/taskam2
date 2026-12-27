<?php
declare(strict_types=1);
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease as W;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService as T;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);});
function tickCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
DB::pdo()->beginTransaction();try{
 $users=[];foreach(['owner','expert','outsider']as$name)$users[$name]=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>$name,'password_hash'=>'fixture','status'=>'active']);
 $p=DB::insert('projects',['user_id'=>$users['owner'],'title'=>'tick regression']);[$t,$pr,$b]=Access::rolePackage('member');DB::insert('project_members',['project_id'=>$p,'user_id'=>$users['expert'],'task_permissions'=>json_encode($t),'permissions'=>json_encode($pr),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"']);
 $draft=RoleWorkflow::defaults();$draft['start']='plan';$draft['statuses']=array_map(fn($id)=>['id'=>$id,'label'=>$id,'enabled'=>true],['plan','working','done','cancelled']);$draft['transitions']=[['from'=>'plan','to'=>'working','roles'=>['expert']],['from'=>'working','to'=>'done','roles'=>['expert']]];$draft['permissions']=RoleWorkflow::defaultPermissions();W::publish($p,$users['owner'],'',$draft,false);
 $id=DB::insert('tasks',['user_id'=>$users['expert'],'assignee_id'=>$users['owner'],'project_id'=>$p,'title'=>'overdue task','board_status'=>'plan','due_date'=>date('Y-m-d',strtotime('-3 days'))]);$task=fn()=>DB::one('SELECT * FROM tasks WHERE id=?',[$id]);
 $can=T::effective($task(),$users['expert']);tickCheck($can['tick']&&!$can['tick_select'],'creator can tick overdue task into custom next stage without review');tickCheck(T::toggle($users['expert'],$id)['ok']&&$task()['board_status']==='working','tick follows valid custom stage');tickCheck(T::toggle($users['expert'],$id)['ok']&&(bool)$task()['is_completed'],'next tick completes permitted task');
 tickCheck(!T::effective($task(),$users['outsider'])['tick']&&!T::toggle($users['outsider'],$id)['ok'],'outsider denied');
 DB::update('tasks',['board_status'=>'plan','is_completed'=>0],'id=?',[$id]);$r=W::publication($p);$draft['transitions'][0]['reason_required']=true;W::publish($p,$users['owner'],$r['revision'],$draft,false);$can=T::effective($task(),$users['expert']);tickCheck($can['tick']&&$can['tick_select'],'required reason opens destination UI');tickCheck(!T::toggle($users['expert'],$id)['ok'],'direct request cannot bypass required reason');
 $r=W::publication($p);$draft['transitions'][0]['reason_required']=false;$draft['transitions'][]=['from'=>'plan','to'=>'done','roles'=>['expert']];W::publish($p,$users['owner'],$r['revision'],$draft,false);$can=T::effective($task(),$users['expert']);tickCheck($can['tick']&&$can['tick_select'],'multiple destinations open selection without guessing');
 $can=T::effective($task(),$users['owner']);tickCheck($can['tick']&&!$can['tick_select']&&$can['approve_direct'],'project creator can complete directly');
 DB::update('tasks',['blocked_at'=>date('Y-m-d H:i:s')],'id=?',[$id]);tickCheck(!T::effective($task(),$users['owner'])['tick'],'blocked task remains locked');
}finally{DB::pdo()->rollBack();}
