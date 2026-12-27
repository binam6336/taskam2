<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Core;
use KarlixLaravel\Shared\Database\DB;

/** محدودسازی نرخ مبتنی بر دیتابیس (مقاوم در برابر پاک‌کردن کوکی/سشن). */
final class Throttle
{
    /** تعداد تلاش‌های ثبت‌شده در پنجره‌ی زمانی. */
    public static function count(string $bucket, string $key, int $windowSeconds): int
    {
        return (int) DB::value(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND `key` = ? AND created_at >= (NOW() - INTERVAL ? SECOND)',
            [$bucket, self::k($key), $windowSeconds]
        );
    }

    public static function hit(string $bucket, string $key): void
    {
        DB::insert('rate_limits', ['bucket' => $bucket, 'key' => self::k($key)]);
        self::prune();
    }

    /**
     * پاک‌سازی قطعی ردیف‌های قدیمی‌تر از یک روز: حداکثر هر ۵ دقیقه یک بار (با فایل پرچم)،
     * به‌جای پاک‌سازی تصادفی که زیر سیل درخواست جدول را بی‌حد بزرگ می‌گذاشت.
     */
    private static function prune(): void
    {
        $flag = STORAGE_PATH . '/cache/rate-prune';
        $last = @filemtime($flag);
        if ($last !== false && time() - $last < 300) {
            return;
        }
        @touch($flag);
        DB::run('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY) LIMIT 50000');
    }

    public static function clear(string $bucket, string $key): void
    {
        DB::run('DELETE FROM rate_limits WHERE bucket = ? AND `key` = ?', [$bucket, self::k($key)]);
    }

    /**
     * ثبت تلاش و بررسی سقف؛ true یعنی مجاز است.
     * اول ثبت، بعد شمارش (شامل همین درخواست): درخواست‌های هم‌زمان نمی‌توانند همه شمارنده‌ی خالی را ببینند و سقف را دور بزنند.
     */
    public static function attempt(string $bucket, string $key, int $max, int $windowSeconds): bool
    {
        // وقتی از قبل به سقف رسیده، ردیف تازه ثبت نمی‌شود (سیل درخواستِ ردشده جدول را بزرگ نکند)
        if (self::count($bucket, $key, $windowSeconds) >= $max) {
            return false;
        }
        self::hit($bucket, $key);
        return self::count($bucket, $key, $windowSeconds) <= $max;
    }

    /** ثانیه تا آزاد شدن یک جا در پنجره (قدیمی‌ترین ثبتِ داخل پنجره خارج شود)؛ حداقل ۱ */
    public static function retryIn(string $bucket, string $key, int $windowSeconds): int
    {
        $s = DB::value('SELECT TIMESTAMPDIFF(SECOND, NOW(), MIN(created_at) + INTERVAL ? SECOND) FROM rate_limits WHERE bucket = ? AND `key` = ? AND created_at >= (NOW() - INTERVAL ? SECOND)',
            [$windowSeconds, $bucket, self::k($key), $windowSeconds]);
        return max(1, min($windowSeconds, (int) $s));
    }

    /** برداشتن آخرین ثبت (مثلاً تلاشی که موفق شد و نباید از سهمیه کم کند) */
    public static function undo(string $bucket, string $key): void
    {
        DB::run('DELETE FROM rate_limits WHERE bucket = ? AND `key` = ? ORDER BY id DESC LIMIT 1', [$bucket, self::k($key)]);
    }

    private static function k(string $key): string
    {
        return hash('sha256', $key);
    }
}
