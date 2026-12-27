<?php
declare(strict_types=1);
namespace KarlixLaravel\Modules\Admin\Services;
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



final class UserMutations
{
    public function __construct(private \KarlixLaravel\Shared\Core\Request $request, private array $actor) {}
    private function uid(): int { return (int)$this->actor['id']; }
    private function isSuper(): bool { return (new \KarlixLaravel\Modules\Admin\Policies\AdminPolicy())->allows($this->actor, 'manage_admins'); }
    private function need(string $permission): void {
        if (!(new \KarlixLaravel\Modules\Admin\Policies\AdminPolicy())->allows($this->actor, $permission)) throw new \KarlixLaravel\Shared\Core\HttpException(403, 'شما این دسترسی را ندارید.');
    }
    private function reject(string $message): never { throw new \KarlixLaravel\Modules\Admin\Exceptions\UserMutationFailed($message); }
    private function success(string $message): array { return ['ok'=>true,'message'=>$message]; }
    private function denyImpersonation(): void { if (Auth::isImpersonating()) $this->reject('این عملیات در حالت ورود به‌جای کاربر مجاز نیست.'); }
    private function roleInput(): array
    {
        $v = $this->request->str('role', 20);
        return isset(Auth::ADMIN_ROLES[$v]) ? ['admin', $v] : ['user', null];
    }

    private function userInput(?int $editId): array
    {
        $r = $this->request;
        $first = $r->str('first_name', 100);
        $last = $r->str('last_name', 100);
        $mobile = Validate::mobile($r->str('mobile', 30));
        $email = $r->str('email', 150);
        if (!Validate::name($first) || ($last !== '' && !Validate::name($last))) {
            return [null, 'نام یا نام‌خانوادگی نامعتبر است.'];
        }
        if ($mobile === null) {
            return [null, 'شماره موبایل نامعتبر است.'];
        }
        if (UserModel::mobileExists($mobile, (int) $editId)) {
            return [null, 'این شماره موبایل قبلاً ثبت شده است.'];
        }
        if ($email !== '' && (!Validate::email($email) || UserModel::emailExists($email, (int) $editId))) {
            return [null, 'ایمیل نامعتبر یا تکراری است.'];
        }
        $data = ['first_name' => $first, 'last_name' => $last, 'mobile' => $mobile, 'email' => $email !== '' ? $email : null];
        if ($editId === null && $this->isSuper() && $r->input('task_quota_tier') !== null) {
            $tier = $r->str('task_quota_tier', 20);
            if (!isset(\KarlixLaravel\Shared\Domain\Users\Services\OpenTaskQuota::TIERS[$tier])) {
                return [null, 'دستهٔ سهمیهٔ تسک نامعتبر است.'];
            }
            $data['task_quota_tier'] = $tier;
        }
        return [$data, null];
    }

    public function createUser()
    {
        $this->need('add_user');
        [$d, $err] = $this->userInput(null);
        if ($d === null) {
            $this->reject((string) $err);
        }
        $pass = (string) $this->request->input('password', '');
        if ($e = Validate::passwordError($pass)) {
            $this->reject($e);
        }
        [$role, $adminRole] = $this->isSuper() ? $this->roleInput() : ['user', null];
        $status = Validate::enum($this->request->input('status'), Auth::STATUSES, 'active');
        $id = DB::insert('users', $d + ['password_hash' => Auth::hash($pass), 'role' => $role, 'status' => $status, 'admin_role' => $adminRole]);
        \KarlixLaravel\Shared\Domain\AI\Services\Quota::ensure($id);          // v7.21: سهمیه‌ی پیش‌فرض هوش مصنوعی
        Audit::log($this->uid(), 'admin_user_created', ['id' => $id, 'role' => $role]);
        if ($role === 'user') {
            ProjectService::createSample($id);
        }
        return $this->success('کاربر ایجاد شد.');
    }

