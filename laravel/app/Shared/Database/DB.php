<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Database;
use KarlixLaravel\Shared\Core\ContentCipher;
use KarlixLaravel\Shared\Core\AdminLog;
use KarlixLaravel\Shared\Core\Pid;

use PDO;
use PDOStatement;

/** لایه‌ی دسترسی به دیتابیس: PDO با prepared statement واقعی و bind نوع‌دار. */
final class DB
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        return \Illuminate\Support\Facades\DB::connection('karlix')->getPdo();
    }

    /** اتصال مستقل برای ثبت فایل: rollback داده‌های فرم نباید مالکیت فایلِ روی دیسک را پاک کند. */
    public static function connection(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            (string) env('DB_HOST', 'localhost'),
            (int) env('DB_PORT', 3306),
            (string) env('DB_NAME', 'taskam')
        );
        $tz = (string) env('DB_TIMEZONE', '+03:30');
        $pdo = new PDO($dsn, (string) env('DB_USER', ''), (string) env('DB_PASS', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . preg_replace('/[^0-9+\-:]/', '', $tz) . "'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        return $pdo;
    }

    private static function stmt(string $sql, array $params): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $i = 1;
        foreach ($params as $v) {
            if (is_bool($v)) {
                $st->bindValue($i++, (int) $v, PDO::PARAM_INT);
            } elseif (is_int($v)) {
                $st->bindValue($i++, $v, PDO::PARAM_INT);
            } elseif ($v === null) {
                $st->bindValue($i++, null, PDO::PARAM_NULL);
            } else {
                $st->bindValue($i++, $v, PDO::PARAM_STR);
            }
        }
        $st->execute();
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return ContentCipher::open(self::stmt($sql, $params)->fetchAll());
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $r = self::stmt($sql, $params)->fetch();
        return $r === false ? null : ContentCipher::open($r);
    }

    public static function value(string $sql, array $params = [])
    {
        $r = self::stmt($sql, $params)->fetchColumn();
        return $r === false ? null : ContentCipher::open($r);
    }

    public static function column(string $sql, array $params = []): array
    {
        return ContentCipher::open(self::stmt($sql, $params)->fetchAll(PDO::FETCH_COLUMN));
    }

    /** اجرای دستور و بازگرداندن تعداد ردیف‌های متأثر. */
    public static function run(string $sql, array $params = []): int
    {
        // داخل پنجره‌ی ورود مدیر به پنل کاربر: هر تغییر با مقدار قبل/بعد در لاگ امنیتی مدیران (AdminLog)
        if (AdminLog::watching() && preg_match('/^\s*(UPDATE|DELETE|INSERT)\b/i', $sql)) {
            return AdminLog::capture($sql, $params, static fn() => self::stmt($sql, $params)->rowCount());
        }
        return self::stmt($sql, $params)->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        // شناسه‌ی عمومی تصادفی برای جدول‌هایی که شناسه‌شان بیرون دیده می‌شود (Pid::TABLES)
        if (!isset($data['pid']) && in_array($table, Pid::TABLES, true)) {
            $data['pid'] = Pid::new();
        }
        $data = ContentCipher::prepare($table, $data);
        $cols = array_keys($data);
        self::assertIdent($table);
        foreach ($cols as $c) {
            self::assertIdent($c);
        }
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::stmt($sql, array_values($data));
        $id = (int) self::pdo()->lastInsertId();
        if (AdminLog::watching()) {
            AdminLog::inserted($table, $id);
        }
        return $id;
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        self::assertIdent($table);
        $data = ContentCipher::prepare($table, $data);
        $set = [];
        foreach (array_keys($data) as $c) {
            self::assertIdent($c);
            $set[] = '`' . $c . '` = ?';
        }
        $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $set) . ' WHERE ' . $where;
        return self::run($sql, array_merge(array_values($data), $whereParams));
    }

    /**
     * اجرای $fn در یک تراکنش. $retries (v7.26، AI-03): تعداد تکرار بعد از بن‌بست (1213) یا انتظار قفل (1205) با تأخیر تصادفی
     * — فقط برای تابع‌هایی که اثر بیرون از دیتابیس ندارند (کل تابع دوباره اجرا می‌شود). در تراکنش تودرتو تکرار نمی‌شود.
     */
    public static function transaction(callable $fn, int $retries = 0)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        // شمارنده و savepointهای Laravel باید با همان PDO مشترک همگام بمانند.
        $connection = \Illuminate\Support\Facades\DB::connection('karlix');
        for ($try = 0; ; $try++) {
            $connection->beginTransaction();
            try {
                $r = $fn();
                $connection->commit();
                return $r;
            } catch (\Throwable $e) {
                $uncommitted = $connection->transactionLevel() > 0;
                // MySQL در deadlock ممکن است خودش PDO را rollback کرده باشد؛ شمارندهٔ Laravel هم پاک شود.
                if ($uncommitted) {
                    $connection->rollBack(0);
                }
                // خطای callback بعد از commit نباید ثبت موفق قبلی را دوباره اجرا کند.
                if ($uncommitted && $try < $retries && self::isLockError($e)) {
                    usleep(random_int(30000, 120000) * ($try + 1));
                    continue;
                }
                throw $e;
            }
        }
    }

    /** خطای بن‌بست (1213) یا پایان زمان انتظار قفل (1205) */
    public static function isLockError(\Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException) {
                $code = (int) ($e->errorInfo[1] ?? 0);
                if ($code === 1213 || $code === 1205 || preg_match('/\b(1213|1205)\b|Deadlock found/i', $e->getMessage())) {
                    return true;
                }
            }
        }
        return false;
    }

    /** رشته‌ی placeholder برای IN (...) */
    public static function in(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '?'));
    }

    /** escape برای LIKE */
    public static function like(string $s): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s) . '%';
    }

    private static function assertIdent(string $s): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $s)) {
            throw new \InvalidArgumentException('Invalid identifier: ' . $s);
        }
    }
}
