<?php
declare(strict_types=1);

use KarlixLaravel\Shared\Domain\Users\Services\AccountCategory;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Users\Services\ColleagueService;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
require BASE_PATH . '/laravel/bootstrap/app.php';

function colleagueQuotaCheck(bool $valid, string $label): void
{
    if (!$valid) throw new RuntimeException($label);
    echo "PASS $label\n";
}

DB::pdo()->beginTransaction();
try {
    $users = [];
    foreach (['normal', 'special', 'professional', 'normal'] as $tier) {
        $users[] = DB::insert('users', ['mobile' => '099' . random_int(10000000, 99999999), 'first_name' => 'Quota fixture',
            'status' => 'active', 'password_hash' => 'fixture', 'task_quota_tier' => $tier]);
    }
    [$ordinary, $special, $professional, $other] = $users;
    $first = DB::insert('colleague_requests', ['requester_id' => $ordinary, 'target_id' => $special, 'status' => 'pending']);
    $second = DB::insert('colleague_requests', ['requester_id' => $ordinary, 'target_id' => $professional, 'status' => 'pending']);
    colleagueQuotaCheck(ColleagueService::respond($first, $special, true)[0], 'ordinary account adds its first colleague');
    colleagueQuotaCheck(!ColleagueService::respond($second, $professional, true)[0]
        && DB::value('SELECT status FROM colleague_requests WHERE id=?', [$second]) === 'pending', 'second approval is denied without consuming the request');
    colleagueQuotaCheck(ColleagueService::add($ordinary, $other)[2] === 'quota', 'full account cannot send a new request');
    colleagueQuotaCheck(ColleagueService::add($professional, $ordinary)[2] === 'quota'
        && !(int) DB::value('SELECT COUNT(*) FROM colleagues WHERE user_id=?', [$professional]), 'reciprocal add cannot bypass a full requester');
    $limits = AccountCategory::settings(DB::pdo());
    colleagueQuotaCheck(array_column($limits, 'colleagues') === [1, 100, null], 'all default colleague caps');
    $limits['normal']['colleagues'] = 2;
    DB::insert('content_texts', ['key' => 'tasks.open_quota.defaults', 'body' => json_encode($limits, JSON_THROW_ON_ERROR)]);
    colleagueQuotaCheck(ColleagueService::respond($second, $professional, true)[0]
        && (int) DB::value('SELECT COUNT(*) FROM colleagues WHERE user_id=?', [$ordinary]) === 2, 'new category limit allows the pending approval');
} finally {
    DB::pdo()->rollBack();
}
