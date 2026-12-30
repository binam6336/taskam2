<?php
declare(strict_types=1);

// اجرای مستقل روی دیتابیس توسعه؛ همه‌ی داده‌های این آزمون rollback می‌شوند.
require_once dirname(__DIR__, 2) . '/laravel/bootstrap/app.php';

use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Throttle;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskRecurrence;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;

$check = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
};
$dates = [
    ['2032-01-31', 'daily', 0, 31, '2032-01-31', '2032-02-01'],
    ['2032-01-31', 'weekly', 0, 31, '2032-01-31', '2032-02-07'],
    ['2032-01-31', 'custom', 3, 31, '2032-01-31', '2032-02-03'],
    ['2032-01-31', 'monthly', 0, 31, '2032-01-31', '2032-02-29'],
    ['2031-01-31', 'monthly', 0, 31, '2031-01-31', '2031-02-28'],
    ['2032-02-29', 'monthly', 0, 31, '2032-02-29', '2032-03-31'],
    ['2032-12-31', 'monthly', 0, 31, '2032-12-31', '2033-01-31'],
    ['2032-01-31', 'weekly', 0, 31, '2032-02-20', '2032-02-21'],
    ['2032-01-31', 'custom', 4, 31, '2032-02-20', '2032-02-24'],
    ['2032-01-31', 'monthly', 0, 31, '2032-05-15', '2032-05-31'],
    ['2032-02-30', 'monthly', 0, 30, '2032-02-01', null],
    ['2032-01-31', 'custom', 0, 31, '2032-01-31', null],
    ['9999-12-31', 'daily', 0, 31, '9999-12-31', null],
];
foreach ($dates as $i => $case) {
    $expected = array_pop($case);
    $check(TaskRecurrence::nextDate(...$case) === $expected, 'calendar case ' . ($i + 1));
}
foreach ([null, 0, -1, '1.5', 'abc', true, [], '999999999999999999999'] as $bad) {
    $check(is_string(TaskRecurrence::validate(['repeat_enabled' => 1, 'repeat_kind' => 'custom', 'repeat_days' => $bad], null, '2032-01-31')), 'invalid custom interval rejected: ' . json_encode($bad));
}
$check(TaskRecurrence::validate(['repeat_enabled' => 1, 'repeat_kind' => 'custom', 'repeat_days' => '۰۰۰۳'], null, '2032-01-31')['interval_days'] === 3, 'Persian digits and leading zeros normalize correctly');
$check(is_string(TaskRecurrence::validate(['repeat_enabled' => 1], null, null)), 'recurrence requires first date');
$check(is_string(TaskRecurrence::validate(['repeat_enabled' => 1, 'repeat_kind' => 'invalid'], null, '2032-01-31')), 'unknown interval rejected');
$check(TaskRecurrence::validate(['repeat_enabled' => 0], null, null)['enabled'] === 0, 'ordinary undated task remains valid');

