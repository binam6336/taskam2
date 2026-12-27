<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Http\Middleware\Checks;

use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Core\HttpException;
use KarlixLaravel\Shared\Core\Request;
use KarlixLaravel\Shared\Http\Response;

/** هر کاربر واردشده (حتی pending/مسدود) — برای صفحه‌ی وضعیت حساب. */
final class AuthAny
{
    public static function handle(Request $r): void
    {
        if (Auth::user() === null) {
            if (Auth::needsReauth()) {                     // شبکه عوض شده: فقط رمز دوباره (نه ورود کامل)
                if ($r->wantsJson()) {
                    throw new HttpException(401, 'شبکه‌ی اینترنت شما عوض شده است؛ برای ادامه رمز عبور را دوباره وارد کنید.', 'REAUTH_REQUIRED');
                }
                Response::redirect('/reauth');
            }
            if ($r->wantsJson()) {
                throw new HttpException(401, 'نشست شما منقضی شده است.', 'UNAUTHORIZED');
            }
            Response::redirect('/login');
        }
    }
}
