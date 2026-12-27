<?php
declare(strict_types=1);

use KarlixLaravel\Shared\Core\HttpException;
use KarlixLaravel\Shared\Domain\Users\Services\OpenTaskQuota;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
require BASE_PATH . '/laravel/bootstrap/app.php';

function quotaCheck(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function quotaDenied(callable $action): bool
{
    try {
        $action();
        return false;
    } catch (HttpException $error) {
        return $error->status === 409 && $error->errorCode === OpenTaskQuota::CODE;
    }
}

DB::pdo()->beginTransaction();
try {
    $owner = DB::insert('users', ['mobile' => '099' . random_int(10000000, 99999999),
        'first_name' => 'آزمون سهمیه', 'status' => 'active', 'password_hash' => 'fixture']);
    $project = DB::insert('projects', ['user_id' => $owner, 'title' => 'سهمیه',
        'workflow_config' => RoleWorkflowRelease::initialConfig()]);
    $member = DB::insert('users', ['mobile' => '099' . random_int(10000000, 99999999),
        'first_name' => 'عضو پروژه', 'status' => 'active', 'password_hash' => 'fixture', 'task_quota_tier' => 'professional']);
    $second = DB::insert('projects', ['user_id' => $owner, 'title' => 'پروژهٔ دوم',
        'workflow_config' => RoleWorkflowRelease::initialConfig()]);
    [$taskPerms, $projectPerms, $boardPerms, $viewAll] = Access::rolePackage('member');
    DB::insert('project_members', ['project_id' => $second, 'user_id' => $member,
        'task_permissions' => json_encode($taskPerms), 'permissions' => json_encode($projectPerms),
        'board_permissions' => json_encode($boardPerms), 'board_view_users' => json_encode($viewAll ? 'all' : [])]);
    $create = static fn() => TaskService::create($member, ['project_id' => $second, 'title' => 'تسک سهمیه']);
    $tasks = [];
    for ($i = 0; $i < 20; $i++) {
        $result = $i < 10 ? TaskService::create($owner, ['project_id' => $project, 'title' => 'تسک پروژهٔ اول']) : $create();
        if (!$result['ok']) throw new RuntimeException($result['message']);
        $tasks[] = (int) $result['data']['id'];
    }
    quotaCheck(quotaDenied($create), 'رد ایجاد به دست عضو حرفه‌ای وقتی سهمیهٔ مالک عادی بین دو پروژه پر شده است');
    quotaCheck(BoardService::move($owner, $tasks[0], 'done')['ok'] && $create()['ok'], 'تکمیل ظرفیت را آزاد می‌کند');
    quotaCheck(quotaDenied(static fn() => TaskService::toggle($owner, $tasks[0], 'planning')), 'بازگشایی انجام‌شده در سقف رد می‌شود');
    quotaCheck(BoardService::move($owner, $tasks[1], 'cancelled')['ok'] && $create()['ok'], 'کنسل ظرفیت را آزاد می‌کند');
    quotaCheck(quotaDenied(static fn() => BoardService::move($owner, $tasks[1], 'planning')), 'بازگشایی کنسل‌شده در کانبان رد می‌شود');
    quotaCheck(BoardService::move($owner, $tasks[2], 'review')['ok'] && quotaDenied($create), 'تسک در حال بررسی همچنان سهمیه می‌گیرد');
    DB::update('users', ['task_quota_tier' => 'special'], 'id=?', [$owner]);
    for ($i = 0; $i < 980; $i++) {
        DB::insert('tasks', ['user_id' => $member, 'project_id' => $project, 'title' => 'آزمون', 'board_status' => 'planning']);
    }
    quotaCheck(quotaDenied($create), 'رد ایجاد در سقف هزار تسک ویژه');
    DB::update('users', ['task_quota_tier' => 'professional'], 'id=?', [$owner]);
    quotaCheck($create()['ok'], 'حساب حرفه‌ای از سقف تعداد معاف است');
} finally {
    DB::pdo()->rollBack();
}
