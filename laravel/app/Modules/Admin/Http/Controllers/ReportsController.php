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


final class ReportsController extends AdminController
{
    public function analysis()
    {
        $this->need('view_analysis');
        $c = static fn(string $sql): int => (int) DB::value($sql);
        $notSample = 'NOT EXISTS (SELECT 1 FROM projects sp WHERE sp.id = t.project_id AND sp.is_sample = 1)';
        $tw = 't.blocked_at IS NULL AND ' . $notSample;
        $stats = [
            'users' => UserModel::counts(),
            // DATA-008 (v7.7): همان دامنه‌ی پنل کاربر = بدون تسک‌های مسدود و بدون پروژه‌های نمونه (مثل کارت «پروژه‌ها»)؛ مسدودها جدا شمرده می‌شوند
            'tasks' => array_map('intval', DB::one("SELECT COUNT(*) total, COALESCE(SUM(t.is_completed = 1),0) done, COALESCE(SUM(" . \KarlixLaravel\Shared\Persistence\Repositories\TaskModel::WAITING . "),0) waiting,
                COALESCE(SUM(" . \KarlixLaravel\Shared\Persistence\Repositories\TaskModel::UNDELIVERED . "),0) open, COALESCE(SUM(t.priority = 'high'),0) high, COALESCE(SUM(t.priority = 'medium'),0) medium, COALESCE(SUM(t.priority = 'low'),0) low
                FROM tasks t WHERE $tw") ?? []) + ['blocked' => $c('SELECT COUNT(*) FROM tasks t WHERE t.blocked_at IS NOT NULL AND ' . $notSample)],
            'misc' => ['notes' => $c('SELECT COUNT(*) FROM task_notes'), 'texts' => $c('SELECT COUNT(*) FROM texts'), 'projects' => $c('SELECT COUNT(*) FROM projects WHERE is_sample = 0'), 'members' => $c('SELECT COUNT(*) FROM project_members'), 'messages' => $c('SELECT COUNT(*) FROM chat_messages'), 'tokens' => $c('SELECT COUNT(*) FROM api_tokens WHERE is_active = 1'), 'support_open' => $c("SELECT COUNT(*) FROM support_tickets WHERE status <> 'closed'")],
        ];
        $days = [];
        $tk = array_column(DB::all("SELECT DATE(t.created_at) d, COUNT(*) c FROM tasks t WHERE $tw AND t.created_at >= (CURDATE() - INTERVAL 13 DAY) GROUP BY DATE(t.created_at)"), 'c', 'd');
        $us = array_column(DB::all('SELECT DATE(created_at) d, COUNT(*) c FROM users WHERE is_bot = 0 AND created_at >= (CURDATE() - INTERVAL 13 DAY) GROUP BY DATE(created_at)'), 'c', 'd');
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $days['labels'][] = \KarlixLaravel\Shared\Core\Jalali::md($d);
            $days['tasks'][] = (int) ($tk[$d] ?? 0);
            $days['users'][] = (int) ($us[$d] ?? 0);
        }
        $topUsers = DB::all("SELECT u.id, u.first_name, u.last_name, u.mobile, u.avatar, COUNT(t.id) cnt, COALESCE(SUM(t.is_completed = 1),0) done FROM users u INNER JOIN tasks t ON t.assignee_id = u.id AND $tw WHERE u.is_bot = 0 GROUP BY u.id, u.first_name, u.last_name, u.mobile, u.avatar ORDER BY cnt DESC LIMIT 8");
        $topProjects = DB::all('SELECT p.id, p.title, p.profile_image, (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id AND pm.user_id <> p.user_id) + 1 members, COUNT(t.id) tasks FROM projects p LEFT JOIN tasks t ON t.project_id = p.id AND t.blocked_at IS NULL WHERE p.is_sample = 0 AND p.blocked_at IS NULL GROUP BY p.id, p.title, p.profile_image ORDER BY tasks DESC, members DESC LIMIT 8');
        // لیبل‌های هم‌نام کاربران مختلف (مثل لیبل‌های پیش‌فرض) با هم جمع می‌شوند ولی تعداد کاربرانشان هم نمایش داده می‌شود
        $topSubjects = DB::all("SELECT s.title, COUNT(t.id) cnt, COUNT(DISTINCT s.user_id) users FROM subjects s INNER JOIN tasks t ON t.subject_id = s.id AND $tw GROUP BY s.title ORDER BY cnt DESC LIMIT 8");
        $chatSec = [
            'configured' => Crypto::configured(),
            'total' => (int) DB::value('SELECT COUNT(*) FROM chat_messages'),
            'enc' => (int) DB::value("SELECT COUNT(*) FROM chat_messages WHERE message LIKE 'enc:v1:%'"),
            'plain' => (int) DB::value("SELECT COUNT(*) FROM chat_messages WHERE (message <> '' AND message NOT LIKE 'enc:v1:%') OR (attachment_name IS NOT NULL AND attachment_name <> '' AND attachment_name NOT LIKE 'enc:v1:%')"),
            'contentPending' => \KarlixLaravel\Shared\Core\ContentCipher::pending(),
            'isSuper' => Auth::adminCan('chat_encrypt'),
        ];
        $audit = DB::all('SELECT a.action, a.ip, a.created_at, a.details, u.first_name, u.last_name, u.mobile FROM audit_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 15');
        $this->view('admin/analysis', compact('stats', 'days', 'topUsers', 'topProjects', 'topSubjects', 'audit', 'chatSec') + ['supportUnread' => SupportModel::unreadForAdmin()], ['title' => 'تحلیل سیستم', 'page' => 'admin-analysis'], 'admin');
    }

    public function panelDocs()
    {
        $this->need('view_panel_docs');
        $this->view('admin/panel_docs', ['cards' => \KarlixLaravel\Modules\Admin\Services\PanelDocs::cards(), 'supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => 'مستندات پنل', 'page' => 'admin-panel-docs'], 'admin');
    }

}
