<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n");exit(1);});
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease as W;
if(PHP_SAPI!=='cli'||!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
$x=json_decode($argv[1],true);$f=$x['fixture'];$actor=$f['users']['actor']['id'];$p=KarlixLaravel\Shared\Core\Pid::id('projects',$f['projects']['B']);$id=KarlixLaravel\Shared\Core\Pid::id('tasks',$f['tasks']['B']);
if($x['action']==='prepare'){
 $draft=RoleWorkflow::defaults();$draft['start']='plan';$draft['statuses']=array_map(fn($id)=>['id'=>$id,'label'=>$id,'enabled'=>true],['plan','done','cancelled']);$draft['transitions']=[['from'=>'plan','to'=>'done','roles'=>['expert'],'reason_required'=>!empty($x['reason'])]];$draft['permissions']=RoleWorkflow::defaultPermissions();$r=W::publication($p);W::publish($p,$f['users']['owner']['id'],$r['revision'],$draft,false,['planning'=>'plan','todo'=>'plan','backlog'=>'plan']);
 DB::update('tasks',['user_id'=>$actor,'assignee_id'=>$actor,'board_status'=>'plan','due_date'=>date('Y-m-d',strtotime('-2 days'))],'id=?',[$id]);
 $future=DB::insert('tasks',['user_id'=>$actor,'assignee_id'=>$actor,'project_id'=>$p,'title'=>'future recurring occurrence','board_status'=>'plan','due_date'=>date('Y-m-d',strtotime('+7 days')),'recurrence_previous_id'=>$id]);$series=DB::insert('task_recurrences',['current_task_id'=>$future,'anchor_day'=>(int)date('j'),'kind'=>'daily']);DB::run('UPDATE tasks SET recurrence_id=? WHERE id IN (?,?)',[$series,$id,$future]);echo json_encode(['future'=>pid('tasks',$future),'series'=>$series]);
}elseif($x['action']==='inspect')echo json_encode(DB::one('SELECT board_status,is_completed FROM tasks WHERE id=?',[$id]));
elseif($x['action']==='cleanup'){DB::run('DELETE FROM task_recurrences WHERE id=? AND current_task_id IN (SELECT id FROM tasks WHERE pid=?)',[$x['series'],$x['future']]);echo '{}';}
