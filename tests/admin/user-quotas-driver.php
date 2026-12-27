<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__, 2) . '/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Pid;
use KarlixLaravel\Shared\Files\Uploader;
use KarlixLaravel\Shared\Domain\StorageQuota;
use KarlixLaravel\Shared\Domain\Users\Services\AccountCategory;
use KarlixLaravel\Shared\Domain\AI\Services\Quota;
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
$args = json_decode($argv[1] ?? '{}', true);
if (($args['action'] ?? '') === 'fixture') {
    $users = [];
    foreach (['manager' => ['view_users', 'manage_ai_usage', 'manage_storage'], 'viewer' => ['view_users'], 'ai' => ['view_users', 'manage_ai_usage'], 'storage' => ['view_users', 'manage_storage'], 'target' => []] as $key => $perms) {
        $password = 'Quota-' . bin2hex(random_bytes(6));
        $id = DB::insert('users', ['mobile' => '099' . random_int(10000000, 99999999), 'first_name' => 'آزمون سهمیه ' . $key, 'status' => 'active', 'tour' => 'done',
            'role' => $key === 'target' ? 'user' : 'admin', 'admin_role' => $key === 'target' ? null : 'internal', 'admin_permissions' => json_encode($perms),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'task_quota_tier' => 'special']);
        $users[$key] = ['id' => $id, 'pid' => pid('users', $id), 'mobile' => DB::value('SELECT mobile FROM users WHERE id=?', [$id]), 'password' => $password];
    }
    $uid = $users['target']['id'];
    $project = DB::insert('projects', ['user_id' => $uid, 'title' => 'آزمون سهمیه کاربر']);
    $name = 'quota_admin_' . bin2hex(random_bytes(8)) . '.txt';
    file_put_contents(Uploader::dir('task_attachments') . '/' . $name, 'fixture quota bytes');
    $error = Uploader::account($uid, 'task_attachments', $name, $project);
    if ($error !== null) throw new RuntimeException($error);
    foreach (Quota::periods() as $period) DB::run('INSERT INTO ai_usage_counters (user_id, period, used, reserved) VALUES (?, ?, 37, 0)', [$uid, $period]);
    echo json_encode(['users' => $users, 'project' => $project, 'file' => $name, 'testDatabase' => env('DB_NAME')]);
} elseif (($args['action'] ?? '') === 'state') {
    $uid = Pid::id('users', $args['user']);
    echo json_encode(['limits' => Quota::limits($uid), 'counters' => Quota::counters($uid), 'blocked' => Quota::check($uid, 1), 'storage' => StorageQuota::status((int) $args['project']),
        'custom' => DB::value('SELECT storage_custom FROM users WHERE id=?', [$uid]), 'defaults' => AccountCategory::forUser($uid)]);
} elseif (($args['action'] ?? '') === 'cleanup') {
    foreach ($args['users'] ?? [] as $user) {
        if (str_starts_with((string) DB::value('SELECT first_name FROM users WHERE id=?', [$user['id']]), 'آزمون سهمیه ')) DB::run('DELETE FROM users WHERE id=?', [$user['id']]);
    }
    if (preg_match('/^quota_admin_[a-f0-9]+\.txt$/', $args['file'] ?? '')) @unlink(Uploader::dir('task_attachments') . '/' . $args['file']);
    echo '{}';
}
