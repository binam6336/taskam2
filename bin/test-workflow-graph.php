<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/laravel/bootstrap/app.php';
require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\WorkflowGraph as G;
use KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow as W;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService as T;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService as B;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
if (!str_ends_with((string)env('DB_NAME'),'_test')) exit(1);
function checkGraph(bool $ok,string $msg):void { if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n"; }
function BoardConfigFixture():array { $b=\KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::BUILTIN;$b['columns']=array_values(array_filter($b['columns'],static fn($c)=>in_array($c['key'],['rework','review','done','todo'],true)));$b['start']='todo';return $b; }
DB::pdo()->beginTransaction();
try {
 $ids=[];$pid=[];
 foreach(['creator','member','supervisor','peer','unit_manager','admin','outsider','none'] as $role){$ids[$role]=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>$role,'password_hash'=>'fixture','status'=>'active']);$pid[$role]=pid('users',$ids[$role]);}
 $project=DB::insert('projects',['user_id'=>$ids['creator'],'title'=>'گراف آزمایشی']);
 foreach($ids as $r=>$uid){if(in_array($r,['creator','outsider']))continue;[$t,$p,$b,$all]=Access::rolePackage($r==='peer'?'supervisor':$r);DB::insert('project_members',['project_id'=>$project,'user_id'=>$uid,'permissions'=>json_encode($p),'task_permissions'=>json_encode($t),'board_permissions'=>json_encode($b),'board_view_users'=>json_encode($all?'all':[])]);}
 $editor=G::editor($project,$ids['creator']);$nodes=$editor['graph']['nodes'];
 $nodes[$pid['member']]['next']=$pid['supervisor'];$nodes[$pid['supervisor']]['next']=$pid['unit_manager'];$nodes[$pid['unit_manager']]['next']=$pid['admin'];$nodes[$pid['admin']]['next']='done';$nodes[$pid['peer']]['next']='done';
 $save=static fn($n,$actor=null,$roster=null)=>W::save($project,$actor??$ids['creator'],null,W::config($project)['revision']??'',['nodes'=>$n],$roster??G::roster(G::people($project,$actor??$ids['creator'])));
 checkGraph($save($nodes)['ok'],'گراف کاربران واقعی و نقش بدون دسترسی ذخیره می‌شود');
 checkGraph(G::editor($project,$ids['creator'])['graph']['nodes']===$nodes,'نقش، مقصد و مختصات پس از خواندن دوباره یکسان است');
 $bad=$nodes;$bad[$pid['admin']]['next']=$pid['member'];checkGraph(!$save($bad)['ok'],'حلقهٔ بین کاربران رد می‌شود');
 $bad=$nodes;$bad[$pid['member']]['next']=$pid['none'];checkGraph(!$save($bad)['ok'],'مقصد بدون دسترسی رد می‌شود');
 $bad=$nodes;$bad[$pid['member']]['next']=$pid['outsider'];checkGraph(!$save($bad)['ok'],'مقصد خارج پروژه رد می‌شود');
 $bad=$nodes;$bad[$pid['member']]['next']=null;checkGraph(!$save($bad)['ok'],'مسیر قطع‌شده رد می‌شود');
 $bad=$nodes;$bad[$pid['member']]['role']=[];checkGraph(!G::valid(['nodes'=>$bad]),'نوع داده مخرب بدون خطای داخلی رد می‌شود');
 $bad=$nodes;$bad[$pid['member']]['x']='NaN';checkGraph(!$save($bad)['ok'],'مختصات نامعتبر رد می‌شود');
 checkGraph(!$save($nodes,null,'stale')['ok'],'فهرست قدیمی اعضا رد می‌شود');
 $bad=$nodes;$bad[$pid['creator']]['role']='member';checkGraph(!$save($bad)['ok'],'نقش سازنده قابل تنزل نیست');
 $bad=$nodes;$bad[$pid['member']]['role']='admin';checkGraph(!$save($bad,$ids['unit_manager'])['ok'],'مدیر پروژه نمی‌تواند دسترسی بالاتر از خودش اعطا کند');
 $bad=$nodes;$bad[$pid['member']]['role']='supervisor';checkGraph($save($bad)['ok']&&Access::memberRole(DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?',[$project,$ids['member']]))==='supervisor','تغییر نقش واقعاً بسته دسترسی همان پروژه را تغییر می‌دهد');
 checkGraph($save($nodes)['ok'],'بازگرداندن نقش با همان کنترل دسترسی کار می‌کند');
 $new=static fn()=>DB::insert('tasks',['user_id'=>$ids['member'],'assignee_id'=>$ids['member'],'project_id'=>$project,'title'=>'تسک گراف','board_status'=>'todo']);
 $task=$new();checkGraph(T::toggle($ids['member'],$task)['ok']&&W::state(TaskModel::raw($task))['target_user']===$pid['supervisor'],'تحویل به شخص مقصد وارد صندوق همان کاربر می‌شود');
 checkGraph(W::canReview(TaskModel::raw($task),$ids['supervisor'])&&!W::canReview(TaskModel::raw($task),$ids['peer'])&&!W::canReview(TaskModel::raw($task),$ids['creator']),'هم‌نقش و سازنده نمی‌توانند جای مقصد مشخص تأیید کنند');
 checkGraph(!B::setStatus($ids['peer'],$task,'done')['ok'],'بک‌اند تأیید هم‌نقش اشتباه را رد می‌کند');
 $bad=$nodes;$bad[$pid['supervisor']]['role']='member';$bad[$pid['member']]['next']='done';$bad[$pid['supervisor']]['next']='done';checkGraph(!$save($bad)['ok']&&Access::memberRole(DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?',[$project,$ids['supervisor']]))==='supervisor','تنزل یگانه مقصد صف منتظر رد و تمام نقش‌ها rollback می‌شود');
 checkGraph(!B::setStatus($ids['supervisor'],$task,'rework')['ok'],'برگشت بدون دلیل رد می‌شود');
 checkGraph(B::setStatus($ids['supervisor'],$task,'rework','اصلاح جزئیات')['ok']&&T::toggle($ids['member'],$task)['ok']&&W::state(TaskModel::raw($task))['target_user']===$pid['supervisor'],'اصلاح و تحویل مجدد به ابتدای همان مسیر می‌رود');
 $direct=$nodes;foreach($direct as &$n)if($n['role']!=='none')$n['next']='done';unset($n);checkGraph($save($direct)['ok'],'تغییر مسیر پروژه با حفظ صف ثبت می‌شود');
 checkGraph(B::setStatus($ids['supervisor'],$task,'done')['ok']&&W::state(TaskModel::raw($task))['target_user']===$pid['unit_manager'],'پیکان قدیمی snapshot با تغییر تنظیمات همچنان اجرا می‌شود');
 checkGraph(B::setStatus($ids['unit_manager'],$task,'done')['ok']&&W::state(TaskModel::raw($task))['target_user']===$pid['admin'],'تأیید دوم به مقصد شخصی بعدی می‌رود');
 checkGraph(B::setStatus($ids['admin'],$task,'done')['ok']&&TaskModel::raw($task)['is_completed']==1,'آخرین پیکان تسک را واقعاً تکمیل می‌کند');
 checkGraph(B::undoDone($ids['admin'],$task)['ok']&&W::state(TaskModel::raw($task))['target_user']===$pid['admin'],'بازگردانی تکمیل به همان فرد آخر برمی‌گردد');
 $task2=$new();checkGraph(T::toggle($ids['member'],$task2)['ok']&&TaskModel::raw($task2)['is_completed']==1,'تحویل جدید از مسیر مستقیم جدید استفاده می‌کند');
 checkGraph(B::undoDone($ids['member'],$task2)['ok']&&TaskModel::raw($task2)['board_status']==='todo','برگشت تکمیل مستقیم به مرحله کاری قبلی می‌رود');
 checkGraph((int)DB::value("SELECT COUNT(*) FROM task_events WHERE task_id=? AND (type='workflow' OR (type='board' AND data LIKE '%workflow_override%'))",[$task])>=7,'تمام تحویل، اصلاح، تأیید و بازگردانی تاریخچه دارند');
 $secret=$new();DB::update('tasks',['is_confidential'=>1],'id=?',[$secret]);$save($nodes);checkGraph(!T::toggle($ids['member'],$secret)['ok']&&TaskModel::raw($secret)['workflow_state']===null,'دسترسی محرمانه پیش از تحویل بررسی و تغییر ناقص رد می‌شود');
 checkGraph(!$save($nodes,$ids['outsider'])['ok'],'کاربر بیگانه هیچ مسیر یا نقشی تغییر نمی‌دهد');
 $stale=G::roster(G::people($project,$ids['creator']));DB::update('project_members',['board_view_users'=>json_encode([$ids['member']])],'project_id=? AND user_id=?',[$project,$ids['peer']]);Access::forgetProjectRoles();checkGraph(!$save($nodes,null,$stale)['ok'],'تغییر محدوده مشاهده حتی با همان عنوان نقش، نسخه اعضا را کهنه می‌کند');
 DB::update('project_members',['board_view_users'=>json_encode('all')],'project_id=? AND user_id=?',[$project,$ids['peer']]);Access::forgetProjectRoles();
 $pending=$new();checkGraph(T::toggle($ids['member'],$pending)['ok'],'آماده‌سازی صف برای بررسی مقصدهای آینده');
 $future=$nodes;$future[$pid['unit_manager']]['role']='member';$future[$pid['supervisor']]['next']='done';$future[$pid['unit_manager']]['next']='done';checkGraph(!$save($future)['ok'],'تنزل مقصد آیندهٔ تسک منتظر نیز رد می‌شود');
 $single=DB::insert('projects',['user_id'=>$ids['creator'],'title'=>'پروژه یک نفره']);$singleEditor=G::editor($single,$ids['creator']);checkGraph(count($singleEditor['suggestions'])===1&&$singleEditor['graph']['nodes'][$pid['creator']]['next']==='done','پروژه یک‌نفره تنها پیشنهاد واقعی تکمیل مستقیم دارد');
 $suggest=G::editor($project,$ids['creator']);checkGraph(count($suggest['suggestions'])===3&&count(array_filter($suggest['suggestions'],static fn($p)=>$p['recommended']))===1,'تیم چندنقشی سه پیشنهاد و یک پیشنهاد متناسب با بورد دارد');
 $dense=BoardConfigFixture();DB::update('projects',['board_config'=>json_encode($dense)],'id=?',[$project]);\KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::flush($project);$simpler=G::editor($project,$ids['creator']);checkGraph($simpler['suggestions'][array_search(true,array_column($simpler['suggestions'],'recommended'))]['id']==='team','با ساده‌شدن بورد، پیشنهاد پیش‌فرض واقعاً از چندمرحله‌ای به تیمی تغییر می‌کند');
 $large=[];for($i=0;$i<101;$i++)$large[\KarlixLaravel\Shared\Core\Pid::new()]=['role'=>'member','next'=>'done','x'=>80+($i%3)*300,'y'=>80+intdiv($i,3)*170];checkGraph(G::valid(['nodes'=>$large]),'گراف ۱۰۱ کارت با ظرفیت پروژه و اندازه ستون سازگار است');
 foreach (G::editor($project,$ids['creator'])['suggestions'] as $plan) {
  $arranged=G::arrange($plan['nodes']);checkGraph($arranged===$plan['nodes'],'پیشنهاد '.$plan['id'].' با چیدمان مرتب همسان و پایدار است');
  foreach ($arranged as $id=>$n) { if ($n['next'] && $n['next']!=='done') checkGraph($n['y']+143<$arranged[$n['next']]['y'],'مقصد '.$plan['id'].' پایین‌تر از تحویل‌دهنده است'); }
 }
 $arranged=G::arrange($large);$overlap=false;$all=array_values($arranged);
 for($i=0;$i<count($all);$i++)for($j=$i+1;$j<count($all);$j++)if(abs($all[$i]['x']-$all[$j]['x'])<224&&abs($all[$i]['y']-$all[$j]['y'])<143)$overlap=true;
 checkGraph(!$overlap&&G::valid(['nodes'=>$arranged]),'چیدمان ۱۰۱ کارت بدون هم‌پوشانی و در محدودهٔ مختصات مجاز است');
 checkGraph(array_map(static fn($n)=>[$n['role'],$n['next']],$large)===array_map(static fn($n)=>[$n['role'],$n['next']],$arranged),'مرتب‌کردن، نقش یا مقصد هیچ کاربر را تغییر نمی‌دهد');


} finally {DB::pdo()->rollBack();Access::forgetProjectRoles();}
