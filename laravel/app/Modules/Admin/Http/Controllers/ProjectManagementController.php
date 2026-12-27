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


final class ProjectManagementController extends AdminController
{
    public function listing(string $kind)
    {
        $this->need('view_analysis');
        if (!isset(self::LISTS[$kind])) {
            $this->abort(404);
        }
        $this->rateLimit('admin_list', 60);
        $r = $this->request->query;
        $per = (int) ($r['per'] ?? Session::get('admin_users_per', self::USERS_PER_PAGE[0]));
        $per = in_array($per, self::USERS_PER_PAGE, true) ? $per : self::USERS_PER_PAGE[0];
        if (isset($r['per'])) {
            Session::put('admin_users_per', $per);
        }
        $q = trim(mb_substr((string) ($r['q'] ?? ''), 0, 100));
        $filters = [
            'tasks' => ['all' => 'همه', 'open' => 'باز', 'review' => 'منتظر تأیید', 'done' => 'انجام‌شده', 'blocked' => 'مسدود'],
            'projects' => ['all' => 'همه', 'active' => 'فعال', 'blocked' => 'مسدود'],
        ][$kind];
        $st = isset($filters[$r['status'] ?? '']) ? (string) $r['status'] : 'all';
        $w = [];
        $p = [];
        $like = DB::like($q);
        if ($kind === 'tasks') {
            $base = 'FROM tasks t LEFT JOIN projects p ON p.id = t.project_id LEFT JOIN users ua ON ua.id = t.assignee_id LEFT JOIN users uc ON uc.id = t.user_id';
            $w[] = ['all' => '1', 'open' => 't.is_completed = 0 AND t.blocked_at IS NULL', 'review' => "t.board_status = 'review' AND t.is_completed = 0 AND t.blocked_at IS NULL", 'done' => 't.is_completed = 1 AND t.blocked_at IS NULL', 'blocked' => 't.blocked_at IS NOT NULL'][$st];
            if ($q !== '') {
                [$qs, $qp] = \KarlixLaravel\Shared\Core\Search::sql(['t.title', 'p.title', "CONCAT(ua.first_name, ' ', ua.last_name)"], $q);
                $w[] = $qs;
                $p = array_merge($p, $qp);
            }
            $sel = "SELECT t.id, t.title, t.priority, t.priority_percent, t.is_completed, t.board_status, t.project_id, t.archived_at, t.blocked_at, t.due_date, t.due_time, t.created_at, t.completed_at,
                    p.title AS project_title, ua.first_name AS a_first, ua.last_name AS a_last, uc.first_name AS c_first, uc.last_name AS c_last $base";
            $order = 't.created_at DESC, t.id DESC';
        } elseif ($kind === 'projects') {
            $base = 'FROM projects p LEFT JOIN users u ON u.id = p.user_id';
            $w[] = 'p.is_sample = 0';                        // پروژه‌های نمونه‌ی خودکار ثبت‌نام شمرده نمی‌شوند
            $w[] = ['all' => '1', 'active' => 'p.blocked_at IS NULL', 'blocked' => 'p.blocked_at IS NOT NULL'][$st];
            if ($q !== '') {
                [$qs, $qp] = \KarlixLaravel\Shared\Core\Search::sql(['p.title', "CONCAT(u.first_name, ' ', u.last_name)"], $q);
                $w[] = $qs;
                $p = array_merge($p, $qp);
            }
            $sel = "SELECT p.id, p.title, p.priority_type, p.blocked_at, p.created_at, p.max_members, u.first_name, u.last_name,
                    (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id AND pm.user_id <> p.user_id) + 1 AS members,
                    (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.blocked_at IS NULL) AS tasks,
                    (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.blocked_at IS NULL AND t.is_completed = 1) AS done $base";
            $order = 'p.created_at DESC, p.id DESC';
        }
        $where = ' WHERE ' . implode(' AND ', $w);
        $total = (int) DB::value('SELECT COUNT(*) ' . $base . $where, $p);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, (int) ($r['page'] ?? 1)));
        $rows = DB::all($sel . $where . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?', array_merge($p, [$per, ($page - 1) * $per]));
        [$title, $icon] = self::LISTS[$kind];
        $this->view('admin/list', ['kind' => $kind, 'rows' => $rows, 'total' => $total, 'pg' => $page, 'pages' => $pages, 'per' => $per, 'perOptions' => self::USERS_PER_PAGE,
            'q' => $q, 'status' => $st, 'filters' => $filters, 'heading' => $title, 'icon' => $icon, 'supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => $title, 'page' => 'admin-analysis'], 'admin');
    }

    public function projectInfo(string $id)
    {
        $this->need('view_analysis');
        $this->rateLimit('admin_list', 120);
        $p = DB::one('SELECT p.id, p.title, p.description, p.priority_type, p.max_members, p.blocked_at, p.created_at, p.user_id, u.first_name, u.last_name, u.mobile, u.avatar, u.role, u.status
            FROM projects p LEFT JOIN users u ON u.id = p.user_id WHERE p.id = ?', [(int) $id]);
        if ($p === null) {
            $this->fail('پروژه یافت نشد.', 404);
        }
        $cnt = DB::one('SELECT COUNT(*) total, COALESCE(SUM(is_completed = 1 AND blocked_at IS NULL),0) done, COALESCE(SUM(blocked_at IS NOT NULL),0) blocked FROM tasks WHERE project_id = ?', [(int) $id]) ?? [];
        $this->ok('', ['project' => [
            'id' => pid('projects', $p['id']), 'title' => $p['title'], 'description' => $p['description'], 'created_fa' => jdate((string) $p['created_at']),
            'creator' => full_name($p), 'creator_mobile' => $p['mobile'], 'creator_avatar' => avatar_url($p['avatar']), 'creator_id' => (int) $p['user_id'],
            // «ورود به پروژه»: با نقش مدیر وارد پنل سازنده و صفحه‌ی پروژه‌ها (همین پروژه برجسته)
            'can_enter' => Auth::adminCan('impersonate') && $p['role'] !== 'admin' && $p['status'] === 'active',
            'enter_why' => $p['role'] === 'admin' ? 'سازنده‌ی این پروژه مدیر است؛ ورود به پنل مدیران ممکن نیست.' : ($p['status'] !== 'active' ? 'حساب سازنده‌ی این پروژه فعال نیست.' : null),
            'priority_type' => $p['priority_type'] === 'percent' ? 'درصدی' : 'دسته‌ای (کم/متوسط/زیاد)', 'is_blocked' => $p['blocked_at'] !== null,
            'members' => (int) DB::value('SELECT COUNT(*) FROM project_members pm JOIN projects p ON p.id = pm.project_id WHERE pm.project_id = ? AND pm.user_id <> p.user_id', [(int) $id]) + 1, 'max_members' => (int) $p['max_members'],
            'tasks' => (int) ($cnt['total'] ?? 0), 'tasks_done' => (int) ($cnt['done'] ?? 0), 'tasks_blocked' => (int) ($cnt['blocked'] ?? 0),
        ]]);
    }

    public function projectPart(string $id, string $part)
    {
        $this->need('view_analysis');
        $this->rateLimit('admin_list', 120);
        $pid = (int) $id;
        if (!in_array($part, ['members', 'tasks'], true) || !DB::value('SELECT 1 FROM projects WHERE id = ?', [$pid])) {
            $this->fail('یافت نشد.', 404);
        }
        $per = (int) ($this->request->query['per'] ?? self::USERS_PER_PAGE[0]);
        $per = in_array($per, self::USERS_PER_PAGE, true) ? $per : self::USERS_PER_PAGE[0];
        if ($part === 'members') {
            $total = (int) DB::value('SELECT COUNT(*) FROM project_members pm JOIN projects p ON p.id = pm.project_id WHERE pm.project_id = ? AND pm.user_id <> p.user_id', [$pid]) + 1;
            $pages = max(1, (int) ceil($total / $per));
            $page = min($pages, max(1, (int) ($this->request->query['page'] ?? 1)));
            // سازنده اول، بعد اعضا به ترتیب عضویت
            $rows = DB::all("SELECT * FROM (
                    SELECT u.id, u.first_name, u.last_name, u.mobile, u.avatar, p.created_at AS added_at, 1 AS is_creator, NULL AS permissions, NULL AS task_permissions, NULL AS board_permissions, NULL AS board_view_users,
                        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.assignee_id = u.id AND t.blocked_at IS NULL) AS tasks
                    FROM projects p JOIN users u ON u.id = p.user_id WHERE p.id = ?
                    UNION ALL
                    SELECT u.id, u.first_name, u.last_name, u.mobile, u.avatar, pm.added_at, 0, pm.permissions, pm.task_permissions, pm.board_permissions, pm.board_view_users,
                        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = pm.project_id AND t.assignee_id = u.id AND t.blocked_at IS NULL)
                    FROM project_members pm JOIN users u ON u.id = pm.user_id JOIN projects pp ON pp.id = pm.project_id WHERE pm.project_id = ? AND pm.user_id <> pp.user_id) x
                ORDER BY is_creator DESC, added_at, id LIMIT ? OFFSET ?", [$pid, $pid, $per, ($page - 1) * $per]);
            $roles = \KarlixLaravel\Shared\Domain\Access::ROLES + ['custom' => \KarlixLaravel\Shared\Domain\Access::ROLE_CUSTOM];
            $items = array_map(static fn($m) => ['name' => full_name($m), 'mobile' => $m['mobile'], 'avatar' => avatar_url($m['avatar']), 'added_fa' => jdate((string) $m['added_at']),
                'role' => $m['is_creator'] ? 'سازنده' : ($roles[\KarlixLaravel\Shared\Domain\Access::memberRole($m)]['label'] ?? 'سفارشی'), 'tasks' => (int) $m['tasks'], 'is_creator' => (bool) $m['is_creator']], $rows);
        } else {
            $total = (int) DB::value('SELECT COUNT(*) FROM tasks WHERE project_id = ?', [$pid]);
            $pages = max(1, (int) ceil($total / $per));
            $page = min($pages, max(1, (int) ($this->request->query['page'] ?? 1)));
            $rows = DB::all('SELECT t.id, t.title, t.priority, t.priority_percent, t.is_completed, t.board_status, t.archived_at, t.blocked_at, t.due_date, t.created_at, ua.first_name, ua.last_name
                FROM tasks t LEFT JOIN users ua ON ua.id = t.assignee_id WHERE t.project_id = ? ORDER BY t.created_at DESC, t.id DESC LIMIT ? OFFSET ?', [$pid, $per, ($page - 1) * $per]);
            $stl = static fn(array $t): array => \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::info($pid, (string) $t['board_status']);
            $items = array_map(static fn($t) => ['title' => $t['title'], 'assignee' => $t['first_name'] !== null ? full_name($t) : '—',
                'status' => $t['blocked_at'] ? 'مسدود' : ($t['archived_at'] ? 'آرشیو' : $stl($t)['label']),
                'tone' => $t['blocked_at'] ? 'danger' : ($t['archived_at'] ? 'muted' : $stl($t)['tone']),
                'priority' => $t['priority_percent'] !== null ? fa_num((int) $t['priority_percent']) . '٪' : ['low' => 'کم', 'medium' => 'متوسط', 'high' => 'زیاد'][$t['priority']],
                'due_fa' => $t['due_date'] ? jdate($t['due_date'] . ' 00:00:00', false) : '—', 'late' => !$t['is_completed'] && $t['due_date'] && $t['due_date'] < date('Y-m-d'),
                'created_fa' => jdate((string) $t['created_at'])], $rows);
        }
        $this->ok('', ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per]);
    }

}
