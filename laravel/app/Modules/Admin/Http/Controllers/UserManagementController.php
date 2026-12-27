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


final class UserManagementController extends AdminController
{
    public function users()
    {
        return $this->renderUsers(false);
    }

    public function userCategories()
    {
        return $this->renderUsers(true);
    }

    public function userCategoryDefaults()
    {
        $this->need('view_users');
        $this->need('manage_admins');
        $this->view('admin/user_category_defaults', [
            'categories' => \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::settings(),
            'supportUnread' => SupportModel::unreadForAdmin(),
        ], ['title' => 'ویرایش پیش‌فرض دسته‌ها', 'page' => 'admin-user-category-defaults'], 'admin');
    }

    public function saveUserCategoryDefaults()
    {
        $this->need('view_users');
        $this->need('manage_admins');
        $path = '/admin/user-categories/defaults';
        $this->denyImpersonation($path);
        $settings = [];
        $submitted = $this->request->arr('categories');
        foreach (array_keys(\KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::TIERS) as $tier) {
            $row = $submitted[$tier] ?? null;
            if (!is_array($row) || !in_array($row['board'] ?? null, ['0', '1'], true)) {
                $this->respond(false, 'تنظیمات پیش‌فرض دسته‌ها کامل یا معتبر نیست.', $path);
            }
            $settings[$tier]['board'] = $row['board'] === '1';
            foreach (\KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::NUMBERS as $field => [, $min, $max]) {
                $raw = $row[$field] ?? null;
                $value = is_string($raw) || is_int($raw) ? Validate::digits(trim((string) $raw)) : null;
                if ($value === '') {
                    $settings[$tier][$field] = null;
                } elseif ($value !== null && preg_match('/\A[0-9]{1,12}\z/', $value) && (float) $value >= $min && (float) $value <= $max) {
                    $settings[$tier][$field] = (int) $value;
                } else {
                    $this->respond(false, 'تنظیمات پیش‌فرض دسته‌ها کامل یا معتبر نیست.', $path);
                }
            }
        }
        \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::save($settings, $this->uid());
        Audit::log($this->uid(), 'admin_account_category_defaults_changed', $settings);
        $this->respond(true, 'پیش‌فرض‌های دسته‌ها ذخیره شدند.', $path);
    }

