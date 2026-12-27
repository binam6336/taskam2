<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\Users\Services;

use KarlixLaravel\Shared\Core\HttpException;
use PDO;

final class OpenTaskQuota
{
    public const TIERS = AccountCategory::TIERS;
    public const CODE = 'OPEN_TASK_QUOTA_REACHED';
    private const CLOSED = ['done', 'cancelled', 'archived'];

    public static function defaults(?PDO $pdo = null, bool $lock = false): array
    {
        return array_map(static fn(array $category): ?int => $category['open_tasks'], AccountCategory::settings($pdo, $lock));
    }

    public static function owner(PDO $pdo, int $creator, int $project = 0): int
    {
        if ($project <= 0) return $creator;
        $query = $pdo->prepare('SELECT user_id FROM projects WHERE id = ?');
        $query->execute([$project]);
        $owner = $query->fetchColumn();
        if ($owner === false) throw new HttpException(404, 'پروژه یافت نشد.', 'PROJECT_NOT_FOUND');
        return (int) $owner;
    }

    public static function isOpen(array $task): bool
    {
        return empty($task['archived_at']) && empty($task['is_completed'])
            && !in_array($task['board_status'] ?? '', self::CLOSED, true);
    }

    public static function isReopening(array $task, string $target): bool
    {
        return !in_array($target, self::CLOSED, true) && !self::isOpen($task);
    }

    public static function lockAccount(PDO $pdo, int $owner): string
    {
        $account = $pdo->prepare('SELECT task_quota_tier FROM users WHERE id = ? FOR UPDATE');
        $account->execute([$owner]);
        return (string) $account->fetchColumn();
    }

    /** پیش از افزایش سهمیه، در همان تراکنشِ ایجاد یا تغییر وضعیت فراخوانی شود. */
    public static function error(PDO $pdo, int $owner): ?string
    {
        if (!$pdo->inTransaction()) {
            throw new \LogicException('Open task quota requires a transaction.');
        }
        $tier = self::lockAccount($pdo, $owner);
        $limit = self::defaults($pdo, true)[isset(self::TIERS[$tier]) ? $tier : 'normal'];
        if ($limit === null) return null;

        $open = self::countForOwners($pdo, [$owner], true)[$owner];
        return $open < $limit ? null
            : 'سقف ' . fa_num($limit) . ' تسک بازِ حساب سهمیه پر است. ابتدا یکی از تسک‌های باز این حساب را تکمیل یا کنسل کنید.';
    }

    /** مصرف حساب‌ها در همهٔ پروژه‌هایشان، به‌همراه تسک‌های قدیمی بدون پروژه. */
    public static function counts(PDO $pdo, array $owners): array
    {
        return self::countForOwners($pdo, $owners, false);
    }

    private static function countForOwners(PDO $pdo, array $owners, bool $lock): array
    {
        if (!$owners) return [];
        $holders = implode(',', array_fill(0, count($owners), '?'));
        $active = ' AND t.is_completed = 0 AND t.archived_at IS NULL AND t.board_status NOT IN (?, ?, ?)';
        $counts = array_fill_keys($owners, 0);
        $sources = [
            ['p.user_id', 'projects p INNER JOIN tasks t ON t.project_id = p.id', ''],
            ['t.user_id', 'tasks t', ' AND t.project_id IS NULL'],
        ];
        foreach ($sources as [$key, $table, $condition]) {
            $select = $lock ? 'COUNT(*)' : "$key, COUNT(*)";
            $suffix = $lock ? ' FOR UPDATE' : " GROUP BY $key";
            $query = $pdo->prepare("SELECT $select FROM $table WHERE $key IN ($holders)"
                . $condition . $active . $suffix);
            $query->execute([...$owners, ...self::CLOSED]);
            if ($lock) $counts[$owners[0]] += (int) $query->fetchColumn();
            else foreach ($query->fetchAll(PDO::FETCH_NUM) as [$owner, $open]) $counts[$owner] += (int) $open;
        }
        return $counts;
    }

    public static function requireSlot(PDO $pdo, int $owner): void
    {
        if (($error = self::error($pdo, $owner)) !== null) {
            throw new HttpException(409, $error, self::CODE);
        }
    }
}
