<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Http\Middleware\Checks;

use KarlixLaravel\Shared\Core\Csrf;
use KarlixLaravel\Shared\Core\HttpException;
use KarlixLaravel\Shared\Core\Request;

/** توکن CSRF برای تمام درخواست‌های تغییردهنده‌ی وب. */
final class VerifyCsrf
{
    public static function handle(Request $r): void
    {
        if ($r->isSafe()) {
            return;
        }
        if (!Csrf::verify($r)) {
            throw new HttpException(419, 'نشست شما منقضی شده یا درخواست نامعتبر است. صفحه را رفرش کنید.', 'CSRF_MISMATCH');
        }
    }
}
