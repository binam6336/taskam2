<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\AI\Services;

use KarlixLaravel\Shared\Database\DB;

/** مهر دامنهٔ جاری؛ دادهٔ مشتق‌شده بدون مهر معتبر دوباره نمایش یا به مدل ارسال نمی‌شود. */
final class StoredAccess
{
    private static ?\WeakMap $policies = null;

    public static function forget(object $c): void
    {
        if (self::$policies !== null) unset(self::$policies[$c]);
    }

    private static function policy(object $c): string
    {
        self::$policies ??= new \WeakMap();
        if (isset(self::$policies[$c])) return self::$policies[$c];
        $project = DB::one('SELECT user_id, blocked_at, workflow_config FROM projects WHERE id=?', [$c->projectId]);
        $member = DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?', [$c->projectId, $c->uid]);
        return self::$policies[$c] = hash('sha256', json_encode([$c->uid, $c->projectId, $project, $member, array_keys($c->members())], JSON_THROW_ON_ERROR));
    }

    public static function stamp(object $c): string
    {
        $ids = array_keys($c->universe());
        sort($ids, SORT_NUMERIC);
        return hash('sha256', self::policy($c) . json_encode($ids, JSON_THROW_ON_ERROR));
    }

    public static function seal(object $c, array $blocks): array
    {
        return array_merge([['type' => '_scope', 'policy' => self::policy($c), 'ids' => array_keys($c->universe())]], $blocks);
    }

    /** null یعنی میراثی یا خارج از مجوز جاری؛ هرگز با دادهٔ قدیمی جایگزین نمی‌شود. */
    public static function open(object $c, array $blocks): ?array
    {
        $meta = array_shift($blocks);
        if (($meta['type'] ?? '') !== '_scope' || !is_string($meta['policy'] ?? null) || !is_array($meta['ids'] ?? null) || !hash_equals(self::policy($c), $meta['policy']) || array_diff($meta['ids'], array_keys($c->universe()))) return null;
        return $blocks;
    }
}
