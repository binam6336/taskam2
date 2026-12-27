<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\AI\Services;

use KarlixLaravel\Shared\Core\Log;

/** لاگ تشخیص خطای AI فقط با فرادادهٔ عددی؛ متن کاربر، مدل و زمینه هرگز ثبت نمی‌شود. */
final class AiLog
{
    /** توضیح فارسی کدهای خطا برای خواننده‌ی لاگ */
    public const CAUSES = [
        'not_configured' => 'هوش مصنوعی پیکربندی نشده یا درخواست بدون کاربر',
        'timeout'        => 'سرویس در زمان مجاز (AI_TIMEOUT) پاسخ نداد',
        'network'        => 'خطای شبکه/اتصال (cURL)',
        'auth'           => 'کلید سرویس نامعتبر (HTTP 401/403)',
        'rate_limited'   => 'سقف درخواست سرویس (HTTP 429)',
        'server'         => 'خطای سرور سرویس (HTTP 5xx)',
        'bad_response'   => 'پاسخ HTTP نامعتبر یا بدون محتوا',
        'bad_json'       => 'خروجی مدل JSON قابل فهم نبود',
        'exception'      => 'خطای داخلی برنامه هنگام پردازش',
        'stale'          => 'پردازش نیمه‌کاره ماند (بیش از ۱۵۰ ثانیه)',
        'busy'           => 'صف فراخوانی هم‌زمان پر بود (AI_MAX_CONCURRENT / AI_QUEUE_SECONDS)',
        'AI_QUOTA'       => 'سهمیه‌ی مصرف کاربر کافی نبود',
    ];

    /** ورودی ممکن است محتوا داشته باشد؛ تنها فهرست مجاز فراداده ذخیره می‌شود. */
    public static function failure(array $e): void
    {
        try {
            $code = isset(self::CAUSES[$e['error'] ?? '']) ? $e['error'] : 'unknown';
            $feature = in_array($e['feature'] ?? '', ['board', 'task_note'], true) ? $e['feature'] : 'unknown';
            $entry = [
                'request' => Log::requestId(), 'feature' => $feature, 'error' => $code,
                'user' => (int) ($e['user'] ?? 0), 'real_user' => (int) ($e['real_user'] ?? 0),
                'attempt' => (int) ($e['attempt'] ?? 0), 'http' => (int) ($e['http'] ?? 0),
                'ms' => (int) ($e['ms'] ?? 0), 'exception' => isset($e['exception']),
                'request_bytes' => (int) ($e['request']['bytes'] ?? 0),
                'response_bytes' => strlen((string) ($e['response'] ?? '')),
                'message_count' => count((array) ($e['request']['messages'] ?? [])),
            ];
            Log::ai(json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n", $feature . ' ' . $code . ' request=' . $entry['request']);
        } catch (\Throwable $x) {
            // ثبت لاگ نباید درخواست را مختل کند.
        }
    }
}
