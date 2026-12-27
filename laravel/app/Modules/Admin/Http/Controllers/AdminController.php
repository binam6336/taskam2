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


abstract class AdminController extends \KarlixLaravel\Shared\Http\Controllers\Controller
{
    protected const PERMS = ['add_user' => 'افزودن کاربر', 'edit_user' => 'ویرایش کاربر', 'toggle_status' => 'تغییر وضعیت', 'delete_user' => 'حذف کاربر',
        'impersonate' => 'ورود به پنل کاربر', 'edit_content' => 'ویرایش محتوا (سایدبار، تور، Placeholder، خطاها)'];

    public const USERS_PER_PAGE = [10, 20, 50, 100];

    public const AI_FILTERS = ['all' => 'همه', 'used' => 'مصرف داشته‌اند', 'near' => 'نزدیک سقف (۸۰٪+)', 'full' => 'سهمیه تمام', 'unlimited' => 'نامحدود', 'custom' => 'سهمیه‌ی اختصاصی'];

    protected const LISTS = [
        'tasks' => ['همه‌ی تسک‌ها', 'fa-list-check'],
        'projects' => ['همه‌ی پروژه‌ها', 'fa-diagram-project'],
    ];

    protected function isSuper(): bool
    {
        return Auth::adminCan('manage_admins');
    }

    protected function need(string $perm): void
    {
        if (\Illuminate\Support\Facades\Gate::allows('admin.permission', $perm)) {
            return;
        }
        $land = \KarlixLaravel\Shared\Core\AdminAccess::landing($this->user() ?? []);
        if ($this->request->method() === 'GET' && !$this->request->wantsJson() && $land !== null && $land !== '/' . ltrim($this->request->path(), '/')) {
            $this->flash('شما این دسترسی را ندارید.', 'error');
            $this->redirect($land);
        }
        $this->fail('شما این دسترسی را ندارید.', 403);
    }

    protected function needSuper(): void
    {
        if (!Auth::isSuperAdmin()) {
            $land = \KarlixLaravel\Shared\Core\AdminAccess::landing($this->user() ?? []);
            if ($this->request->method() === 'GET' && !$this->request->wantsJson() && $land !== null) {
                $this->flash('فقط مدیر کل به بخش «دسترسی» دسترسی دارد.', 'error');
                $this->redirect($land);
            }
            $this->fail('فقط مدیر کل به بخش «دسترسی» دسترسی دارد.', 403);
        }
        $this->denyImpersonation('/admin');
    }

}
