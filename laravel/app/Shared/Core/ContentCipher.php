<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Core;
use KarlixLaravel\Shared\Core\Crypto;
use KarlixLaravel\Shared\Core\Search;
use KarlixLaravel\Shared\Database\DB;

/** محتوای آزاد؛ کلید مستقل از کلید قدیمی چت تا پیام‌های قبلی خراب نشوند. */
final class ContentCipher
{
    public const FIELDS = ['tasks' => ['title','description'], 'projects' => ['description'], 'texts' => ['title','content'], 'task_notes' => ['note'], 'support_messages' => ['message'], 'meeting_messages' => ['body']];
    public const PREFIX = 'data:v1:';
    private static bool $verified = false;
    /** نصب بدون migration جلسه نباید نوشتن یا رمزگذاری اطلاعات قبلی را متوقف کند. */
    private static function fields(): array
    {
        static $fields = null;
        if ($fields !== null) { return $fields; }
        $fields = self::FIELDS;
        if (!(int) DB::pdo()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'meeting_messages'")->fetchColumn()) { unset($fields['meeting_messages']); }
        return $fields;
    }
    public static function key(): string
    {
        $key = (string) env('decode_key', '');
        return $key !== '' ? $key : Crypto::envPassword();
    }
    /** فقط مشخصات عیب‌یابی؛ مقدار کلید هرگز ثبت نمی‌شود. */
    public static function diagnostics(): array
    {
        $explicit = (string) env('decode_key', '');
        $source = $explicit !== '' ? 'decode_key' : ((string) env('ENCODE_PASSWORD', '') !== '' ? 'ENCODE_PASSWORD' : ((string) env('encode_password', '') !== '' ? 'encode_password' : 'none'));
        return ['version' => trim((string) file_get_contents(BASE_PATH . '/VERSION')), 'source' => $source,
            'bytes' => strlen(self::key()), 'php' => PHP_VERSION,
            'encrypt_available' => function_exists('openssl_encrypt'), 'decrypt_available' => function_exists('openssl_decrypt'),
            'methods_available' => function_exists('openssl_get_cipher_methods'), 'gcm_available' => Crypto::available()];
    }
    public static function configurationError(): ?string
    {
        $d = self::diagnostics();
        if ($d['bytes'] === 0) { return 'هیچ کلیدی از decode_key یا ENCODE_PASSWORD خوانده نشد؛ فایل .env همین نصب را بررسی کنید.'; }
        if ($d['bytes'] < 12) { return 'کلید خوانده‌شده کمتر از ۱۲ نویسه است؛ اگر decode_key مقدار دارد، همان کلید اولویت دارد.'; }
        if (!$d['encrypt_available'] || !$d['decrypt_available'] || !$d['methods_available']) { return 'توابع لازم OpenSSL در PHP وب هاست در دسترس نیستند؛ فعال‌سازی آن‌ها را از پشتیبانی هاست بخواهید.'; }
        if (!$d['gcm_available']) { return 'الگوریتم AES-256-GCM در OpenSSL این هاست در دسترس نیست.'; }
        return null;
    }
    public static function enabled(): bool { return strlen(self::key()) >= 12 && Crypto::available(); }
    public static function seal(string $value): string
    {
        if (!self::enabled()) { throw new \RuntimeException('decode_key must contain at least 12 bytes and OpenSSL must be available'); }
        if (!self::$verified) {
            foreach (self::fields() as $table => $cols) {
                foreach ($cols as $col) {
                    $v = DB::pdo()->query("SELECT `$col` FROM `$table` WHERE `$col` LIKE 'data:v1:%' LIMIT 1")->fetchColumn();
                    if ($v !== false) { self::open($v); break 2; }
                }
            }
            self::$verified = true;
        }
        return self::PREFIX . Crypto::encode($value, self::key(), 'karlix-content-v1');
    }
    public static function open($value)
    {
        if (is_array($value)) { return array_map([self::class,'open'], $value); }
        if (!is_string($value) || !str_starts_with($value, self::PREFIX)) { return $value; }
        $plain = Crypto::decode(substr($value, strlen(self::PREFIX)), self::key(), 'karlix-content-v1');
        if ($plain === null) { throw new \RuntimeException('Content decryption failed; verify decode_key'); }
        return $plain;
    }
    public static function prepare(string $table, array $data): array
    {
        if (self::key() === '') { return $data; }
        foreach (self::FIELDS[$table] ?? [] as $col) {
            if (isset($data[$col]) && $data[$col] !== '') { $data[$col] = self::seal((string) $data[$col]); }
        }
        return $data;
    }
    /** تطابق روی متن رمزگشایی‌شده؛ فقط ciphertext وارد شرط SQL می‌شود و فیلتر دسترسی همان کوئری حفظ می‌شود. */
    public static function matches(string $token): array
    {
        $out = [];
        foreach (self::fields() as $table => $cols) {
            // گفتگوهای جلسه جستجوی سراسری ندارند؛ آن‌ها را بی‌دلیل برای جستجوی تسک‌ها رمزگشایی نکنیم.
            if ($table === 'meeting_messages') { continue; }
            foreach ($cols as $col) {
                $st = DB::pdo()->query("SELECT DISTINCT `$col` FROM `$table` WHERE `$col` LIKE 'data:v1:%'");
                while (($v = $st->fetchColumn()) !== false) {
                    if (mb_strpos(Search::norm(self::open($v)), $token) !== false) { $out[] = $v; }
                }
            }
        }
        return array_values(array_unique($out));
    }
    public static function pending(): int
    {
        $n = 0;
        foreach (self::fields() as $table => $cols) { foreach ($cols as $col) { $n += (int) DB::value("SELECT COUNT(*) FROM `$table` WHERE `$col` IS NOT NULL AND `$col` <> '' AND `$col` NOT LIKE 'data:v1:%'"); } }
        return $n;
    }
    public static function batch(int $limit = 100): int
    {
        if (!self::enabled()) { throw new \RuntimeException('decode_key is not configured'); }
        $done = 0;
        foreach (self::fields() as $table => $cols) { foreach ($cols as $col) {
            $st = DB::pdo()->query("SELECT id, `$col` FROM `$table` WHERE `$col` IS NOT NULL AND `$col` <> '' AND `$col` NOT LIKE 'data:v1:%' LIMIT " . max(1,$limit-$done));
            foreach ($st->fetchAll() as $row) {
                // مقایسه با مقدار قبلی مانع بازنویسی ویرایش هم‌زمان می‌شود.
                $q = DB::pdo()->prepare("UPDATE `$table` SET `$col` = ? WHERE id = ? AND `$col` = ?");
                $q->execute([self::seal($row[$col]),$row['id'],$row[$col]]); $done += $q->rowCount();
            }
            if ($done >= $limit) { return $done; }
        } }
        return $done;
    }
}
