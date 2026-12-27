<?php
declare(strict_types=1);

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease;
use KarlixLaravel\Shared\Domain\Projects\Services\TaskAnalytics;

if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__) . '/laravel/bootstrap/app.php';
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
require BASE_PATH . '/laravel/bootstrap/app.php';

function assertRelease(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo "PASS $label\n";
}

DB::pdo()->beginTransaction();
try {
    foreach (['owner', 'expert', 'guest', 'supervisor'] as $name) {
        $users[$name] = DB::insert('users', ['mobile' => '099' . random_int(10000000, 99999999), 'first_name' => $name, 'password_hash' => 'fixture', 'status' => 'active']);
    }
    $project = DB::insert('projects', ['user_id' => $users['owner'], 'title' => 'فرآیند آزمایشی']);
    foreach (['expert' => 'member', 'guest' => 'none', 'supervisor' => 'supervisor'] as $name => $role) {
        [$task, $permissions, $board, $all] = Access::rolePackage($role);
        DB::insert('project_members', ['project_id' => $project, 'user_id' => $users[$name],
            'permissions' => json_encode($permissions), 'task_permissions' => json_encode($task),
            'board_permissions' => json_encode($board), 'board_view_users' => json_encode($all ? 'all' : [])]);
    }
    $task = DB::insert('tasks', ['project_id' => $project, 'user_id' => $users['owner'],
        'assignee_id' => $users['expert'], 'title' => 'تسک آزمایشی', 'board_status' => 'backlog']);
    $draft = RoleWorkflow::defaults();
    $draft['statuses'][0]['exit_roles'] = ['expert'];
    $draft['statuses'][1]['entry_roles'] = ['expert', 'ceo'];
    $draft['statuses'][2]['entry_roles'] = ['supervisor'];
    $draft['statuses'][] = ['id' => 'independent', 'label' => 'ستون مستقل', 'independent' => true, 'entry_roles' => ['ceo', 'expert']];
    $draft['permissions'] = [
        'ceo' => ['view' => 'visible'],
        'expert' => ['view' => 'assigned'],
        'supervisor' => ['view' => 'visible'],
        'guest' => ['view' => 'assigned'],
    ];
    $draft['transitions'][] = ['from' => 'cancelled', 'to' => 'todo', 'roles' => ['ceo']];
    try {
        RoleWorkflowRelease::publish($project, $users['expert'], '', $draft, false);
        throw new RuntimeException('کارشناس نباید منتشر کند');
    } catch (DomainException $error) {
        assertRelease($error->getCode() === 403, 'رد انتشار توسط کارشناس');
    }
    $release = RoleWorkflowRelease::publish($project, $users['owner'], '', $draft, false, ['backlog' => 'planning']);
    assertRelease(DB::value('SELECT board_status FROM tasks WHERE id=?', [$task]) === 'planning', 'انتشار همراه نگاشت');
    $visible = DB::one('SELECT * FROM tasks WHERE id=?', [$task]);
    assertRelease(Access::canTask($visible, $users['expert'], 'view') && !Access::canTask($visible, $users['expert'], 'edit_info'), 'مجوز مشاهده مستقل از ویرایش و انتقال است');
    assertRelease(Access::canTask($visible, $users['owner'], 'block'), 'اختیار مدیرعامل با جدول عملیاتی محدود نمی‌شود');
    assertRelease(in_array('independent', Access::boardTargets($visible, $users['expert'], 'planning', ['independent']), true), 'ستون مستقل بدون اتصال مقصد جابه‌جایی از برنامه‌ریزی است');
    assertRelease(in_array('independent', Access::boardTargets($visible, $users['owner'], 'planning', ['independent']), true), 'مدیرعامل محدودیت خروج ندارد؛ حتی ورود مستقیم به وضعیت مستقل');
    assertRelease(!BoardService::move($users['guest'], $task, 'todo')['ok'], 'تسک سایر اعضا برای مهمان قابل انتقال نیست');
    $assignedGuest = DB::insert('tasks', ['project_id' => $project, 'user_id' => $users['owner'],
        'assignee_id' => $users['guest'], 'title' => 'تسک محول‌شده به مهمان', 'board_status' => 'todo']);
    $guestTaskIds = DB::column('SELECT t.id FROM tasks t WHERE t.project_id=? AND ' . TaskModel::confidentialSql($users['guest']), [$project]);
    assertRelease(array_map('intval', $guestTaskIds) === [$assignedGuest], 'فیلتر SQL فقط تسک محول‌شده به مهمان را برمی‌گرداند');
    assertRelease(!BoardService::move($users['expert'], $task, 'done')['ok'], 'پرش کارشناس به تکمیل رد شد');
    assertRelease(!BoardService::move($users['supervisor'], $task, 'todo')['ok'], 'نقش غیرمجاز عادی برای خروج یا ورود رد می‌شود');
    assertRelease(BoardService::move($users['expert'], $task, 'todo')['ok'], 'مسیر مجاز کارشناس اجرا شد');
    $taskState = BoardService::taskState(DB::one('SELECT * FROM tasks WHERE id=?', [$task]), $users['owner']);
    $cancelRule = array_values(array_filter($taskState['targets'], static fn(array $target): bool => $target['key'] === 'cancelled'))[0] ?? null;
    assertRelease($taskState['role_workflow'] && $cancelRule && !$cancelRule['reason_required'] && $taskState['can_override'], 'جزئیات مدیرعامل مقصدها و اختیار عبور از فرآیند را دریافت می‌کند');
    assertRelease(!BoardService::move($users['expert'], $task, 'doing')['ok'], 'مجوز مستقل ورود به وضعیت در سرور اعمال شد');
    assertRelease(BoardService::move($users['expert'], $task, 'doing', expectedFrom: 'planning')['http'] === 409, 'درخواست بورد با مبدأ کهنه رد شد');
    assertRelease(!BoardService::move($users['expert'], $task, 'cancelled')['ok'], 'نقش عادی بدون مجوز نمی‌تواند کنسل کند');
    assertRelease(BoardService::move($users['owner'], $task, 'cancelled', 'علت آزمایشی')['ok'], 'کنسل با دلیل ثبت شد');
    assertRelease((int) DB::value('SELECT is_completed FROM tasks WHERE id=?', [$task]) === 0, 'کنسل به‌عنوان موفقیت ثبت نشد');
    assertRelease(BoardService::move($users['expert'], $task, 'independent')['http'] === 403, 'انتقال کارشناس از کنسل به ستون مستقل رد شد');
    assertRelease(TaskAnalytics::project($project)['summary']['counts']['cancelled'] === 1, 'کنسل در گزارش جدا شمرده می‌شود');
    assertRelease(BoardService::move($users['owner'], $task, 'todo')['ok'], 'بازگشایی فقط با انتقال مجاز');
    $reviewTask = DB::insert('tasks', ['project_id' => $project, 'user_id' => $users['owner'],
        'assignee_id' => $users['expert'], 'title' => 'تسک برای بررسی', 'board_status' => 'doing']);
    assertRelease(BoardService::deliver($users['expert'], $reviewTask)['code']==='TRANSITION_TARGET_REQUIRED', 'در مسیر چندمقصدی تیک مقصدی را حدس نمی‌زند');
    assertRelease(BoardService::move($users['expert'], $reviewTask,'review')['ok'], 'تحویل کارشناس به مقصد صریح از مسیر نقش‌محور');
    assertRelease(!BoardService::move($users['supervisor'], $reviewTask, 'done')['ok'], 'سرپرست دیگری جای درخواست‌دهنده تأیید نمی‌کند');
    assertRelease(BoardService::move($users['owner'], $reviewTask, 'done')['ok'], 'تکمیل به‌وسیلهٔ درخواست‌دهنده');
    assertRelease(BoardService::move($users['expert'], $reviewTask, 'independent')['http'] === 403, 'انتقال کارشناس از تکمیل به ستون مستقل رد شد');
    try {
        RoleWorkflowRelease::publish($project, $users['owner'], '', null, true);
        throw new RuntimeException('نسخهٔ کهنه نباید پذیرفته شود');
    } catch (DomainException $error) {
        assertRelease($error->getCode() === 409, 'نسخهٔ کهنه رد شد');
    }
    $rollback = RoleWorkflowRelease::publish($project, $users['owner'], $release['revision'], null, true);
    assertRelease($rollback['active'] === null && $rollback['previous'] !== null, 'بازگشت به فرآیند قبلی');
    assertRelease((int) DB::value("SELECT COUNT(*) FROM task_events WHERE task_id=? AND type='board'", [$task]) === 4, 'نگاشت و انتقال‌ها در تاریخچه ثبت شدند');
    $latest = RoleWorkflowRelease::publish($project, $users['owner'], $rollback['revision'], $draft, false);
    assertRelease(end($latest['active']['statuses'])['independent'] === true, 'نوع وضعیت در فرآیند فعال ذخیره شد');
    assertRelease(BoardService::move($users['supervisor'], $task, 'independent')['http'] === 403, 'محدودیت نقش ورود به ستون مستقل اعمال شد');
    assertRelease(BoardService::move($users['owner'], $task, 'independent')['ok'] &&
        DB::value('SELECT board_status FROM tasks WHERE id=?', [$task]) === 'independent', 'انتقال از صف به ستون مستقل در سرور ثبت شد');

    $legacy = DB::insert('projects', ['user_id' => $users['owner'], 'title' => 'پروژه قدیمی', 'board_config' => json_encode([
        'start' => 'quality_check', 'columns' => [['key' => 'queue_team', 'label' => 'صف تیم'], ['key' => 'quality_check', 'label' => 'کنترل کیفیت']],
    ], JSON_UNESCAPED_UNICODE)]);
    $orphan = DB::insert('tasks', ['project_id' => $legacy, 'user_id' => $users['owner'],
        'assignee_id' => $users['owner'], 'title' => 'تسک ستون قدیمی', 'board_status' => 'old_import']);
    $draftFromBoard = RoleWorkflow::preview(RoleWorkflowRelease::designerDraft($legacy, null), [])['draft'];
    assertRelease(array_column($draftFromBoard['statuses'], 'id') === BoardConfig::keys($legacy) &&
        $draftFromBoard['start'] === 'quality_check' &&
        $draftFromBoard['statuses'][0]['label'] === 'صف تیم', 'ترتیب، عنوان و وضعیت شروع از کانبان پروژهٔ قدیمی خوانده می‌شود');
    $row = DB::one('SELECT * FROM tasks WHERE id=?', [$orphan]);
    assertRelease(BoardService::statusOf($row) === 'old_import' &&
        in_array('queue_team', Access::boardTargets($row, $users['owner'], 'old_import', BoardConfig::keys($legacy)), true) &&
        (in_array('cancelled', Access::boardTargets($row, $users['owner'], 'old_import', BoardConfig::keys($legacy)), true) === in_array('cancelled',BoardConfig::keys($legacy),true)) &&
        DB::value('SELECT workflow_config FROM projects WHERE id=?', [$legacy]) === null, 'ستون ناشناخته بازیابی شد و قواعد و دادهٔ قدیمی حفظ شدند');
    RoleWorkflowRelease::publish($legacy, $users['owner'], '', $draftFromBoard, false);
    assertRelease(DB::value('SELECT board_status FROM tasks WHERE id=?', [$orphan]) === 'old_import', 'ذخیرهٔ فرآیند ساخته‌شده نیازی به نگاشت تسک قدیمی ندارد');

    $published = DB::insert('projects', ['user_id' => $users['owner'], 'title' => 'فرآیند فعال',
        'workflow_config' => RoleWorkflowRelease::initialConfig()]);
    $missing = DB::insert('tasks', ['project_id' => $published, 'user_id' => $users['owner'],
        'assignee_id' => $users['owner'], 'title' => 'تسک خارج از تعریف', 'board_status' => 'unlisted']);
    $storedGraph = RoleWorkflowRelease::publication($published)['active'];
    $graph = RoleWorkflowRelease::active($published);
    assertRelease(in_array('unlisted', array_column($graph['statuses'], 'id'), true) &&
        !in_array('unlisted', array_column($storedGraph['statuses'], 'id'), true) &&
        BoardConfig::has($published, 'unlisted') &&
        DB::value('SELECT board_status FROM tasks WHERE id=?', [$missing]) === 'unlisted', 'ستون تسک در فرآیند فعال و کانبان با همان شناسه بازیابی شد');
    // A snapshot read before another transaction moved the task must be rechecked under the row lock.
    $raceProject=DB::insert('projects',['user_id'=>$users['owner'],'title'=>'آزمون نسخهٔ وضعیت']);
    RoleWorkflowRelease::publish($raceProject,$users['owner'],'',RoleWorkflow::defaults(),false);
    $raceTask=DB::insert('tasks',['project_id'=>$raceProject,'user_id'=>$users['owner'],'assignee_id'=>$users['owner'],'title'=>'نسخهٔ کهنه','board_status'=>'planning']);
    $snapshot=TaskModel::raw($raceTask);DB::update('tasks',['board_status'=>'todo'],'id=?',[$raceTask]);
    $lockedMove=new ReflectionMethod(BoardService::class,'moveRoleWorkflow');
    $result=$lockedMove->invoke(null,$snapshot,$users['owner'],'doing','','planning');
    assertRelease(!$result['ok']&&$result['code']==='STATUS_CHANGED'&&DB::value('SELECT board_status FROM tasks WHERE id=?',[$raceTask])==='todo','نسخهٔ مبدأ پس از قفل تسک هم بررسی می‌شود؛ درخواست کهنه مرحلهٔ بعد را رد نمی‌کند');
} finally {
    DB::pdo()->rollBack();
}
