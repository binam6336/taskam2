<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Http\Middleware\Checks;

use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Core\Request;
use KarlixLaravel\Shared\Http\Response;

/** صفحات ورود/ثبت‌نام: کاربر واردشده به خانه هدایت می‌شود. */
final class Guest
{
    public static function handle(Request $r): void
    {
        $u = Auth::user();
        if ($u !== null) {
            Response::redirect('/');
        }
    }
}
