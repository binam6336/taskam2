<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
require BASE_PATH . '/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow as W;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService as B;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService as T;
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
function wfCheck(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); echo "PASS $label\n"; }
DB::pdo()->beginTransaction();
try {
    $u = [];
    foreach (['creator','member','supervisor','unit_manager','admin','outsider'] as $name) $u[$name] = DB::insert('users', ['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>$name,'password_hash'=>'fixture','status'=>'active']);
    $p = DB::insert('projects', ['user_id'=>$u['creator'],'title'=>'فرآیند آزمایشی']);
    foreach (['member','supervisor','unit_manager','admin'] as $role) {
        [$task,$project,$board,$all] = Access::rolePackage($role);
        DB::insert('project_members',['project_id'=>$p,'user_id'=>$u[$role],'permissions'=>json_encode($project),'task_permissions'=>json_encode($task),'board_permissions'=>json_encode($board),'board_view_users'=>json_encode($all?'all':[])]);
    }
    $new = static fn() => DB::insert('tasks',['user_id'=>$u['member'],'assignee_id'=>$u['member'],'project_id'=>$p,'title'=>'تسک فرآیند','board_status'=>'todo']);
    $simple = array_fill_keys(array_keys(W::TARGETS),'done');
    $full = ['member'=>'supervisor','supervisor'=>'unit_manager','unit_manager'=>'admin','admin'=>'done'];
    wfCheck(!W::save($p,$u['member'],$simple,'')['ok'] && !W::save($p,$u['supervisor'],$simple,'')['ok'], 'عضو و سرپرست نمی‌توانند فرآیند را ویرایش کنند');
    wfCheck(!W::valid(['member'=>'supervisor','supervisor'=>'member','unit_manager'=>'done','admin'=>'done']) && !W::valid(['member'=>'supervisor']) && !W::valid(['member'=>'supervisor','supervisor'=>[],'unit_manager'=>'done','admin'=>'done']), 'مسیر حلقه‌ای، نامعتبر و بدون پایان رد می‌شود');
    $old = $new(); DB::run("UPDATE tasks SET board_status='review' WHERE id=?",[$old]);
    wfCheck(W::save($p,$u['creator'],$simple,'')['ok'],'سازنده فرآیند مستقیم را ذخیره می‌کند');
    $id = $new(); $r = T::toggle($u['member'],$id);
    wfCheck($r['ok'] && $r['data']['is_completed'] && TaskModel::raw($id)['is_completed']==1,'انجام شدِ عضو با مسیر مستقیم واقعاً تکمیل می‌کند');
    wfCheck(B::undoDone($u['member'],$id)['ok'] && TaskModel::raw($id)['board_status']==='todo','عضو می‌تواند تکمیل مستقیم خودش را در مهلت مجاز بازگرداند');
    T::toggle($u['member'],$id);
    wfCheck(B::setStatus($u['creator'],$id,'rework','اصلاح نهایی لازم است')['ok'] && TaskModel::raw($id)['board_status']===\KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::start($p),'برگشت تسک تکمیل‌شده با مجوز قبلی و دلیل همچنان کار می‌کند');
    wfCheck(!W::handles(TaskModel::raw($old)) && B::setStatus($u['supervisor'],$old,'done')['ok'],'صف بررسی قدیمی پس از فعال‌سازی همان رفتار قبلی را دارد');
    $revision = W::config($p)['revision'];
    wfCheck(!W::save($p,$u['creator'],$full,'')['ok'],'ذخیره با نسخه کهنه رد می‌شود');
    wfCheck(W::save($p,$u['unit_manager'],$full,$revision)['ok'],'مدیر پروژه می‌تواند مسیر چندمرحله‌ای بسازد');
    $id = $new(); wfCheck(T::toggle($u['member'],$id)['ok'] && W::state(TaskModel::raw($id))['stage']==='supervisor','تحویل عضو وارد صندوق سرپرست می‌شود');
    wfCheck(in_array($id,array_column(B::reviewQueue($u['supervisor']),'id')) && in_array($id,array_column(B::reviewQueue($u['admin']),'id')),'صندوق نقش مرحله خودش و صندوق مدیرعامل تمام بررسی‌های مجاز را نشان می‌دهد');
    wfCheck(!B::setStatus($u['unit_manager'],$id,'done')['ok'] && !B::setStatus($u['member'],$id,'done')['ok'],'مدیر واحد و عضو نمی‌توانند مرحله سرپرست را دور بزنند');
    wfCheck(!B::setStatus($u['supervisor'],$id,'rework')['ok'],'برگشت بدون دلیل رد می‌شود');
    wfCheck(!B::setStatus($u['supervisor'],$id,'rework','علت',[],'review')['ok'] && !B::setStatus($u['supervisor'],$id,'rework','علت',[],'c_foreign')['ok'],'مقصد بررسی، تکمیل یا ستون ناموجود برای برگشت پذیرفته نیست');
    wfCheck(!B::setStatus($u['member'],$id,'rework','علت',[],'todo')['ok'] && !B::setStatus($u['unit_manager'],$id,'rework','علت',[],'todo')['ok'],'فقط بررسی‌کنندهٔ همین مرحله می‌تواند کار را برگرداند');
    wfCheck(B::setStatus($u['supervisor'],$id,'rework','پیوست کامل شود',['incomplete'],'in_progress')['ok'] && TaskModel::raw($id)['board_status']==='in_progress','برگشت با دلیل به ستون انتخابی کانبان ثبت می‌شود');
    $returned=TaskModel::raw($id);
    wfCheck($returned['workflow_state']===null && (int)$returned['rework_count']===1 && $returned['blocked_reason']==='پیوست کامل شود' && $returned['rework_category']==='incomplete','برگشت مرحلهٔ جدا ندارد؛ علت، دسته و KPI حفظ می‌شوند');
    wfCheck(!in_array($id,array_column(B::reviewQueue($u['supervisor']),'id')) && !B::setStatus($u['supervisor'],$id,'done')['ok'],'تسک برگشتی از صندوق بررسی خارج است و تأیید کهنه رد می‌شود');

    wfCheck(T::toggle($u['member'],$id)['ok'] && W::state(TaskModel::raw($id))['stage']==='supervisor','اصلاح و تحویل دوباره به ابتدای مسیر ثبت‌شده برمی‌گردد');
    wfCheck(W::save($p,$u['admin'],$simple,W::config($p)['revision'])['ok'],'مدیر کل همان پروژه تنظیم تازه را ذخیره می‌کند');
    wfCheck(W::state(TaskModel::raw($id))['routes']===$full && W::state(TaskModel::raw($id))['stage']==='supervisor','تغییر تنظیم، مرحله و مسیر تسک منتظر را تغییر نمی‌دهد');
    DB::run('UPDATE tasks SET delivered_at=DATE_SUB(NOW(), INTERVAL 1 DAY), due_date=DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id=?',[$id]);
    $r = B::setStatus($u['supervisor'],$id,'done');
    wfCheck($r['ok'] && !$r['data']['is_completed'] && W::state(TaskModel::raw($id))['stage']==='unit_manager','تأیید سرپرست به مدیر پروژه می‌رود و هنوز تکمیل نمی‌شود');
    $row=array_values(array_filter(B::reviewQueue($u['unit_manager']),static fn($row)=>(int)$row['id']===$id))[0];
    $item=\KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::item($row,time());
    wfCheck($item['due']['state']==='on_time' && $item['wait_seconds']<60 && $item['delivered_ts']<time()-86000,'زمان انتظار مرحله تازه از تأخیر تحویل مسئول مستقل است');
    wfCheck(!B::setStatus($u['supervisor'],$id,'done')['ok'] && !B::withdraw($u['member'],$id)['ok'],'تأیید تکراری و پس‌گرفتن پس از بررسی رد می‌شود');
    wfCheck(B::setStatus($u['unit_manager'],$id,'done')['ok'] && W::state(TaskModel::raw($id))['stage']==='admin','تأیید مدیر پروژه وارد صندوق مدیر کل می‌شود');
    wfCheck(B::setStatus($u['admin'],$id,'done')['ok'] && TaskModel::raw($id)['is_completed']==1,'تأیید مدیر کل تسک را نهایی می‌کند');
    wfCheck((int)DB::value("SELECT COUNT(*) FROM task_events WHERE task_id=? AND (type='workflow' OR (type='board' AND data LIKE '%workflow_override%'))",[$id])===6,'هر شش تحویل، برگشت و تأیید در تاریخچه ثبت شده است');
    wfCheck(B::undoDone($u['admin'],$id)['ok'] && W::state(TaskModel::raw($id))['stage']==='admin' && TaskModel::raw($id)['is_completed']==0,'بازگردانی تأیید نهایی به صندوق همان نقش برمی‌گردد');
    $other = DB::insert('projects',['user_id'=>$u['outsider'],'title'=>'پروژه دوم']); Access::addMemberWithDefaultRole($other,$u['supervisor']);
    wfCheck(!W::canManage($other,$u['supervisor']) && !W::save($p,$u['outsider'],$simple,W::config($p)['revision'])['ok'],'نقش پروژه اول به پروژه دوم یا کاربر بیگانه سرایت نمی‌کند');
    wfCheck(!T::toggle($u['outsider'],$id)['ok'],'بیگانه اجازه اقدام روی تسک ندارد');
    $inboxes = W::inboxes($u['admin'],B::reviewQueue($u['admin']));
    wfCheck(array_sum(array_column($inboxes,'count'))>=1,'صندوق نقش شمارنده واقعی انتظار دارد');
    $recurring = $new(); DB::run('UPDATE tasks SET due_date=CURDATE() WHERE id=?',[$recurring]);
    $series = DB::insert('task_recurrences',['current_task_id'=>$recurring,'enabled'=>1,'kind'=>'daily','anchor_day'=>(int)date('d')]);
    DB::update('tasks',['recurrence_id'=>$series],'id=?',[$recurring]);
    wfCheck(T::toggle($u['member'],$recurring)['ok'] && TaskModel::raw($recurring)['is_completed']==1,'تکمیل مستقیم نوبت تکراری با همان قفل سری کار می‌کند');
    $reopened=\KarlixLaravel\Shared\Domain\Tasks\Services\TaskRecurrence::reopenDue($recurring,date('Y-m-d',strtotime('+1 day')));
    $next=TaskModel::raw($recurring);
    wfCheck($reopened && !$next['is_completed'] && !$next['workflow_state'] && (int)DB::value('SELECT COUNT(*) FROM tasks WHERE recurrence_id=?',[$series])===1,'نوبت بعدی روی همان تسک و با مسیر تازه شروع می‌شود');
    W::save($p,$u['creator'],$full,W::config($p)['revision']);
    $secret=$new(); DB::run('UPDATE tasks SET is_confidential=1 WHERE id=?',[$secret]);
    wfCheck(!T::toggle($u['member'],$secret)['ok'] && TaskModel::raw($secret)['board_status']==='todo' && TaskModel::raw($secret)['workflow_state']===null,'محرمانگی مانع ورود به صندوق بدون بررسی‌کننده مجاز است و اقدام ناقص باقی نمی‌ماند');
} finally { DB::pdo()->rollBack(); }
