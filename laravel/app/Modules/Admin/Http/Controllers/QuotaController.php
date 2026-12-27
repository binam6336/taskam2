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


final class QuotaController extends AdminController
{
    public function aiUsage()
    {
        $this->need('manage_ai_usage');
        $this->rateLimit('admin_list', 60);
        $r = $this->request->query;
        $per = (int) ($r['per'] ?? self::USERS_PER_PAGE[1]);
        $per = in_array($per, self::USERS_PER_PAGE, true) ? $per : self::USERS_PER_PAGE[1];
        $f = isset(self::AI_FILTERS[$r['f'] ?? '']) ? (string) $r['f'] : 'all';
        $q = trim(mb_substr((string) ($r['q'] ?? ''), 0, 60));
        $categories = \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::settings();
        $p = \KarlixLaravel\Shared\Domain\AI\Services\Quota::periods();
        $lim = static function (string $col, string $k) use ($categories): string {
            $sqlValue = static fn(?int $limit): string => $limit === null ? 'NULL' : (string) $limit;
            return "CASE WHEN q.is_custom = 1 THEN q.$col WHEN u.task_quota_tier = 'special' THEN "
                . $sqlValue($categories['special'][$k]) . " WHEN u.task_quota_tier = 'professional' THEN "
                . $sqlValue($categories['professional'][$k]) . ' ELSE ' . $sqlValue($categories['normal'][$k]) . ' END';
        };
        $base = "FROM users u LEFT JOIN ai_quotas q ON q.user_id = u.id
            LEFT JOIN ai_usage_counters cd ON cd.user_id = u.id AND cd.period = ?
            LEFT JOIN ai_usage_counters cm ON cm.user_id = u.id AND cm.period = ?
            LEFT JOIN ai_usage_counters ct ON ct.user_id = u.id AND ct.period = 'total'";
        $sel = "u.id, u.pid, u.first_name, u.last_name, u.mobile, u.email, u.role, u.status, COALESCE(q.is_custom, 0) is_custom,
            COALESCE(cd.used, 0) d_used, COALESCE(cm.used, 0) m_used, COALESCE(ct.used, 0) t_used,
            " . $lim('daily_limit', 'daily') . ' d_lim, ' . $lim('monthly_limit', 'monthly') . ' m_lim, ' . $lim('total_limit', 'total') . ' t_lim';
        $params = [$p['daily'], $p['monthly']];
        $w = ['u.is_bot = 0'];
        $wp = [];
        if (\KarlixLaravel\Shared\Core\Search::tokens($q)) {
            [$qs, $qp] = \KarlixLaravel\Shared\Core\Search::sql(['u.first_name', 'u.last_name', 'u.mobile', 'u.email'], $q);
            $w[] = $qs;
            $wp = $qp;
        }
        $having = [
            'all' => '1', 'used' => 't_used > 0', 'custom' => 'is_custom = 1',
            'unlimited' => '(d_lim IS NULL AND m_lim IS NULL AND t_lim IS NULL)',
            'full' => '((d_lim IS NOT NULL AND d_used >= d_lim) OR (m_lim IS NOT NULL AND m_used >= m_lim) OR (t_lim IS NOT NULL AND t_used >= t_lim))',
            'near' => '((d_lim > 0 AND d_used >= d_lim * 0.8) OR (m_lim > 0 AND m_used >= m_lim * 0.8) OR (t_lim > 0 AND t_used >= t_lim * 0.8))',
        ][$f];
        $sql = 'SELECT ' . $sel . ' ' . $base . ' WHERE ' . implode(' AND ', $w) . ' HAVING ' . $having;
        $all = array_merge($params, $wp);
        $total = (int) DB::value('SELECT COUNT(*) FROM (' . $sql . ') x', $all);
        $pages = max(1, (int) ceil($total / $per));
        $pg = max(1, min($pages, (int) ($r['page'] ?? 1)));
        $rows = DB::all($sql . ' ORDER BY t_used DESC, u.id DESC LIMIT ' . $per . ' OFFSET ' . (($pg - 1) * $per), $all);
        $sum = DB::one("SELECT COALESCE(SUM(CASE WHEN period = ? THEN used END), 0) d, COALESCE(SUM(CASE WHEN period = ? THEN used END), 0) m,
            COALESCE(SUM(CASE WHEN period = 'total' THEN used END), 0) t, COUNT(DISTINCT CASE WHEN period = ? AND used > 0 THEN user_id END) active
            FROM ai_usage_counters", [$p['daily'], $p['monthly'], $p['daily']]);
        $this->view('admin/ai_usage', [
            'rows' => $rows, 'total' => $total, 'pg' => $pg, 'pages' => $pages, 'per' => $per, 'perOptions' => self::USERS_PER_PAGE,
            'f' => $f, 'filters' => self::AI_FILTERS, 'q' => $q, 'sum' => $sum, 'month' => \KarlixLaravel\Shared\Domain\AI\Services\Common::now()['jalali_month'],
            'supportUnread' => SupportModel::unreadForAdmin(),
        ], ['title' => 'میزان مصرف', 'page' => 'admin-ai-usage'], 'admin');
    }

    private function aiLimits(): array
    {
        $out = [];
        foreach (['daily', 'monthly', 'total'] as $k) {
            if ($this->request->input($k . '_unlimited')) {
                $out[$k] = null;
                continue;
            }
            $v = str_replace([',', '٬', ' '], '', strtr((string) $this->request->input($k, ''), ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
            if (!preg_match('/^\d{1,12}$/', $v)) {
                $this->fail('سقف ' . \KarlixLaravel\Shared\Domain\AI\Services\Quota::KINDS[$k] . ' باید عدد صحیح (توکن) یا «نامحدود» باشد.');
            }
            $out[$k] = (int) $v;
        }
        return $out;
    }

    private function storageLimit(): ?int
    {
        if ($this->request->input('storage_unlimited')) {
            return null;
        }
        $v = strtr(trim((string) $this->request->input('storage', '')), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
        if (!preg_match('/^\d{1,10}$/', $v) || (float) $v > \KarlixLaravel\Shared\Domain\StorageQuota::MAX_MB) {
            $this->fail('سقف فضای ذخیره‌سازی باید عدد صحیح نامنفی بر حسب مگابایت یا «نامحدود» باشد.');
        }
        return (int) $v;
    }

    public function aiDefaults()
    {
        $this->need('manage_ai_usage');
        $this->respond(false, 'پیش‌فرض‌ها از صفحهٔ دسته‌بندی کاربران ویرایش می‌شوند.', '/admin/user-categories/defaults');
    }

    public function aiQuota(string $user)
    {
        $this->need('manage_ai_usage');
        $this->rateLimit('admin_ai_quota', 30);
        $uid = (int) $user;
        if (!DB::value('SELECT id FROM users WHERE id = ? AND is_bot = 0', [$uid])) {
            $this->fail('کاربر یافت نشد.', 404);
        }
        $reset = (string) $this->request->input('reset', '') === '1';
        $lim = $reset ? null : $this->aiLimits();
        \KarlixLaravel\Shared\Domain\AI\Services\Quota::setUser($uid, $lim, $this->uid());
        Audit::log($this->uid(), 'ai_quota_user', ['user' => $uid] + ($lim ?? ['reset' => true]));
        $this->respond(true, $reset ? 'سهمیه‌ی کاربر به پیش‌فرض برگشت.' : 'سهمیه‌ی کاربر ذخیره شد؛ سوابق مصرف دست نخورد.', '/admin/ai-usage');
    }

    public function storageUserSave(string $user)
    {
        $this->need('manage_storage');
        $this->rateLimit('admin_storage_quota', 30);
        if (!DB::value('SELECT id FROM users WHERE id = ?', [(int) $user])) { $this->fail('کاربر یافت نشد.', 404); }
        $reset = (bool) $this->request->input('reset');
        \KarlixLaravel\Shared\Domain\StorageQuota::setUser((int) $user, $reset ? null : $this->storageLimit(), !$reset);
        $this->respond(true, 'سقف مشترک کاربر ذخیره شد.', '/admin/storage/users/' . pid('users', (int) $user));
    }

    public function storageDefaults()
    {
        $this->need('manage_storage');
        $this->respond(false, 'پیش‌فرض‌ها از صفحهٔ دسته‌بندی کاربران ویرایش می‌شوند.', '/admin/user-categories/defaults');
    }

    public function storageUsers()
    {
        $this->need('manage_storage');
        $this->rateLimit('admin_list', 60);
        $q = trim($this->request->str('q', 60));
        [$where, $params] = \KarlixLaravel\Shared\Core\Search::sql(['u.first_name', 'u.last_name', 'u.mobile'], $q);
        $where = 'u.is_bot = 0' . ($where ? ' AND ' . $where : '');
        $total = (int) DB::value('SELECT COUNT(*) FROM users u WHERE ' . $where, $params);
        $pages = max(1, (int) ceil($total / 30));
        $pg = max(1, min($pages, (int) ($this->request->query['page'] ?? 1)));
        $rows = DB::all('SELECT u.id, u.pid, u.first_name, u.last_name, u.mobile, (SELECT COUNT(*) FROM projects p WHERE p.user_id = u.id) project_count FROM users u WHERE ' . $where . ' ORDER BY u.id DESC LIMIT 30 OFFSET ' . (($pg - 1) * 30), $params);
        $this->view('admin/storage', ['mode' => 'users', 'rows' => $rows, 'pg' => $pg, 'pages' => $pages, 'q' => $q], ['title' => 'فضای ذخیره‌سازی', 'page' => 'admin-storage'], 'admin');
    }

    public function storageProjects(string $user)
    {
        $this->need('manage_storage');
        $this->rateLimit('admin_list', 60);
        $owner = UserModel::find((int) $user);
        if (!$owner) { $this->fail('کاربر یافت نشد.', 404); }
        $total = (int) DB::value('SELECT COUNT(*) FROM projects WHERE user_id = ?', [(int) $user]);
        $pages = max(1, (int) ceil($total / 30));
        $pg = max(1, min($pages, (int) ($this->request->query['page'] ?? 1)));
        $rows = DB::all('SELECT id, pid, title, blocked_at FROM projects WHERE user_id = ? ORDER BY id DESC LIMIT 30 OFFSET ' . (($pg - 1) * 30), [(int) $user]);
        foreach ($rows as &$row) { $row['storage'] = \KarlixLaravel\Shared\Domain\StorageQuota::status((int) $row['id']); }
        unset($row);
        $this->view('admin/storage', ['mode' => 'projects', 'rows' => $rows, 'owner' => $owner, 'pg' => $pg, 'pages' => $pages], ['title' => 'فضای پروژه‌ها', 'page' => 'admin-storage'], 'admin');
    }

    public function storageProject(string $project)
    {
        $this->need('manage_storage');
        $this->rateLimit('admin_list', 60);
        $p = DB::one('SELECT * FROM projects WHERE id = ?', [(int) $project]);
        if (!$p) { $this->fail('پروژه یافت نشد.', 404); }
        $this->view('admin/storage', ['mode' => 'quota', 'project' => $p, 'storage' => \KarlixLaravel\Shared\Domain\StorageQuota::status((int) $project)], ['title' => 'سقف فضای پروژه', 'page' => 'admin-storage'], 'admin');
    }

    public function storageSave(string $project)
    {
        $this->need('manage_storage');
        $this->rateLimit('admin_storage_quota', 30);
        if (!DB::value('SELECT id FROM projects WHERE id = ?', [(int) $project])) { $this->fail('پروژه یافت نشد.', 404); }
        $limit = $this->storageLimit();
        \KarlixLaravel\Shared\Domain\StorageQuota::setLimit((int) $project, $limit);
        Audit::log($this->uid(), 'project_storage_quota', ['project_id' => (int) $project, 'storage_mb' => $limit]);
        $this->respond(true, 'سقف فضای پروژه ذخیره شد.', '/admin/storage/projects/' . pid('projects', (int) $project));
    }

}