    public function updateUser(string $id)
    {
        $this->need('edit_user');
        if(\KarlixLaravel\Shared\Core\Creator::protectedId((int)$id))$this->reject(\KarlixLaravel\Shared\Core\Creator::ENV_MESSAGE);
        $target = UserModel::find((int) $id);
        if ($target === null || (int) $target['is_bot'] === 1) {
            $this->reject('کاربر یافت نشد.');
        }
        if ($target['role'] === 'admin' && !$this->isSuper() && (int) $target['id'] !== $this->uid()) {
            $this->reject('فقط مدیر کل می‌تواند مدیران دیگر را ویرایش کند.');
        }
        [$d, $err] = $this->userInput((int) $id);
        if ($d === null) {
            $this->reject((string) $err);
        }
        $pass = (string) $this->request->input('password', '');
        if ($pass !== '') {
            if ($e = Validate::passwordError($pass)) {
                $this->reject($e);
            }
            $d['password_hash'] = Auth::hash($pass);
        }
        // تغییر رمز یا موبایل (شناسه‌ی ورود) = تصاحب حساب؛ مدیر باید رمز فعلی خودش را دوباره وارد کند (step-up)
        $mobileChanged = $d['mobile'] !== (string) $target['mobile'];
        if ($pass !== '' || $mobileChanged) {
            $this->denyImpersonation();
            $me = UserModel::find($this->uid());
            $cur = (string) $this->request->input('admin_password', '');
            if ($cur === '' || $me === null || !Auth::verifyPassword($me,$cur)) {
                Audit::log($this->uid(), 'admin_reauth_failed', ['id' => (int) $id]);
                $this->reject('برای تغییر رمز یا موبایل کاربر، رمز عبور فعلی خودتان را درست وارد کنید.');
            }
        }
        if ($this->isSuper() && (int) $target['id'] !== Auth::superAdminId()) {
            [$role, $adminRole] = $this->roleInput();
            $d['role'] = $role;
            $d['admin_role'] = $adminRole;
        }
        DB::update('users', $d, 'id = ?', [(int) $id]);
        if ($pass !== '') {
            \KarlixLaravel\Shared\Persistence\Repositories\TokenModel::revokeAll((int) $id);   // با تغییر رمز، توکن‌های API قبلی باطل می‌شوند
        }
        Audit::log($this->uid(), 'admin_user_updated', ['id' => (int) $id, 'password' => $pass !== '', 'mobile' => $mobileChanged]);
        if (($pass !== '' || $mobileChanged) && (int) $id !== $this->uid()) {
            $what = $pass !== '' && $mobileChanged ? 'رمز عبور و شماره موبایل' : ($pass !== '' ? 'رمز عبور' : 'شماره موبایل');
            \KarlixLaravel\Shared\Domain\Notifications\Services\Notifier::send((int) $id, "🔐 {$what} حساب شما توسط مدیر سیستم تغییر کرد. اگر از این تغییر خبر ندارید، با پشتیبانی تماس بگیرید.");
        }
        return $this->success('اطلاعات کاربر ذخیره شد.');
    }

    public function setStatus(string $id)
    {
        $this->need('toggle_status');
        $status = Validate::enum($this->request->input('status'), Auth::STATUSES, '');
        $t = UserModel::find((int) $id);
        if ($status === '' || $t === null || (int) $t['is_bot'] === 1) {
            $this->reject('درخواست نامعتبر است.');
        }
        if ((int) $t['id'] === $this->uid() || (int) $t['id'] === Auth::superAdminId() || ($t['role'] === 'admin' && !$this->isSuper())) {
            $this->reject('تغییر وضعیت این حساب مجاز نیست.');
        }
        DB::update('users', ['status' => $status], 'id = ?', [(int) $id]);
        Audit::log($this->uid(), 'admin_user_status', ['id' => (int) $id, 'status' => $status]);
        return $this->success('وضعیت کاربر تغییر کرد.');
    }

    public function deleteUser(string $id)
    {
        $this->need('delete_user');
        $t = UserModel::find((int) $id);
        if ($t === null || (int) $t['is_bot'] === 1) {
            $this->reject('کاربر یافت نشد.');
        }
        if ((int) $t['id'] === $this->uid() || (int) $t['id'] === Auth::superAdminId() || ($t['role'] === 'admin' && !$this->isSuper())) {
            $this->reject('حذف این حساب مجاز نیست.');
        }
        UserModel::deleteWithFiles((int) $id);
        Audit::log($this->uid(), 'admin_user_deleted', ['id' => (int) $id, 'mobile' => $t['mobile']]);
        return $this->success('کاربر و تمام داده‌هایش حذف شد.');
    }

}
