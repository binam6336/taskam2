<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\Notifications\Services;

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\ErrorHandler;

/**
 * اعلان‌های Web Push نسخه‌ی PWA (حتی وقتی برنامه بسته است، مثل اپ‌های اندروید).
 *  - پیام‌ها در صف می‌روند و بعد از ارسال پاسخ به کاربر فرستاده می‌شوند تا درخواست کند نشود.
 *  - اشتراک‌های منقضی (۴۰۴/۴۱۰) خودکار حذف می‌شوند.
 *  - اگر migration 007 اجرا نشده باشد، بی‌صدا هیچ کاری نمی‌کند.
 *  - آدرس‌ها نسبی‌اند (بدون / ابتدایی) و service worker آن‌ها را نسبت به scope برنامه کامل می‌کند؛ پس از کران‌جاب هم درست‌اند.
 */
final class Push
{
    private static array $queue = [];
    private static bool $hooked = false;

    public static function enabled(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = !array_filter(self::diagnose(), static fn($r) => !$r[1]);
        }
        return $ok;
    }

    /** همه‌ی پیش‌نیازها (سرور + دیتابیس) با وضعیت هر کدام: [عنوان، برقرار است؟، راه‌حل] */
    public static function diagnose(): array
    {
        static $d = null;
        if ($d !== null) {
            return $d;
        }
        $d = WebPush::requirements();
        try {
            $table = DB::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'push_subscriptions'");
            $hasTable = (int) $table > 0;
        } catch (\Throwable $e) {
            try {
                DB::value('SELECT 1 FROM push_subscriptions LIMIT 1');
                $hasTable = true;
            } catch (\Throwable $e2) {
                $hasTable = false;
            }
        }
        $d['table'] = ['جدول push_subscriptions در دیتابیس', $hasTable, 'php bin/migrate.php را روی سرور اجرا کنید، یا فایل database/migrations/007_push_subscriptions.sql را روی همین دیتابیس اجرا کنید (phpMyAdmin ← SQL).'];
        $dir = STORAGE_PATH;
        $keyOk = is_file($dir . '/vapid.json') || ((string) env('VAPID_PUBLIC_KEY', '') !== '' && (string) env('VAPID_PRIVATE_KEY', '') !== '') || is_writable($dir);
        $d['keys'] = ['ذخیره‌ی کلید VAPID در پوشه‌ی storage', $keyOk, 'به پوشه‌ی storage دسترسی نوشتن (755 یا 775) بدهید، یا VAPID_PUBLIC_KEY و VAPID_PRIVATE_KEY را در .env بگذارید.'];
        return $d;
    }

    /** متن کوتاه علت غیرفعال بودن (برای پیام خطا) */
    public static function reason(): string
    {
        $bad = array_filter(self::diagnose(), static fn($r) => !$r[1]);
        return $bad ? 'اعلان‌های PWA روی سرور فعال نیست: ' . implode('، ', array_map(static fn($r) => $r[0] . ' — ' . $r[2], $bad)) : '';
    }

    // ───── اشتراک‌ها ─────

    /** حداکثر دستگاه‌های اعلان هر کاربر */
    public const MAX_DEVICES = 10;
    /** فقط سرویس‌های شناخته‌شده‌ی Web Push (جلوگیری از SSRF به آدرس‌های داخلی) */
    private const HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com'];
    private const HOST_SUFFIXES = ['.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com'];

    public static function allowedEndpoint(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        if (!is_array($u) || strtolower((string) ($u['scheme'] ?? '')) !== 'https' || isset($u['user']) || isset($u['pass']) || (isset($u['port']) && (int) $u['port'] !== 443)) {
            return false;
        }
        $host = strtolower((string) ($u['host'] ?? ''));
        if (in_array($host, self::HOSTS, true)) {
            return true;
        }
        foreach (self::HOST_SUFFIXES as $sfx) {
            if (str_ends_with($host, $sfx)) {
                return true;
            }
        }
        return false;
    }

    /** اشتراک جدید (نه به‌روزرسانی همان دستگاه) بیش از سقف است؟ */
    public static function atLimit(int $uid, string $endpoint): bool
    {
        if (DB::value('SELECT 1 FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?', [hash('sha256', $endpoint), $uid])) {
            return false;
        }
        return (int) DB::value('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', [$uid]) >= self::MAX_DEVICES;
    }

    /**
     * اشتراکی که مال کاربر دیگری است فقط وقتی به این کاربر منتقل می‌شود که کلیدهای مرورگر (p256dh/auth) هم همان باشد
     * (یعنی واقعاً همان مرورگر است، مثلاً خروج یک کاربر و ورود دیگری)؛ دانستن آدرس endpoint به‌تنهایی کافی نیست.
     */
    public static function canClaim(int $uid, string $endpoint, string $p256dh, string $auth): bool
    {
        $r = DB::one('SELECT user_id, p256dh, auth FROM push_subscriptions WHERE endpoint_hash = ?', [hash('sha256', $endpoint)]);
        return $r === null || (int) $r['user_id'] === $uid || (hash_equals((string) $r['p256dh'], $p256dh) && hash_equals((string) $r['auth'], $auth));
    }

    public static function subscribe(int $uid, string $endpoint, string $p256dh, string $auth, string $ua): void
    {
        DB::run('INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth, user_agent, fail_count) VALUES (?, ?, ?, ?, ?, ?, 0)
                 ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent), fail_count = 0',
            [$uid, $endpoint, hash('sha256', $endpoint), $p256dh, $auth, mb_substr($ua, 0, 250)]);
    }

    public static function unsubscribe(int $uid, string $endpoint): void
    {
        DB::run('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?', [hash('sha256', $endpoint), $uid]);
    }

    public static function count(int $uid): int
    {
        return self::enabled() ? (int) DB::value('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', [$uid]) : 0;
    }

    // ───── ارسال ─────

    /**
     * اعلان برای همه‌ی دستگاه‌های کاربر.
     * @param array{title:string,body?:string,url?:string,tag?:string,kind?:string} $n
     */
    public static function toUser(int $uid, array $n, bool $now = false): void
    {
        if ($uid <= 0 || !\KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::allows($uid,(string)($n['kind']??'system')) || !self::enabled()) {
            return;
        }
        self::$queue[] = [$uid, $n];
        if ($now) {
            self::flush();
            return;
        }
        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    /** مدت توقف تلاش برای میزبانی که پاسخ نداد (ثانیه) */
    public const HOST_DOWN_TTL = 300;
    private static array $down = [];

    private static function hostFile(string $host): string
    {
        return STORAGE_PATH . '/cache/push_down_' . substr(hash('sha256', $host), 0, 16);
    }

    private static function hostDown(string $host): bool
    {
        if (isset(self::$down[$host])) {
            return true;
        }
        $f = self::hostFile($host);
        return is_file($f) && time() - (int) @filemtime($f) < self::HOST_DOWN_TTL;
    }

    private static function markDown(string $host): void
    {
        self::$down[$host] = true;
        @touch(self::hostFile($host));
    }

    /** آیا اعلانی برای ارسال بعد از پاسخ در صف است؟ */
    public static function pending(): bool
    {
        return self::$queue !== [];
    }

    /** ارسال صف؛ ابتدا پاسخ HTTP بسته می‌شود تا کاربر منتظر سرویس push نماند. */
    public static function flush(): void
    {
        if (!self::$queue) {
            return;
        }
        \KarlixLaravel\Shared\Http\Response::finish();      // fastcgi / litespeed / بستن اتصال (v5.13.1)
        $q = self::$queue;
        self::$queue = [];
        foreach ($q as [$uid, $n]) {
            try {
                self::deliver($uid, $n);
            } catch (\Throwable $e) {
                ErrorHandler::log($e);
            }
        }
    }

    /** @return int تعداد دستگاه‌هایی که پیام را پذیرفتند */
    private static function deliver(int $uid, array $n): int
    {
        if (!\KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::allows($uid,(string)($n['kind']??'system'))) return 0;
        $subs = array_values(array_filter(DB::all('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = ?', [$uid]),
            static fn($s) => self::allowedEndpoint((string) $s['endpoint'])));   // اشتراک‌های قدیمیِ میزبان غیرمجاز ارسال نمی‌شوند
        if (!$subs) {
            return 0;
        }
        $unread = (int) DB::value('SELECT COUNT(*) FROM chat_messages WHERE receiver_id = ? AND is_read = 0 AND sender_id <> receiver_id', [$uid]);
        $payload = [
            'title' => mb_substr((string) $n['title'], 0, 120),
            'body' => mb_substr(trim((string) ($n['body'] ?? '')), 0, 300),
            'url' => (string) ($n['url'] ?? 'dashboard'),
            'tag' => (string) ($n['tag'] ?? ''),
            'kind' => (string) ($n['kind'] ?? 'info'),
            'icon' => 'assets/img/icon-192.png?brand=' . brand_version(),
            'badge' => 'assets/img/badge-96.png?brand=' . brand_version(),
            'unread' => $unread,
            'ts' => time() * 1000,
        ];
        $ok = 0;
        foreach ($subs as $s) {
            // سرویس push در دسترس نیست (مثلاً قطع/کند بودن ارتباط سرور با آن): چند دقیقه برای آن میزبان تلاش نمی‌شود (v5.13.1)
            $host = strtolower((string) parse_url((string) $s['endpoint'], PHP_URL_HOST));
            if (self::hostDown($host)) {
                continue;
            }
            $code = WebPush::send($s, $payload, 86400, 'high', $payload['tag'] ?: null);
            if ($code === 0) {
                self::markDown($host);
                continue;
            }
            if ($code >= 200 && $code < 300) {
                $ok++;
                DB::run('UPDATE push_subscriptions SET last_ok_at = NOW(), fail_count = 0 WHERE id = ?', [(int) $s['id']]);
            } elseif ($code === 404 || $code === 410) {
                DB::run('DELETE FROM push_subscriptions WHERE id = ?', [(int) $s['id']]);   // اشتراک منقضی/لغوشده
            } else {
                DB::run('UPDATE push_subscriptions SET fail_count = LEAST(fail_count + 1, 250) WHERE id = ?', [(int) $s['id']]);
                DB::run('DELETE FROM push_subscriptions WHERE id = ? AND fail_count >= 20', [(int) $s['id']]);
            }
        }
        return $ok;
    }

    /** ارسال فوری (برای «اعلان آزمایشی»)؛ خروجی = تعداد دستگاه‌های موفق */
    public static function test(int $uid): int
    {
        if (!self::enabled()) {
            return 0;
        }
        return self::deliver($uid, ['title' => 'کارلیکس ✅', 'body' => 'اعلان‌های این دستگاه فعال است؛ پیام‌ها و یادآوری‌ها حتی وقتی برنامه بسته است می‌رسند.', 'url' => 'dashboard', 'tag' => 'test', 'kind' => 'test']);
    }

    // ───── رویدادها ─────

    /** نمایش متن پیام چت در اعلان (PUSH_PREVIEW، پیش‌فرض روشن). متن اعلان با aes128gcm تا مرورگر رمز است، ولی خاموش کردنش متن پیام را اصلاً به سرویس Push نمی‌فرستد. */
    public static function preview(): bool
    {
        $v = env('PUSH_PREVIEW', true);
        return is_bool($v) ? $v : !in_array(strtolower(trim((string) $v)), ['false', '0', 'off', 'no'], true);
    }

    /** پیام چت (کاربر یا ربات اطلاع‌رسانی) → اعلان برای گیرنده */
    public static function chatMessage(int $msgId, int $sender, int $receiver, string $text, ?string $fileName, bool $senderIsBot): void
    {
        if ($sender === $receiver || !self::enabled()) {
            return;
        }
        $link = null;
        if (preg_match('/\[\[(task|call):([a-f0-9]{16,64})\]\]/i', $text, $m)) {
            $link = $m[1] === 'task' ? 'tasks?task=' . $m[2] : null;      // درخواست تماس از v6.0 حذف شد
        }
        if (preg_match('/\[\[meeting:([2-9a-hjkmnp-z]{12})\]\]/', $text, $meeting)) { $link = 'meetings/' . $meeting[1]; }
        $clean = trim((string) preg_replace('/\[\[(?:task|call|meeting):[a-z0-9]+\]\]/i', '', $text));
        if ($senderIsBot) {
            // اعلان سیستمی: خط اول عنوان، بقیه متن
            $lines = array_values(array_filter(array_map('trim', explode("\n", $clean)), static fn($l) => $l !== ''));
            $title = $lines[0] ?? 'کارلیکس';
            $body = implode(' • ', array_slice($lines, 1, 4));
            self::toUser($receiver, ['title' => $title, 'body' => $body, 'url' => $link ?? 'chat?user=' . pid('users', $sender), 'tag' => 'n' . pid('chat_messages', $msgId), 'kind' => 'system']);
            return;
        }
        $u = DB::one('SELECT first_name, last_name, mobile FROM users WHERE id = ?', [$sender]);
        if ($clean === '' && $fileName) {
            $clean = '📎 ' . $fileName;
        }
        if (!self::preview()) {
            $clean = 'برای خواندن، گفتگو را باز کنید.';            // PUSH_PREVIEW=false: متن پیام از سرور خارج نمی‌شود
        }
        self::toUser($receiver, ['title' => 'پیام جدید – ' . ($u ? full_name($u) : 'کاربر'), 'body' => $clean, 'url' => 'chat?user=' . pid('users', $sender), 'tag' => 'msg' . pid('users', $sender), 'kind' => 'chat']);
    }

    /**
     * یادآوری تسک‌هایی که مهلتشان رسیده، برای کاربرانی که اعلان PWA دارند.
     * با هر درخواست به سایت حداکثر دقیقه‌ای یک‌بار اجرا می‌شود (و با bin/push-cron.php از کران‌جاب).
     */
    public static function sweepDue(bool $force = false): int
    {
        $lock = STORAGE_PATH . '/cache/push_due.lock';
        if (!$force && is_file($lock) && time() - (int) filemtime($lock) < 60) {
            return 0;
        }
        @touch($lock);
        if (!self::enabled()) {
            return 0;
        }
        $rules=[];
        foreach(DB::column("SELECT DISTINCT ps.user_id FROM push_subscriptions ps JOIN users u ON u.id=ps.user_id WHERE u.status='active'")as$uid){
            $rule=\KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::reminderSql((int)$uid);
            if($rule!=='0=1')$rules[]='(t.assignee_id='.(int)$uid.' AND ('.$rule.'))';
        }
        if(!$rules)return 0;
        $rows = DB::all("SELECT t.id, t.pid, t.title, t.description, t.assignee_id, t.share_token, t.due_date, t.due_time,
                t.reminder_every, t.reminder_unit, t.notified_at, p.title AS project_title FROM tasks t LEFT JOIN projects p ON p.id = t.project_id
            WHERE (" . implode(' OR ',$rules) . ") AND " . \KarlixLaravel\Shared\Core\ReminderSchedule::eligible() . " AND t.assignee_id IN (SELECT ps.user_id FROM push_subscriptions ps
                INNER JOIN users ru ON ru.id = ps.user_id WHERE ru.status = 'active')
            ORDER BY COALESCE(t.notified_at, TIMESTAMP(t.due_date, COALESCE(t.due_time, '00:00:00'))), t.id LIMIT 200");
        $sent = 0;
        foreach ($rows as $t) {
            $refs = [pid('tasks', $t) => \KarlixLaravel\Shared\Core\ReminderSchedule::ref($t)];
            if (!\KarlixLaravel\Shared\Persistence\Repositories\TaskModel::claimNotifications((int) $t['assignee_id'], [(int) $t['id']], $refs)) { continue; }
            $sent++;
            $tok = $t['share_token'] ?: \KarlixLaravel\Shared\Persistence\Repositories\TaskModel::ensureShareToken((int) $t['id']);
            $body = trim(($t['project_title'] ? 'پروژه: ' . $t['project_title'] . ' • ' : '') . 'مهلت: ' . jdate($t['due_date'] . ' 00:00:00', false) . ($t['due_time'] ? ' ساعت ' . fa_num(substr((string) $t['due_time'], 0, 5)) : '') . ($t['description'] ? ' • ' . mb_substr(trim((string) $t['description']), 0, 120) : ''));
            self::toUser((int) $t['assignee_id'], ['title' => '⏰ یادآوری وظیفه – ' . $t['title'], 'body' => $body, 'url' => 'tasks?task=' . $tok, 'tag' => 'task' . pid('tasks', $t['id']), 'kind' => \KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::reminderKind($t)]);
        }
        return $sent;
    }
}
