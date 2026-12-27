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


final class AccessController extends AdminController
{
    public function access()
    {
        $this->needSuper();
        $admins = DB::all("SELECT id, pid, first_name, last_name, mobile, avatar, status, role, admin_role, admin_permissions, last_login_at FROM users WHERE role = 'admin' AND is_bot = 0 ORDER BY id ASC");
        foreach ($admins as &$a) {
            $a['ar'] = Auth::adminRole($a);
            $a['custom'] = \KarlixLaravel\Shared\Core\AdminAccess::custom($a);
            $a['perms'] = \KarlixLaravel\Shared\Core\AdminAccess::of($a);
        }
        unset($a);
        $this->view('admin/access', [
            'admins' => $admins, 'roles' => \KarlixLaravel\Shared\Core\AdminAccess::roles(), 'defs' => \KarlixLaravel\Shared\Core\AdminAccess::PERMS, 'groups' => \KarlixLaravel\Shared\Core\AdminAccess::GROUPS,
            'defaults' => \KarlixLaravel\Shared\Core\AdminAccess::DEFAULTS, 'adminRoles' => Auth::ADMIN_ROLES, 'superId' => Auth::superAdminId(), 'supportUnread' => SupportModel::unreadForAdmin(),
        ], ['title' => 'دسترسی', 'page' => 'admin-access'], 'admin');
    }

    public function accessRolesSave()
    {
        $this->needSuper();
        $map = [];
        foreach (array_keys(\KarlixLaravel\Shared\Core\AdminAccess::DEFAULTS) as $role) {
            $map[$role] = $this->request->arr('perm_' . $role);
        }
        \KarlixLaravel\Shared\Core\AdminAccess::saveRoles($map, $this->uid());
        Audit::log($this->uid(), 'admin_access_roles', ['roles' => array_map('count', $map)]);
        $this->respond(true, 'دسترسی نقش‌ها ذخیره شد.', '/admin/access');
    }

    public function accessRolesReset()
    {
        $this->needSuper();
        \KarlixLaravel\Shared\Core\AdminAccess::resetRoles();
        Audit::log($this->uid(), 'admin_access_reset', []);
        $this->respond(true, 'دسترسی نقش‌ها به پیش‌فرض برگشت.', '/admin/access');
    }

    public function accessUserSave(string $id)
    {
        $this->needSuper();
        $t = UserModel::find((int) $id);
        if ($t === null || $t['role'] !== 'admin' || (int) $t['is_bot'] === 1) {
            $this->respond(false, 'مدیر یافت نشد.', '/admin/access');
        }
        if ((int) $t['id'] === Auth::superAdminId()) {
            $this->respond(false, 'نقش و دسترسی حساب مدیر کل اصلی تغییر نمی‌کند.', '/admin/access');
        }
        $role = $this->request->str('admin_role', 20);
        if (!isset(Auth::ADMIN_ROLES[$role]) && $role !== 'user') {
            $this->respond(false, 'نقش انتخاب‌شده معتبر نیست.', '/admin/access');
        }
        $custom = $this->request->str('mode', 10) === 'custom' && $role !== 'super' && $role !== 'user'
            ? json_encode(\KarlixLaravel\Shared\Core\AdminAccess::clean($this->request->arr('perms'))) : null;
        $d = $role === 'user' ? ['role' => 'user', 'admin_role' => null, 'admin_permissions' => null] : ['admin_role' => $role, 'admin_permissions' => $custom];
        DB::update('users', $d, 'id = ?', [(int) $t['id']]);
        Audit::log($this->uid(), 'admin_access_user', ['id' => (int) $t['id'], 'role' => $role, 'custom' => $custom !== null]);
        $this->respond(true, $role === 'user' ? 'دسترسی مدیریت این حساب برداشته شد؛ حالا کاربر عادی است.' : 'نقش و دسترسی «' . full_name($t) . '» ذخیره شد.', '/admin/access');
    }

}