$pdo = DB::pdo();
$pdo->beginTransaction();
try {
    $uid = DB::insert('users', ['mobile' => '09' . random_int(100000000, 999999999), 'first_name' => 'Recurring', 'last_name' => 'test', 'password_hash' => Auth::hash(bin2hex(random_bytes(12))), 'status' => 'active']);
    $member = DB::insert('users', ['mobile' => '09' . random_int(100000000, 999999999), 'first_name' => 'Member', 'last_name' => '', 'password_hash' => Auth::hash(bin2hex(random_bytes(12))), 'status' => 'active']);
    $project = DB::insert('projects', ['user_id' => $uid, 'title' => 'Recurring regression']);
    DB::insert('project_members', ['project_id' => $project, 'user_id' => $member, 'permissions' => '[]', 'task_permissions' => '[]']);
    $create = static function (array $in = []) use ($uid, $member, $project): array {
        return TaskService::create($uid, $in + ['title' => 'Recurring regression', 'description' => 'Preserve template', 'project_id' => $project, 'assignee_id' => $member, 'due_date' => '2032-01-31', 'due_time' => '09:45', 'repeat_enabled' => 1, 'repeat_kind' => 'daily']);
    };
    $finish = static function (int $id) use ($uid, $member, $check): void {
        $r = BoardService::deliver($member, $id);
        $check($r['ok'] && !TaskModel::raw($id)['is_completed'], 'delivery is not final completion');
        $check(!TaskRecurrence::reopenDue($id, '2033-01-01'), 'awaiting review never reopens');
        $r = BoardService::move($uid, $id, 'done', '', true);
        $check($r['ok'], 'final approval succeeds');
    };
    foreach (['daily' => '2032-02-01', 'weekly' => '2032-02-07', 'monthly' => '2032-02-29', 'custom' => '2032-02-03'] as $kind => $date) {
        $r = $create(['repeat_kind' => $kind, 'repeat_days' => 3]);
        $check($r['ok'], $kind . ' creation succeeds');
        $id = (int) $r['data']['id'];
        $check($r['data']['due_date'] === '2032-01-31', 'first occurrence keeps chosen date');
        $check(!TaskRecurrence::reopenDue($id, $date), 'open task does not advance across the next date');
        $original = TaskModel::raw($id);
        $finish($id);
        $check(DB::value('SELECT COUNT(*) FROM tasks WHERE recurrence_id = ?', [$original['recurrence_id']]) == 1, 'completion inserts no second task');
        $check(!TaskRecurrence::reopenDue($id, '2032-01-31'), 'completed task stays closed before the next date');
        $check(TaskRecurrence::reopenDue($id, $date), $kind . ' reopens when due');
        $task = TaskModel::raw($id);
        $check($task['pid'] === $original['pid'] && $task['due_date'] === $date && $task['due_time'] === '09:45:00', 'same public identity with the calculated due date and original time');
        $check(!$task['is_completed'] && !$task['completed_at'] && !$task['delivered_at'] && $task['description'] === 'Preserve template', 'new cycle clears completion and delivery while preserving task content');
        $check(DB::value("SELECT COUNT(*) FROM task_events WHERE task_id = ? AND type = 'recurrence_reopened'", [$id]) == 1, 'reopen adds history on the same task');
        $check(!TaskRecurrence::reopenDue($id, $date), 'repeated recovery is idempotent');
        if ($kind === 'monthly') {
            $finish($id);
            $check(TaskRecurrence::reopenDue($id, '2032-03-31') && TaskModel::raw($id)['due_date'] === '2032-03-31', 'monthly anchor survives leap February');
        }
    }
    $id = (int) $create()['data']['id'];
    $check(!TaskService::update($member, $id, ['repeat_kind' => 'weekly'])['ok'], 'unauthorized recurrence edit rejected');
    $check(TaskService::update($uid, $id, ['repeat_kind' => 'custom', 'repeat_days' => 5])['ok'], 'interval can be edited');
    $check(!TaskService::update($uid, $id, ['due_date' => ''])['ok'], 'cannot silently remove date of enabled series');
    $check(!TaskService::update($uid, $id, ['due_date' => '2032-02-30'])['ok'], 'invalid date rejected');
    $finish($id);
    $check(!TaskRecurrence::reopenDue($id, '2032-02-04'), 'edited interval controls the reopening date');
    $check(TaskService::update($uid, $id, ['repeat_enabled' => 0])['ok'] && !TaskRecurrence::reopenDue($id, '2032-02-05'), 'disabled recurrence leaves task closed');
    $check(TaskService::update($uid, $id, ['repeat_enabled' => 1])['ok'] && TaskRecurrence::reopenDue($id, '2032-02-05'), 're-enabled recurrence resumes on the same task');
    $id = (int) $create(['due_date' => '2020-01-01'])['data']['id'];
    $finish($id);
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $check(!TaskRecurrence::reopenDue($id, date('Y-m-d')), 'late completion skips missed dates');
    $check(TaskRecurrence::reopenDue($id, $tomorrow) && TaskModel::raw($id)['due_date'] === $tomorrow, 'late completion resumes on the next scheduled date');
    $id = (int) $create(['repeat_enabled' => 0, 'due_date' => ''])['data']['id'];
    $finish($id);
    $check(!TaskRecurrence::reopenDue($id, '2032-02-01'), 'ordinary completed task stays closed');
    $paused = (int) $create()['data']['id'];
    $finish($paused);
    DB::update('projects', ['blocked_at' => date('Y-m-d H:i:s')], 'id = ?', [$project]);
    $check(!TaskRecurrence::reopenDue($paused, '2032-02-01'), 'blocked project pauses reopening');
    DB::update('projects', ['blocked_at' => null], 'id = ?', [$project]);
    DB::update('users', ['status' => 'deactivated'], 'id = ?', [$uid]);
    $check(!TaskRecurrence::reopenDue($paused, '2032-02-01'), 'inactive owner pauses reopening');
    DB::update('users', ['status' => 'active'], 'id = ?', [$uid]);
    $check(TaskRecurrence::reopenDue($paused, '2032-02-01'), 'reopening resumes after temporary restrictions clear');
    $legacy = TaskModel::create(['user_id' => $uid, 'assignee_id' => $uid, 'title' => 'Personal recurring task', 'due_date' => '2032-01-31']);
    $check(TaskService::update($uid, $legacy, ['repeat_enabled' => 1])['ok'] && TaskService::toggle($uid, $legacy)['ok'], 'personal task supports normal completion');
    $check(TaskRecurrence::reopenDue($legacy, '2032-02-01') && TaskModel::raw($legacy)['due_date'] === '2032-02-01', 'personal task reopens on the same row');

    $scheduled = (int) $create(['due_date' => date('Y-m-d', strtotime('-2 days'))])['data']['id'];
    $check(TaskRecurrence::recover() === 0, 'worker ignores unfinished series even after their due date');
    DB::update('tasks', ['is_completed' => 1, 'completed_at' => date('Y-m-d H:i:s', strtotime('-1 day')), 'board_status' => 'done'], 'id = ?', [$scheduled]);
    $check(TaskRecurrence::recover() === 1 && TaskModel::raw($scheduled)['due_date'] === date('Y-m-d'), 'worker reopens the scheduled task on the current date');
    Throttle::clear('create_task', (string) $uid);
} finally {
    $pdo->rollBack();
}
