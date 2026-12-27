<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Users\Http\Controllers;

use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Http\Controllers\Controller;
use KarlixLaravel\Shared\Database\DB;

/** راهنمای پنل: ثبت اولین نمایش هر صفحه روی حساب تازه‌ثبت‌نام‌شده. */
final class TourController extends Controller
{
    public function update()
    {
        $action = $this->request->str('action', 12);
        $page = $this->request->str('page', 24);
        if (!in_array($action, ['show', 'skip'], true) || !in_array($page, \KarlixLaravel\Shared\Domain\Users\Services\TourProgress::PAGES, true)) {
            $this->respond(false, 'وضعیت نامعتبر است.', '/dashboard');
            return;
        }
        $shown = false;
        if (!Auth::isImpersonating()) {
            $shown = DB::transaction(function () use ($action, $page): bool {
                $row = DB::one('SELECT tour FROM users WHERE id = ? FOR UPDATE', [$this->uid()]);
                $old = $row['tour'] ?? null;
                $state = \KarlixLaravel\Shared\Domain\Users\Services\TourProgress::apply($old, $action, $page);
                if ($state === $old) return false;
                DB::update('users', ['tour' => $state], 'id = ?', [$this->uid()]);
                return $action === 'show';
            });
        }
        $this->respond(true, '', '/dashboard', ['shown' => $shown]);
    }

    /** باز کردن دستی راهنمای پیشخوان، بدون تغییر وضعیت آموزش خودکار. */
    public function start()
    {
        $this->redirect('/dashboard?tour=start');
    }
}
