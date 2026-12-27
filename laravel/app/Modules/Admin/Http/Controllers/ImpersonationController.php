<?php
declare(strict_types=1);
namespace KarlixLaravel\Modules\Admin\Http\Controllers;
use KarlixLaravel\Shared\Core\Audit;
use KarlixLaravel\Shared\Auth\Authentication as Auth;

use KarlixLaravel\Shared\Core\Crypto;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Impersonation;
use KarlixLaravel\Shared\Http\Response;
use KarlixLaravel\Shared\Core\ErrorText;
use KarlixLaravel\Shared\Core\PlaceholderText;
use KarlixLaravel\Shared\Core\Session;
use KarlixLaravel\Shared\Core\Validate;
use KarlixLaravel\Shared\Persistence\Repositories\ContentModel;
use KarlixLaravel\Shared\Persistence\Repositories\SidebarModel;
use KarlixLaravel\Shared\Persistence\Repositories\SupportModel;
use KarlixLaravel\Shared\Persistence\Repositories\UserModel;
use KarlixLaravel\Shared\Domain\Projects\Services\ProjectService;
use KarlixLaravel\Modules\Support\Services\SupportDesk;


final class ImpersonationController extends AdminController
{
    public function impersonate(string $id)
    {
        $this->need('impersonate');
        $t = UserModel::find((int) $id);
        if ($t === null || $t['role'] === 'admin' || $t['status'] !== 'active' || (int) $t['is_bot'] === 1) {
            $this->respond(false, 'فقط کاربران عادیِ فعال قابل ورود هستند.', '/admin');
        }
        $this->rateLimit('impersonate', 30, 3600);
        $admin = (array) Auth::realUser();     // تأیید رمز مدیر فعلاً لازم نیست (دسترسی نقش‌های مدیر بعداً مدیریت می‌شود)
        $token = Impersonation::start($admin, $t, $this->request);
        // مقصد بعد از ورود (از «جزئیات کاربر»: فهرست تسک‌های یک پروژه یا لینک یک تسک)؛ فقط مسیرهای مجاز پنل کاربر
        $to = (string) $this->request->input('to', '');
        $to = preg_match('#^/(tasks|board|projects)(\?[A-Za-z0-9=&_%.\-]*)?$#', $to) ? $to : '/dashboard';
        // پنل کاربر در تب جدید (window.open در admin.js)؛ نشست و تب پنل مدیر دست نمی‌خورد
        $this->ok('پنل «' . full_name($t) . '» در تب جدید باز شد.', ['open' => Impersonation::urlFor($token, $to), 'name' => full_name($t)]);
    }

    public function impersonations()
    {
        $this->need('manage_impersonations');
        $rows = Impersonation::openFor($this->uid());
        $this->ok('', ['items' => array_map(static fn($r) => ['id' => pid('impersonations', $r), 'name' => full_name($r), 'mobile' => $r['mobile'], 'avatar' => avatar_url($r['avatar']),
            'started_fa' => jdate((string) $r['created_at']), 'seen_fa' => time_ago((string) $r['last_seen_at']), 'expires_fa' => jdate((string) $r['expires_at']), 'actions' => (int) $r['actions']], $rows)]);
    }

    public function impersonationEnd(string $id)
    {
        $this->need('manage_impersonations');
        $row = DB::one('SELECT id FROM impersonations WHERE id = ? AND admin_id = ? AND ended_at IS NULL', [(int) $id, $this->uid()]);
        if ($row === null) {
            $this->fail('پنجره یافت نشد یا قبلاً بسته شده است.', 404);
        }
        Impersonation::end((int) $row['id'], 'admin_end');
        $this->ok('پنجره‌ی پنل کاربر بسته شد؛ آن تب دیگر کار نمی‌کند.');
    }

    public function impersonationEndAll()
    {
        $this->need('manage_impersonations');
        $n = Impersonation::endAll($this->uid(), 'end_all');
        $this->ok($n ? fa_num($n) . ' پنجره‌ی پنل کاربر بسته شد.' : 'پنجره‌ی بازی نبود.');
    }

    public function stopImpersonate()
    {
        $c = Impersonation::current();
        if ($c !== null) {
            Impersonation::end((int) $c['id'], 'exit');
        }
        if ($this->request->wantsJson()) {
            $this->ok('پنجره‌ی پنل کاربر بسته شد.', ['close' => true, 'redirect' => app_base() . '/admin']);
        }
        Response::redirect(app_base() . '/admin');
    }

}
