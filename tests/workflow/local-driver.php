<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__, 2) . '/laravel/bootstrap/app.php';
require BASE_PATH . '/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow;
if (!str_ends_with((string)env('DB_NAME'),'_test')) exit(1);
$in = json_decode($argv[1] ?? '{}',true);
if (($in['action'] ?? '') === 'fixture') {
    $users=[]; $password='Flow'.bin2hex(random_bytes(8)).'!';
    foreach (['creator'=>'سازندهٔ آزمایشی','member'=>'عضو تیم','supervisor'=>'سرپرست تیم','unit_manager'=>'مدیر پروژه','admin'=>'مدیر کل پروژه','outsider'=>'بیگانه'] as $role=>$name) {
        $mobile='099'.random_int(10000000,99999999);
        $id=DB::insert('users',['mobile'=>$mobile,'first_name'=>$name,'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'status'=>'active','tour'=>'done']);
        $users[$role]=['id'=>$id,'pid'=>pid('users',$id),'mobile'=>$mobile,'password'=>$password];
    }
    $p=DB::insert('projects',['user_id'=>$users['creator']['id'],'title'=>'راه‌اندازی محصول • تیم طراحی','description'=>'پروژهٔ آزمایشی برای نمایش و بررسی فرآیند']);
    foreach (['member','supervisor','unit_manager','admin'] as $role) {
        [$t,$pr,$b,$all]=Access::rolePackage($role);
        DB::insert('project_members',['project_id'=>$p,'user_id'=>$users[$role]['id'],'permissions'=>json_encode($pr),'task_permissions'=>json_encode($t),'board_permissions'=>json_encode($b),'board_view_users'=>json_encode('all')]);
    }
    $tasks=[]; $shares=[];
    foreach (['direct'=>'آماده‌سازی طرح اولیه','multi'=>'بررسی نسخهٔ نهایی محصول','rework'=>'تکمیل مستندات طراحی','concurrent'=>'بررسی هم‌زمان'] as $key=>$title) {
        $id=DB::insert('tasks',['user_id'=>$users['member']['id'],'assignee_id'=>$users['member']['id'],'project_id'=>$p,'title'=>$title,'description'=>'تسک نمونه برای آزمون مسیر تأیید پروژه.','board_status'=>'todo','due_date'=>date('Y-m-d')]);
        $tasks[$key]=pid('tasks',$id); $shares[$key]=\KarlixLaravel\Shared\Persistence\Repositories\TaskModel::ensureShareToken($id);
    }
    echo json_encode(['users'=>$users,'project'=>pid('projects',$p),'tasks'=>$tasks,'shares'=>$shares]);
} elseif (($in['action'] ?? '') === 'approve') {
    $id=KarlixLaravel\Shared\Core\Pid::id('tasks',$in['task']); $uid=KarlixLaravel\Shared\Core\Pid::id('users',$in['user']);
    echo json_encode(\KarlixLaravel\Shared\Domain\Boards\Services\BoardService::setStatus($uid,$id,'done'));
} elseif (($in['action'] ?? '') === 'task') {
    $id=KarlixLaravel\Shared\Core\Pid::id('tasks',$in['pid']); $t=DB::one('SELECT is_completed,board_status,workflow_state FROM tasks WHERE id=?',[$id]); $t['workflow_state']=json_decode((string)$t['workflow_state'],true); echo json_encode($t);
} elseif (($in['action'] ?? '') === 'cleanup') {
    foreach (($in['users'] ?? []) as $u) DB::run('DELETE FROM users WHERE pid=?',[$u['pid']]);
    echo '{}';
}
