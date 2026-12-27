<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardTransitions as R;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService as B;
use KarlixLaravel\Shared\Domain\Workflows\Services\MemberAccess as M;
use KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow as W;
use KarlixLaravel\Shared\Domain\Workflows\Services\WorkflowGraph as G;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService as T;
use KarlixLaravel\Shared\Domain\Projects\Services\ProjectService as P;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
function accessCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
DB::pdo()->beginTransaction();try{
 $u=[];$pid=[];foreach(['creator','member','supervisor','outsider'] as $role){$u[$role]=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>$role,'password_hash'=>'fixture','status'=>'active']);$pid[$role]=pid('users',$u[$role]);}
 $p=DB::insert('projects',['user_id'=>$u['creator'],'title'=>'دسترسی بورد سفارشی']);foreach(['member','supervisor'] as $role){[$t,$pr,$b,$all]=Access::rolePackage($role);DB::insert('project_members',['project_id'=>$p,'user_id'=>$u[$role],'task_permissions'=>json_encode($t),'permissions'=>json_encode($pr),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"']);}
 $fresh=static function(int $actor)use($p){$e=G::editor($p,$actor);foreach($e['people'] as $person)$e['graph']['nodes'][$person['id']]['access']=json_decode(json_encode($person['access']),true);return $e;};
 $save=static function(array $e,int $actor)use($p){return W::save($p,$actor,null,W::config($p)['revision']??'',$e['graph'],$e['roster']);};
 $e=$fresh($u['creator']);foreach($e['graph']['nodes'] as &$n)$n['next']='done';unset($n);
 $a=&$e['graph']['nodes'][$pid['member']]['access'];$a['transitions']=['backlog'=>['todo'],'todo'=>['in_progress'],'in_progress'=>['review']];unset($a);
 $result=$save($e,$u['creator']);accessCheck($result['ok'],'دسترسی‌ها و فرآیند با یک ذخیره ثبت می‌شوند');
 $row=DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?',[$p,$u['member']]);accessCheck(Access::decode($row['board_permissions'],array_keys(Access::BOARD_PERMS))===['change_status']&&R::map($p,$u['member'])!==null&&Access::roleLimit($p,$u['member'])===10,'JSON نسخه جدید مجوز اصلی و سقف پیش‌فرض عضو را حفظ می‌کند');
 $task=DB::insert('tasks',['user_id'=>$u['member'],'assignee_id'=>$u['member'],'project_id'=>$p,'title'=>'تسک محدود','board_status'=>'todo']);
 accessCheck(B::move($u['member'],$task,'in_progress')['ok'],'انتقال انتخاب‌شده مجاز است');accessCheck(!B::move($u['member'],$task,'backlog')['ok']&&TaskModel::raw($task)['board_status']==='in_progress','مقصد انتخاب‌نشده حتی با مجوز کلی change_status رد می‌شود');
 accessCheck(!T::toggle($u['member'],$task)['ok']&&TaskModel::raw($task)['is_completed']==0,'تیک انجام شد نمی‌تواند محدودیت جابه‌جایی را دور بزند');
 $e=$fresh($u['creator']);$e['graph']['nodes'][$pid['member']]['access']['transitions']['in_progress'][]='done';accessCheck($save($e,$u['creator'])['ok']&&T::toggle($u['member'],$task)['ok'],'با مجاز شدن مسیر تکمیل، همان تیک دوباره کار می‌کند');
 accessCheck(P::setBoardPermissions($p,$u['creator'],$u['member'],['change_status'])[0]&&R::raw(DB::value('SELECT board_permissions FROM project_members WHERE project_id=? AND user_id=?',[$p,$u['member']]))!==null,'API قدیمیِ مجوز بورد محدودیت جدید را پاک نمی‌کند');
 $e=$fresh($u['creator']);$before=DB::value('SELECT board_permissions FROM project_members WHERE project_id=? AND user_id=?',[$p,$u['member']]);$e['graph']['nodes'][$pid['member']]['access']['transitions']=['c_foreign'=>['done']];accessCheck(!$save($e,$u['creator'])['ok']&&DB::value('SELECT board_permissions FROM project_members WHERE project_id=? AND user_id=?',[$p,$u['member']])===$before,'ستون ناموجود یا پروژه دیگر رد و همهٔ داده‌ها دست‌نخورده می‌مانند');
 $e=$fresh($u['creator']);$e['graph']['nodes'][$pid['creator']]['access']['board']=[];accessCheck(!$save($e,$u['creator'])['ok'],'مجوز سازنده از payload قابل کاهش نیست');
 $e=$fresh($u['supervisor']);$e['graph']['nodes'][$pid['member']]['access']['task'][]='block';accessCheck(!$save($e,$u['supervisor'])['ok'],'سرپرست نمی‌تواند دسترسی‌ای را که ندارد واگذار کند');
 $e=$fresh($u['creator']);$stale=$e;$cfg=BoardConfig::project($p);$cfg['columns'][]=['key'=>'c_new','label'=>'آزمایش','icon'=>'fa-bug','tone'=>'info'];BoardConfig::saveProject($p,$u['creator'],$cfg);accessCheck(!$save($stale,$u['creator'])['ok'],'ذخیرهٔ فرم کهنه پس از تغییر ستون‌ها رد می‌شود');
 $e=$fresh($u['creator']);$e['graph']['nodes'][$pid['member']]['next']=$pid['supervisor'];$e['graph']['nodes'][$pid['member']]['access']['transitions']=null;accessCheck($save($e,$u['creator'])['ok'],'مسیر بررسی برای آزمون صف آماده است');
 $pending=DB::insert('tasks',['user_id'=>$u['member'],'assignee_id'=>$u['member'],'project_id'=>$p,'title'=>'منتظر سرپرست','board_status'=>'todo']);T::toggle($u['member'],$pending);$snapshot=TaskModel::raw($pending)['workflow_state'];
 $e=$fresh($u['creator']);$e['graph']['nodes'][$pid['supervisor']]['access']['transitions']=[];accessCheck(!$save($e,$u['creator'])['ok']&&TaskModel::raw($pending)['workflow_state']===$snapshot,'محدودیت جدید نمی‌تواند یگانه بررسی‌کنندهٔ صف را از تأیید محروم کند');
 accessCheck(!P::setTaskPermissions($p,$u['creator'],$u['supervisor'],['notes'])[0]&&in_array('complete',Access::projectTaskPerms($p,$u['supervisor']),true),'API قدیمی نیز کاهش مجوزی که صف را یتیم کند رد می‌کند');
 $q=DB::insert('projects',['user_id'=>$u['creator'],'title'=>'فقط دسترسی، بدون فرآیند']);foreach(['member','supervisor'] as $role){[$t,$pr,$b,$all]=Access::rolePackage($role);DB::insert('project_members',['project_id'=>$q,'user_id'=>$u[$role],'task_permissions'=>json_encode($t),'permissions'=>json_encode($pr),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"']);}
 $e=G::editor($q,$u['supervisor']);foreach($e['people'] as $person)$e['graph']['nodes'][$person['id']]['access']=json_decode(json_encode($person['access']),true);$e['graph']['nodes'][$pid['member']]['access']['task'][]='edit_due';$r=W::save($q,$u['supervisor'],null,'',$e['graph'],$e['roster']);accessCheck($r['ok']&&DB::value('SELECT workflow_config FROM projects WHERE id=?',[$q])===null,'سرپرست با مجوز مدیریت دسترسی می‌تواند تنظیم کند؛ فرآیند خاموش خودکار فعال نمی‌شود');
}finally{DB::pdo()->rollBack();Access::forgetProjectRoles();BoardConfig::flush();}
