<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Pid;
if (!str_ends_with((string)env('DB_NAME'),'_test')) exit(1);
$in=json_decode($argv[1]??'{}',true);
$uid=Pid::id('users',(string)($in['user']??''));
if (!$uid || !str_starts_with((string)DB::value('SELECT first_name FROM users WHERE id=?',[$uid]),'ممیزی ')) exit(2);
if (in_array($in['action'] ?? '', ['deactivate','activate'], true)) {
 DB::update('users',['status'=>$in['action']==='deactivate'?'deactivated':'active'],'id=?',[$uid]);echo json_encode(['ok'=>true]);exit;
}
$ids=[];
for($i=0;$i<105;$i++){
 $id=DB::insert('tasks',['user_id'=>$uid,'assignee_id'=>$uid,'title'=>'[API pagination fixture] '.$i,'is_completed'=>$i>=70?1:0,'created_at'=>'2026-01-01 10:00:00']);
 $ids[]=pid('tasks',$id);
}
$id=Pid::id('tasks',$ids[0]);
DB::insert('task_notes',['task_id'=>$id,'user_id'=>$uid,'note'=>'یادداشت آزمایشی صفحه‌بندی']);
echo json_encode(['ids'=>$ids,'note'=>'یادداشت آزمایشی صفحه‌بندی']);
