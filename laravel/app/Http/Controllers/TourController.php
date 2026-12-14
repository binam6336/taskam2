<?php
declare(strict_types=1);

namespace KarlixLaravel\Http\Controllers;

use KarlixLaravel\Auth\Authentication as Auth;
use KarlixLaravel\Http\Controllers\Controller;
use KarlixLaravel\Database\DB;

/** تور آموزشی پنل: پیشرفت مستقل هر صفحه و ادامهٔ تور سراسری با حفظ وضعیت قبلی حساب. */
final class TourController extends Controller
{
    public function update()
    {
        $action = $this->request->str('action', 12);
        $page = $this->request->str('page', 24);
        if (!in_array($action, ['begin','finish','skip','stop'], true) || !in_array($page, \App\Services\TourProgress::PAGES, true)) {
            $this->respond(false, 'وضعیت نامعتبر است.', '/dashboard');
            return;
        }
        if (!Auth::isImpersonating()) {
            DB::transaction(function () use ($action, $page): void {
                $row = DB::one('SELECT tour FROM users WHERE id = ? FOR UPDATE', [$this->uid()]);
                $state = \App\Services\TourProgress::apply($row['tour'] ?? null, $action, $page);
                DB::update('users', ['tour' => $state], 'id = ?', [$this->uid()]);
            });
        }
        $this->respond(true, '', '/dashboard');
    }

    /** «تنظیمات ← آموزش» در سایدبار: شروع دوبارهٔ تور سراسری بدون پاک‌کردن آموزش‌های دیده‌شده */
    public function start()
    {
        // GET بدون اثر جانبی: فقط پیشخوان با درخواست شروع تور باز می‌شود (ذخیره‌ی وضعیت با POST /tour)
        $this->redirect('/dashboard?tour=start');
    }
}
