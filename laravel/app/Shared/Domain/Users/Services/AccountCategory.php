<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\Users\Services;
use KarlixLaravel\Shared\Domain\StorageQuota;

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\HttpException;
use KarlixLaravel\Shared\Core\Request;
use PDO;

final class AccountCategory
{
    public const TIERS = ['normal' => 'عادی', 'special' => 'ویژه', 'professional' => 'حرفه‌ای'];
    public const DESCRIPTION_MAX = 500;
    private const DESCRIPTIONS = [
        'normal' => 'برای مدیریت کارهای روزمره و شروع کار با کارلیکس.',
        'special' => 'برای تیم‌هایی که به کانبان و ظرفیت بیشتری برای مدیریت پروژه‌ها نیاز دارند.',
        'professional' => 'برای مدیریت هم‌زمان پروژه‌ها و تیم‌ها با فضای ذخیره‌سازی و سهمیهٔ بیشتر.',
    ];
    public const DEFAULTS = [
        'normal' => ['board' => false, 'projects' => 1, 'open_tasks' => 20, 'daily' => 1000, 'monthly' => 15000, 'total' => 100000, 'storage' => 200, 'members' => 3, 'colleagues' => 1],
        'special' => ['board' => true, 'projects' => 20, 'open_tasks' => 1000, 'daily' => 80000, 'monthly' => 200000, 'total' => null, 'storage' => 10240, 'members' => null, 'colleagues' => 100],
        'professional' => ['board' => true, 'projects' => null, 'open_tasks' => null, 'daily' => 100000, 'monthly' => 1000000, 'total' => null, 'storage' => 51200, 'members' => null, 'colleagues' => null],
    ];
    public const NUMBERS = [
        'projects' => ['تعداد پروژه', 0, 2147483647],
        'open_tasks' => ['تعداد تسک باز', 0, 2147483647],
        'daily' => ['توکن روزانه', 0, 999999999999],
        'monthly' => ['توکن ماهانه', 0, 999999999999],
        'total' => ['توکن کلی', 0, 999999999999],
        'storage' => ['فضای ذخیره‌سازی (مگابایت)', 0, StorageQuota::MAX_MB],
        'members' => ['تعداد اعضای هر پروژه', 1, 100],
        'colleagues' => ['تعداد همکاران', 0, 2147483647],
    ];
    private const KEY = 'tasks.open_quota.defaults';

    public static function settings(?PDO $pdo = null, bool $lock = false): array
    {
        $pdo ??= DB::pdo();
        $statement = $pdo->prepare('SELECT body FROM content_texts WHERE `key`=?' . ($lock ? ' LOCK IN SHARE MODE' : ''));
        $statement->execute([self::KEY]);
        $stored = json_decode((string) $statement->fetchColumn(), true);
        $settings = self::DEFAULTS;
        foreach (array_keys(self::TIERS) as $tier) {
            $settings[$tier]['description'] = self::DESCRIPTIONS[$tier];
            if (!is_array($stored) || !array_key_exists($tier, $stored)) continue;
            // سازگاری با تنظیم ذخیره‌شده‌ای که فقط سقف تسک باز داشت.
            $row = is_array($stored[$tier]) ? $stored[$tier] : ['open_tasks' => $stored[$tier]];
            if (is_string($row['description'] ?? null)) $settings[$tier]['description'] = $row['description'];
            if (is_bool($row['board'] ?? null)) $settings[$tier]['board'] = $row['board'];
            foreach (self::NUMBERS as $field => [, $min, $max]) {
                if (!array_key_exists($field, $row)) continue;
                $value = $row[$field];
                if ($value === null || (is_int($value) && $value >= $min && $value <= $max)) $settings[$tier][$field] = $value;
            }
        }
        return $settings;
    }

    public static function forUser(int $uid, ?PDO $pdo = null, bool $lock = false): array
    {
        $pdo ??= DB::pdo();
        $statement = $pdo->prepare('SELECT task_quota_tier FROM users WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute([$uid]);
        $tier = (string) $statement->fetchColumn();
        return self::settings($pdo, $lock)[isset(self::TIERS[$tier]) ? $tier : 'normal'];
    }

    public static function allowBoard(int $uid): bool
    {
        static $cache = [];
        return $cache[$uid] ??= self::forUser($uid)['board'];
    }

    public static function checkBoardRequest(Request $request, int $uid): void
    {
        $path = $request->path();
        if ($path === '/board' && in_array($request->method(), ['GET', 'HEAD'], true) && !$request->wantsJson()) return;
        if (preg_match('~^/(?:api/v1/)?board(?:/|$)~', $path) && !self::allowBoard($uid)) {
            throw new HttpException(403, 'دسترسی به کانبان برای دستهٔ کاربری شما فعال نیست.', 'KANBAN_CATEGORY_FORBIDDEN');
        }
    }

    public static function canCreateProject(PDO $pdo, int $owner): bool
    {
        $limit = self::forUser($owner, $pdo, true)['projects'];
        if ($limit === null) return true;
        $statement = $pdo->prepare('SELECT COUNT(*) FROM projects WHERE user_id=? AND is_sample=0 FOR UPDATE');
        $statement->execute([$owner]);
        return (int) $statement->fetchColumn() < $limit;
    }

    public static function memberLimit(array $project, PDO $pdo, bool $lock = false): int
    {
        $limit = self::forUser((int) $project['user_id'], $pdo, $lock)['members'];
        return min((int) $project['max_members'], $limit ?? 100);
    }

    public static function canAddColleague(PDO $pdo, int $uid): bool
    {
        $limit = self::forUser($uid, $pdo, true)['colleagues'];
        if ($limit === null) return true;
        $query = $pdo->prepare('SELECT COUNT(*) FROM colleagues WHERE user_id=? FOR UPDATE');
        $query->execute([$uid]);
        return (int) $query->fetchColumn() < $limit;
    }

    public static function save(array $settings, int $actor): void
    {
        DB::transaction(static function () use ($settings, $actor): void {
            DB::one('SELECT id FROM users WHERE id=? FOR UPDATE', [$actor]);
            DB::run('INSERT INTO content_texts (`key`, body, updated_by) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE body=VALUES(body), updated_by=VALUES(updated_by)',
                [self::KEY, json_encode($settings, JSON_THROW_ON_ERROR), $actor]);
        }, 2);
    }
}