    private function renderUsers(bool $categoryMode)
    {
        $this->need('view_users');
        $me = $this->user();
        $r = $this->request;
        // تعداد در صفحه: از آدرس، وگرنه آخرین انتخاب همین مدیر در نشست
        $per = (int) ($r->query['per'] ?? Session::get('admin_users_per', self::USERS_PER_PAGE[0]));
        $per = in_array($per, self::USERS_PER_PAGE, true) ? $per : self::USERS_PER_PAGE[0];
        if (isset($r->query['per'])) {
            Session::put('admin_users_per', $per);
        }
        $q = trim(mb_substr((string) ($r->query['q'] ?? ''), 0, 100));
        $tier = $r->str('tier', 20);
        if (!isset(\KarlixLaravel\Shared\Domain\Users\Services\OpenTaskQuota::TIERS[$tier])) $tier = '';
        $total = UserModel::pageForAdmin($q, 1, 0, $tier)['total'];
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, (int) ($r->query['page'] ?? 1)));
        $res = UserModel::pageForAdmin($q, $per, ($page - 1) * $per, $tier);
        $owners = array_column($res['rows'], 'id');
        $categories = \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::settings();
        $colleagueCounts = $categoryMode && $owners ? array_column(DB::all(
            'SELECT user_id, COUNT(*) AS used FROM colleagues WHERE user_id IN (' . DB::in($owners) . ') GROUP BY user_id',
            $owners
        ), 'used', 'user_id') : [];
        $this->view('admin/users', [
            'users' => $res['rows'], 'total' => $res['total'], 'pg' => $page, 'pages' => $pages, 'per' => $per, 'q' => $q, 'perOptions' => self::USERS_PER_PAGE, 'counts' => UserModel::counts(), 'myPerms' => Auth::adminPermissions($me),
            'isSuper' => $this->isSuper(), 'permDefs' => self::PERMS, 'superId' => Auth::superAdminId(), 'adminRoles' => Auth::ADMIN_ROLES,
            'supportUnread' => SupportModel::unreadForAdmin(),
            'tier' => $tier,
            'limits' => array_map(static fn(array $category): ?int => $category['open_tasks'], $categories),
            'colleagueLimits' => array_map(static fn(array $category): ?int => $category['colleagues'], $categories),
            'colleagueCounts' => $colleagueCounts,
            'categoryMode' => $categoryMode,
            'openTasks' => $categoryMode ? \KarlixLaravel\Shared\Domain\Users\Services\OpenTaskQuota::counts(DB::pdo(), $owners) : [],
        ], $categoryMode
            ? ['title' => 'دسته‌بندی کاربران', 'page' => 'admin-user-categories']
            : ['title' => 'مدیریت کاربران', 'page' => 'admin-users'], 'admin');
    }

    public function updateTaskQuotaTier(string $id)
    {
        $this->need('manage_admins');
        $this->need('edit_user');
        $this->denyImpersonation('/admin');
        $tier = $this->request->str('task_quota_tier', 20);
        if (!isset(\KarlixLaravel\Shared\Domain\Users\Services\OpenTaskQuota::TIERS[$tier])) {
            $this->respond(false, 'دستهٔ سهمیهٔ تسک نامعتبر است.', '/admin');
        }
        $target = UserModel::find((int) $id);
        if (!$target || (int) $target['is_bot'] === 1) {
            $this->respond(false, 'کاربر یافت نشد.', '/admin');
        }
        if ($target['task_quota_tier'] !== $tier) {
            DB::update('users', ['task_quota_tier' => $tier], 'id = ?', [(int) $id]);
            Audit::log($this->uid(), 'admin_task_quota_tier_changed', ['id' => (int) $id, 'tier' => $tier]);
        }
        $this->respond(true, 'دستهٔ سهمیهٔ تسک ذخیره شد.', '/admin', [
            'category' => ['key' => $tier, 'label' => \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::TIERS[$tier]],
        ]);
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

    private function roleInput(): array
    {
        $v = $this->request->str('role', 20);
        return isset(Auth::ADMIN_ROLES[$v]) ? ['admin', $v] : ['user', null];
    }

    public function createUser()
    {
        $this->need('add_user');
        [$d, $err] = $this->userInput(null);
        if ($d === null) {
            $this->respond(false, (string) $err, '/admin');
        }
        $pass = (string) $this->request->input('password', '');
        if ($e = Validate::passwordError($pass)) {
            $this->respond(false, $e, '/admin');
        }
        [$role, $adminRole] = $this->isSuper() ? $this->roleInput() : ['user', null];
        $status = Validate::enum($this->request->input('status'), Auth::STATUSES, 'active');
        $id = DB::insert('users', $d + ['password_hash' => Auth::hash($pass), 'role' => $role, 'status' => $status, 'admin_role' => $adminRole]);
        \KarlixLaravel\Shared\Domain\AI\Services\Quota::ensure($id);          // v7.21: سهمیه‌ی پیش‌فرض هوش مصنوعی
        Audit::log($this->uid(), 'admin_user_created', ['id' => $id, 'role' => $role]);
        if ($role === 'user') {
            ProjectService::createSample($id);
        }
        $this->respond(true, 'کاربر ایجاد شد.', '/admin');
    }

    public function updateUser(string $id)
    {
        $this->need('edit_user');
        if(\KarlixLaravel\Shared\Core\Creator::protectedId((int)$id))$this->respond(false,\KarlixLaravel\Shared\Core\Creator::ENV_MESSAGE,'/admin');
        $target = UserModel::find((int) $id);
        if ($target === null || (int) $target['is_bot'] === 1) {
            $this->respond(false, 'کاربر یافت نشد.', '/admin');
        }
        if ($target['role'] === 'admin' && !$this->isSuper() && (int) $target['id'] !== $this->uid()) {
            $this->respond(false, 'فقط مدیر کل می‌تواند مدیران دیگر را ویرایش کند.', '/admin');
        }
        [$d, $err] = $this->userInput((int) $id);
        if ($d === null) {
            $this->respond(false, (string) $err, '/admin');
        }
        $pass = (string) $this->request->input('password', '');
        if ($pass !== '') {
            if ($e = Validate::passwordError($pass)) {
                $this->respond(false, $e, '/admin');
            }
            $d['password_hash'] = Auth::hash($pass);
        }
        // تغییر رمز یا موبایل (شناسه‌ی ورود) = تصاحب حساب؛ مدیر باید رمز فعلی خودش را دوباره وارد کند (step-up)
        $mobileChanged = $d['mobile'] !== (string) $target['mobile'];
        if ($pass !== '' || $mobileChanged) {
            $this->denyImpersonation('/admin');
            $me = UserModel::find($this->uid());
            $cur = (string) $this->request->input('admin_password', '');
            if ($cur === '' || $me === null || !Auth::verifyPassword($me,$cur)) {
                Audit::log($this->uid(), 'admin_reauth_failed', ['id' => (int) $id]);
                $this->respond(false, 'برای تغییر رمز یا موبایل کاربر، رمز عبور فعلی خودتان را درست وارد کنید.', '/admin');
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
        $this->respond(true, 'اطلاعات کاربر ذخیره شد.', '/admin');
    }

    public function setStatus(string $id)
    {
        $this->need('toggle_status');
        $status = Validate::enum($this->request->input('status'), Auth::STATUSES, '');
        $t = UserModel::find((int) $id);
        if ($status === '' || $t === null || (int) $t['is_bot'] === 1) {
            $this->respond(false, 'درخواست نامعتبر است.', '/admin');
        }
        if ((int) $t['id'] === $this->uid() || (int) $t['id'] === Auth::superAdminId() || ($t['role'] === 'admin' && !$this->isSuper())) {
            $this->respond(false, 'تغییر وضعیت این حساب مجاز نیست.', '/admin');
        }
        DB::update('users', ['status' => $status], 'id = ?', [(int) $id]);
        Audit::log($this->uid(), 'admin_user_status', ['id' => (int) $id, 'status' => $status]);
        $this->respond(true, 'وضعیت کاربر تغییر کرد.', '/admin');
    }

    public function deleteUser(string $id)
    {
        $this->need('delete_user');
        $t = UserModel::find((int) $id);
        if ($t === null || (int) $t['is_bot'] === 1) {
            $this->respond(false, 'کاربر یافت نشد.', '/admin');
        }
        if ((int) $t['id'] === $this->uid() || (int) $t['id'] === Auth::superAdminId() || ($t['role'] === 'admin' && !$this->isSuper())) {
            $this->respond(false, 'حذف این حساب مجاز نیست.', '/admin');
        }
        UserModel::deleteWithFiles((int) $id);
        Audit::log($this->uid(), 'admin_user_deleted', ['id' => (int) $id, 'mobile' => $t['mobile']]);
        $this->respond(true, 'کاربر و تمام داده‌هایش حذف شد.', '/admin');
    }

    public function userDetails(string $id)
    {
        $this->need('view_users');
        $this->rateLimit('admin_list', 120);
        $u = UserModel::find((int) $id);
        if ($u === null || (int) $u['is_bot'] === 1) {
            $this->fail('کاربر یافت نشد.', 404);
        }
        $uid = (int) $u['id'];
        $t = DB::one('SELECT COUNT(*) total, COALESCE(SUM(t.is_completed = 1),0) done, COALESCE(SUM(' . \KarlixLaravel\Shared\Persistence\Repositories\TaskModel::WAITING . '),0) review,
                COALESCE(SUM(t.is_completed = 0 AND ' . \KarlixLaravel\Shared\Persistence\Repositories\TaskModel::OVERDUE . '),0) late FROM tasks t WHERE t.assignee_id = ? AND t.blocked_at IS NULL', [$uid]) ?? [];
        $created = (int) DB::value('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND blocked_at IS NULL', [$uid]);
        $canEnter = Auth::adminCan('impersonate') && $u['role'] !== 'admin' && $u['status'] === 'active';
        $projects = [];
        foreach (DB::all('SELECT p.id, p.title, p.user_id, p.blocked_at, (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id AND pm.user_id <> p.user_id) + 1 AS members,
                (SELECT COUNT(*) FROM tasks x WHERE x.project_id = p.id AND x.assignee_id = ? AND x.blocked_at IS NULL) AS my_tasks
                FROM projects p WHERE p.user_id = ? OR p.id IN (SELECT project_id FROM project_members WHERE user_id = ?) ORDER BY p.blocked_at IS NOT NULL, p.title', [$uid, $uid, $uid]) as $p) {
            $creator = (int) $p['user_id'] === $uid;
            $pm = $creator ? null : DB::one('SELECT permissions, task_permissions, board_permissions, board_view_users FROM project_members WHERE project_id = ? AND user_id = ?', [(int) $p['id'], $uid]);
            $roles = \KarlixLaravel\Shared\Domain\Access::ROLES + ['custom' => \KarlixLaravel\Shared\Domain\Access::ROLE_CUSTOM];
            // تسک‌های کل پروژه (با دسترسی تحلیل) یا فقط تسک‌های خودش در همان پروژه
            $all = $creator || \KarlixLaravel\Shared\Domain\Access::projectCan((int) $p['id'], $uid, 'view_analytics');
            $projects[] = ['id' => pid('projects', $p['id']), 'title' => $p['title'], 'members' => (int) $p['members'], 'my_tasks' => (int) $p['my_tasks'], 'blocked' => $p['blocked_at'] !== null,
                'role' => $creator ? 'سازنده' : ($roles[\KarlixLaravel\Shared\Domain\Access::memberRole($pm ?? [])]['label'] ?? 'سفارشی'),
                'to' => $all ? '/tasks?scope=project&project=' . pid('projects', $p['id']) . '&status=all' : '/tasks?scope=mine&status=all&project=' . pid('projects', $p['id'])];
        }
        $last = $u['last_active_at'] ?? $u['last_login_at'] ?? null;
        $tiers = \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::TIERS;
        $canEditCategory = $this->isSuper() && Auth::adminCan('edit_user') && !Auth::isImpersonating();
        $quotas = ['ai' => null, 'storage' => null];
        if (Auth::adminCan('manage_ai_usage') || Auth::adminCan('manage_storage')) {
            $defaults = \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::forUser($uid);
            if (Auth::adminCan('manage_ai_usage')) {
                $quotas['ai'] = ['limits' => \KarlixLaravel\Shared\Domain\AI\Services\Quota::limits($uid),
                    'defaults' => array_intersect_key($defaults, array_flip(['daily', 'monthly', 'total']))];
            }
            if (Auth::adminCan('manage_storage')) {
                $quotas['storage'] = ['limits' => ['storage' => $u['storage_custom'] ? ($u['storage_limit_mb'] === null ? null : (int) $u['storage_limit_mb']) : $defaults['storage'],
                    'custom' => (bool) $u['storage_custom']], 'defaults' => ['storage' => $defaults['storage']], 'max' => \KarlixLaravel\Shared\Domain\StorageQuota::MAX_MB];
            }
        }
        $this->ok('', ['user' => [
            'id' => pid('users', $uid), 'name' => full_name($u), 'mobile' => $u['mobile'], 'email' => $u['email'], 'avatar' => avatar_url($u['avatar']),
            'role' => Auth::adminRole($u) ? Auth::ADMIN_ROLES[Auth::adminRole($u)]['label'] : 'کاربر', 'status' => $u['status'],
            'quotas' => $quotas,
            'category' => [
                'key' => $u['task_quota_tier'],
                'label' => $tiers[$u['task_quota_tier']],
                'options' => $canEditCategory ? $tiers : [],
            ],
            'created_fa' => jdate((string) $u['created_at']), 'last_active_fa' => $last ? jdate((string) $last) : null, 'last_active_ago' => $last ? time_ago((string) $last) : null,
            'last_login_fa' => $u['last_login_at'] ? jdate((string) $u['last_login_at']) : null,
            'tasks' => (int) ($t['total'] ?? 0), 'tasks_done' => (int) ($t['done'] ?? 0), 'tasks_review' => (int) ($t['review'] ?? 0), 'tasks_late' => (int) ($t['late'] ?? 0), 'tasks_created' => $created,
            'can_enter' => $canEnter, 'enter_why' => $canEnter ? null : ($u['role'] === 'admin' ? 'ورود به پنل مدیران ممکن نیست.' : 'فقط به پنل کاربران فعال می‌توان وارد شد.'),
        ], 'projects' => $projects]);
    }

    public function userTasks(string $id)
    {
        $this->need('view_users');
        $this->rateLimit('admin_list', 120);
        $uid = (int) $id;
        if (!DB::value('SELECT 1 FROM users WHERE id = ? AND is_bot = 0', [$uid])) {
            $this->fail('کاربر یافت نشد.', 404);
        }
        $per = (int) ($this->request->query['per'] ?? self::USERS_PER_PAGE[0]);
        $per = in_array($per, self::USERS_PER_PAGE, true) ? $per : self::USERS_PER_PAGE[0];
        $total = (int) DB::value('SELECT COUNT(*) FROM tasks WHERE assignee_id = ?', [$uid]);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, (int) ($this->request->query['page'] ?? 1)));
        $rows = DB::all('SELECT t.id, t.title, t.priority, t.priority_percent, t.is_completed, t.board_status, t.project_id, t.archived_at, t.blocked_at, t.due_date, t.created_at, t.share_token, p.title AS project_title
            FROM tasks t LEFT JOIN projects p ON p.id = t.project_id WHERE t.assignee_id = ? ORDER BY t.is_completed, t.created_at DESC, t.id DESC LIMIT ? OFFSET ?', [$uid, $per, ($page - 1) * $per]);
        $stl = static fn(array $x): array => \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::info($x['project_id'] !== null ? (int) $x['project_id'] : null, (string) $x['board_status']);
        $items = array_map(static fn($x) => ['title' => $x['title'], 'project' => $x['project_title'] ?? '—',
            'status' => $x['blocked_at'] ? 'مسدود' : ($x['archived_at'] ? 'آرشیو' : ($x['project_id'] !== null ? $stl($x)['label'] : ($x['is_completed'] ? 'انجام‌شده' : 'باز'))),
            'tone' => $x['blocked_at'] ? 'danger' : ($x['archived_at'] ? 'muted' : $stl($x)['tone']),
            'priority' => $x['priority_percent'] !== null ? fa_num((int) $x['priority_percent']) . '٪' : ['low' => 'کم', 'medium' => 'متوسط', 'high' => 'زیاد'][$x['priority']],
            'due_fa' => $x['due_date'] ? jdate($x['due_date'] . ' 00:00:00', false) : '—', 'late' => !$x['is_completed'] && $x['due_date'] && $x['due_date'] < date('Y-m-d'),
            'created_fa' => jdate((string) $x['created_at']),
            'to' => '/tasks?task=' . ($x['share_token'] ?: \KarlixLaravel\Shared\Persistence\Repositories\TaskModel::ensureShareToken((int) $x['id']))], $rows);
        $this->ok('', ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per]);
    }

}
