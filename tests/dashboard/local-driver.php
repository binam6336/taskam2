<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';
require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
if (!str_ends_with((string)env('DB_NAME'),'_test')) exit(1);
$f=json_decode($argv[1]??'{}',true);$p=KarlixLaravel\Shared\Core\Pid::id('projects',$f['project']);$u=$f['users']['creator']['id'];$member=$f['users']['member']['id'];
DB::run('UPDATE tasks SET user_id=?,assignee_id=? WHERE project_id=?',[$u,$u,$p]);
$days=[0,0,0,0,-3,-1,-2,-4,-5,1,2,3,4,7,0,0,0,0,0,0,0,0,0];
foreach($days as $i=>$day){$date=(new DateTimeImmutable('today'))->modify(($day>=0?'+':'').$day.' days')->format('Y-m-d');
 $id=DB::insert('tasks',['user_id'=>$u,'assignee_id'=>$u,'project_id'=>$p,'title'=>['بررسی نسخهٔ نهایی محصول','پیگیری بازخوردهای تیم طراحی','آماده‌سازی گزارش پیشرفت پروژه برای ارائه به اعضای تیم'][$i%3].' • '.($i+1),'description'=>'شرح آزمایشی برای سنجش خوانایی و باز شدن جزئیات؛ دادهٔ واقعی کاربران نیست.','priority'=>['high','medium','low'][$i%3],'due_date'=>$date,'due_time'=>$i%2?'17:30:00':'09:00:00','board_status'=>'todo']);
 DB::insert('task_notes',['task_id'=>$id,'user_id'=>$u,'note'=>'گزارش نمونهٔ پیشرفت کار']);
}
for($i=0;$i<2;$i++)DB::insert('tasks',['user_id'=>$member,'assignee_id'=>$member,'project_id'=>$p,'title'=>'کنترل کیفیت تحویل تیم '.($i+1),'board_status'=>'review','delivered_at'=>date('Y-m-d H:i:s',time()-7200),'delivered_by'=>$member]);
echo '{}';
