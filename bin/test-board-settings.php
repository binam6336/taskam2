<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Database\DB;
use KarlixLaravel\Services\BoardConfig as B;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
function boardCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
$input=B::BUILTIN;$input['columns']=array_reverse($input['columns']);$input['start']='done';foreach($input['columns'] as &$c)if($c['key']==='done'){$c['label']='پایان';$c['tone']='teal';$c['icon']='fa-flag';$c['desc']='تغییر ماهیت جعلی';}unset($c);$n=B::normalize($input);$done=end($n['columns']);
boardCheck($done['key']==='done'&&$n['start']!=='done','انجام‌شده با درخواست دستکاری‌شده هم پایان ثابت است و شروع نمی‌شود');
boardCheck($done['label']==='پایان'&&$done['tone']==='teal'&&$done['icon']==='fa-flag'&&$done['desc']===B::BUILTIN['columns'][5]['desc'],'فقط نام، رنگ و آیکون انجام‌شده تغییر می‌کند');
$old=B::BUILTIN;$old['columns'][4]['label']='بررسی سرپرست';$old['columns'][4]['desc']='انجام شده و منتظر بررسی سرپرست';$normalized=B::normalize($old);
boardCheck($normalized['columns'][4]['label']==='منتظر بررسی'&&!str_contains($normalized['columns'][4]['desc'],'سرپرست'),'عنوان و توضیح پیش‌فرض قدیمی هنگام خواندن سازگار می‌شوند');
$old['columns'][4]['label']='کنترل کیفیت تیم';boardCheck(B::normalize($old)['columns'][4]['label']==='کنترل کیفیت تیم','نام اختصاصی بررسی که مدیر انتخاب کرده حفظ می‌شود');
DB::pdo()->beginTransaction();try{
 $u=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'آزمون بورد','password_hash'=>'fixture','status'=>'active']);$p=DB::insert('projects',['user_id'=>$u,'title'=>'قفل انجام‌شده']);
 $t=DB::insert('tasks',['user_id'=>$u,'assignee_id'=>$u,'project_id'=>$p,'title'=>'کار تمام‌شده','board_status'=>'done','is_completed'=>1]);
 $cfg=B::BUILTIN;$cfg['columns']=array_values(array_filter($cfg['columns'],static fn($c)=>$c['key']!=='done'));$r=B::saveProject($p,$u,$cfg);
 $after=B::project($p);boardCheck($r[0]&&end($after['columns'])['key']==='done','حذف انجام‌شده از payload باعث حذف ستون ثابت نمی‌شود');
 $row=DB::one('SELECT board_status,is_completed FROM tasks WHERE id=?',[$t]);boardCheck($row['board_status']==='done'&&(int)$row['is_completed']===1,'تسک تکمیل‌شده با تغییر تنظیمات یا درخواست حذف ستون دست‌نخورده می‌ماند');
 $cfg=B::BUILTIN;$col=array_pop($cfg['columns']);array_unshift($cfg['columns'],$col);$r=B::saveProject($p,$u,$cfg);boardCheck($r[0]&&array_key_last(B::statuses($p))==='done','ذخیرهٔ بورد نیز انجام‌شده را در انتها نگه می‌دارد');
}finally{DB::pdo()->rollBack();B::flush();}
