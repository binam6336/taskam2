<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Http\Middleware\Checks;

use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Core\Request;
use KarlixLaravel\Shared\Http\Response;

/** پنل کاربری: کاربر فعال؛ ادمین (بدون impersonate) به پنل مدیریت هدایت می‌شود. */
final class UserPanel
{
    /** سقف کلی POST پنل وب در دقیقه (در Authenticate اعمال می‌شود؛ گروه‌های auth و panel) */
    public const WRITE_PER_MIN = 120;

    public static function handle(Request $r): void
    {
        Authenticate::handle($r);
        \KarlixLaravel\Shared\Domain\Tasks\Services\TaskRecurrence::warm();
        if (Auth::isAdmin() && !Auth::isImpersonating() && !$r->wantsJson()) {
            Response::redirect('/admin');
        }
    }
}
