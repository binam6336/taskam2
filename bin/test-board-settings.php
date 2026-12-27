<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig as B;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
function boardCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
$input=B::BUILTIN;$input['columns']=array_reverse($input['columns']);$input['start']='done';foreach($input['columns'] as &$c)if($c['key']==='done'){$c['label']='پایان';$c['tone']='teal';$c['icon']='fa-flag';$c['desc']='تغییر ماهیت جعلی';}unset($c);$n=B::normalize($input);$done=end($n['columns']);
boardCheck($done['key']==='done'&&$n['start']!=='done','انجام‌شده با درخواست دستکاری‌شده هم پایان ثابت است و شروع نمی‌شود');
boardCheck($done['label']==='پایان'&&$done['tone']==='teal'&&$done['icon']==='fa-flag'&&$done['desc']===B::BUILTIN['columns'][4]['desc'],'فقط نام، رنگ و آیکون انجام‌شده تغییر می‌کند');
$old=B::BUILTIN;$old['columns'][3]['label']='بررسی سرپرست';$old['columns'][3]['desc']='انجام شده و منتظر بررسی سرپرست';$normalized=B::normalize($old);
boardCheck($normalized['columns'][3]['label']==='منتظر بررسی'&&!str_contains($normalized['columns'][3]['desc'],'سرپرست'),'عنوان و توضیح پیش‌فرض قدیمی هنگام خواندن سازگار می‌شوند');
$old['columns'][3]['label']='کنترل کیفیت تیم';boardCheck(B::normalize($old)['columns'][3]['label']==='کنترل کیفیت تیم','نام اختصاصی بررسی که مدیر انتخاب کرده حفظ می‌شود');
boardCheck(count(B::ICONS)===44&&count(array_unique(B::ICONS))===44&&count(B::TONES)===18,'۴۴ آیکون یکتا و ۱۸ رنگ قابل ذخیره‌اند');
boardCheck(count(B::ICON_LABELS)===44&&!array_diff(B::ICONS,array_keys(B::ICON_LABELS)),'همهٔ نمادها نام فارسی دارند');
$oldConfig=B::BUILTIN;array_unshift($oldConfig['columns'],['key'=>'rework','label'=>'بازبینی مسئول']);
boardCheck(!in_array('rework',array_column(B::normalize($oldConfig)['columns'],'key'),true),'ستون قدیمی بازبینی مسئول از تنظیمات خوانده‌شده حذف می‌شود');
boardCheck(array_column(B::normalize(['columns'=>[]])['columns'],'key')===['backlog','review','done'],'بورد خالی یک ستون کاری پیش از بررسی و تکمیل دارد');
$palette=B::BUILTIN;$palette['columns'][0]['icon']='fa-bullseye';$palette['columns'][0]['tone']='emerald';
boardCheck(B::normalize($palette)['columns'][0]['tone']==='emerald'&&B::normalize($palette)['columns'][0]['icon']==='fa-bullseye','رنگ و آیکون جدید پس از normalize حفظ می‌شوند');
DB::pdo()->beginTransaction();try{
 $u=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'آزمون بورد','password_hash'=>'fixture','status'=>'active']);$p=DB::insert('projects',['user_id'=>$u,'title'=>'قفل انجام‌شده']);
 $t=DB::insert('tasks',['user_id'=>$u,'assignee_id'=>$u,'project_id'=>$p,'title'=>'کار تمام‌شده','board_status'=>'done','is_completed'=>1]);
 $oldTask=DB::insert('tasks',['user_id'=>$u,'assignee_id'=>$u,'project_id'=>$p,'title'=>'کار برگشتی قدیمی','board_status'=>'rework','blocked_reason'=>'علت قدیمی','rework_count'=>1]);
 boardCheck(\KarlixLaravel\Shared\Domain\Boards\Services\BoardService::statusOf(['project_id'=>$p,'board_status'=>'rework','is_completed'=>0])===B::start($p)&&B::counts($p)[B::start($p)]===1,'تسک قدیمی بازبینی در ستون شروع نمایش و شمارش می‌شود');
 $cfg=B::BUILTIN;$cfg['columns']=array_values(array_filter($cfg['columns'],static fn($c)=>$c['key']!=='done'));$r=B::saveProject($p,$u,$cfg);
 $after=B::project($p);$working=array_values(array_filter($after['columns'],static fn($c)=>$c['key']!=='cancelled'));boardCheck($r[0]&&end($working)['key']==='done','حذف انجام‌شده از payload باعث حذف ستون ثابت نمی‌شود');
 $row=DB::one('SELECT board_status,is_completed FROM tasks WHERE id=?',[$t]);boardCheck($row['board_status']==='done'&&(int)$row['is_completed']===1,'تسک تکمیل‌شده با تغییر تنظیمات یا درخواست حذف ستون دست‌نخورده می‌ماند');
 $cfg=B::BUILTIN;$col=array_pop($cfg['columns']);array_unshift($cfg['columns'],$col);$r=B::saveProject($p,$u,$cfg);boardCheck($r[0]&&array_key_last(array_diff_key(B::statuses($p),['cancelled'=>true]))==='done','ذخیرهٔ بورد نیز انجام‌شده را در انتها نگه می‌دارد');
 $cfg=B::project($p);$oldStart=$cfg['start'];$cfg['columns']=array_values(array_filter($cfg['columns'],static fn($c)=>$c['key']!==$oldStart));$cfg['start']='todo';$r=B::saveProject($p,$u,$cfg,[$oldStart=>'todo']);
 boardCheck($r[0]&&DB::value('SELECT board_status FROM tasks WHERE id=?',[$oldTask])==='todo','حذف ستون شروع، تسک برگشتی قدیمی را نیز به مقصد انتخابی منتقل می‌کند');
}finally{DB::pdo()->rollBack();B::flush();}
