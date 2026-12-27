<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Tasks\Http\Controllers;

use KarlixLaravel\Shared\Http\Controllers\Controller;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Pid;
use KarlixLaravel\Shared\Files\Uploader;
use KarlixLaravel\Shared\Core\Validate;
use KarlixLaravel\Shared\Persistence\Repositories\NoteModel;
use KarlixLaravel\Shared\Persistence\Repositories\ProjectModel;
use KarlixLaravel\Shared\Persistence\Repositories\SubjectModel;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;
use KarlixLaravel\Shared\Domain\Tasks\Services\Priority;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskHistory;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService;
use KarlixLaravel\Shared\Domain\AI\Services\Assistant;

final class TaskController extends Controller
{
    private const PER_PAGE = 15;

    public function index()
    {
        $uid = $this->uid();
        $r = $this->request;
        $scope = $r->query['scope'] ?? 'mine';
        $scope = in_array($scope, ['others', 'project'], true) ? $scope : 'mine';
        $statusQ = (string) ($r->query['status'] ?? 'open');
        $done = $statusQ === 'done';
        $q = trim((string) ($r->query['q'] ?? ''));
        $page = max(1, (int) ($r->query['page'] ?? 1));
        $sort = (string) ($r->query['sort'] ?? 'smart');
        $sort = isset(TaskModel::SORTS[$sort]) ? $sort : 'smart';      // پیش‌فرض هوشمند: عقب‌افتاده، امروز، پیش رو
        $when = (string) ($r->query['when'] ?? '');
        $when = in_array($when, ['overdue', 'today', 'tomorrow'], true) || Validate::date($when) !== null ? $when : '';
        $prio = in_array($r->query['prio'] ?? '', ['high', 'low'], true) ? (string) $r->query['prio'] : '';
        $proj = max(0, (int) ($r->query['project'] ?? 0));
        $label = max(0, (int) ($r->query['label'] ?? 0));   // فیلتر لیبل (از کارت لیبل در صفحه‌ی لیبل‌ها)
        // «تسک‌های پروژه» (آمدن از کارت‌ها و عملکرد اعضای «تحلیل پروژه»): فقط با دسترسی مشاهده‌ی تحلیل همان پروژه
        $projScope = null;
        $assignee = 0;
        if ($scope === 'project') {
            $pr = $proj > 0 ? ProjectModel::find($proj) : null;
            if ($pr === null || !Access::isProjectMember($proj, $uid) || !Access::projectCan($proj, $uid, 'view_analytics')) {
                $this->flash('دسترسی مشاهده‌ی همه‌ی تسک‌های این پروژه را ندارید.', 'error');
                $this->redirect('/tasks');
            }
            $assignee = max(0, (int) ($r->query['assignee'] ?? 0));
            $an = $assignee > 0 ? DB::one('SELECT first_name, last_name FROM users WHERE id = ?', [$assignee]) : null;
            if ($an === null) {
                $assignee = 0;
            }
            $projScope = ['id' => Pid::of('projects', $proj), 'title' => $pr['title'], 'assignee' => $assignee, 'assignee_name' => $an ? full_name($an) : null];
        }
        // «همه» (باز و انجام‌شده با هم): تب همه، و کارت‌های «کل تسک‌ها»/«اولویت زیاد» پیشخوان
        $completed = $statusQ === 'all' ? null : $done;
        // فیلتر سریع جریان کار: review = «منتظر تأیید من» (تسک‌هایی که می‌توانم تأیید کنم)، rework = «برگشت‌خورده برای اصلاح» (مسئولش منم)
        $flow = in_array($r->query['flow'] ?? '', ['review', 'rework'], true) ? (string) $r->query['flow'] : '';
        $filters = ['q' => $q, 'sort' => $sort, 'when' => $when, 'prio' => $prio, 'project' => $proj, 'assignee' => $assignee, 'label' => $label, 'flow' => $flow];
        $flowIds = $flow !== '' ? array_map(static fn($x) => (int) $x['id'], BoardService::waiting($uid, 500)[$flow]) : null;
        if ($flowIds !== null) {
            $filters['ids'] = $flowIds;
        }
        $res = TaskModel::paginate($uid, $scope, $completed, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $filters);
        $pages = max(1, (int) ceil($res['total'] / self::PER_PAGE));
        foreach ($res['rows'] as &$t) {
            $t['can'] = TaskService::effective($t, $uid);
        }
        unset($t);

        if ($projScope !== null) {
            $pc = DB::one('SELECT COUNT(*) total, COALESCE(SUM(is_completed = 1),0) done FROM tasks WHERE project_id = ? AND blocked_at IS NULL' . ($assignee ? ' AND assignee_id = ?' : ''), $assignee ? [$proj, $assignee] : [$proj]);
            $projScope['counts'] = ['all' => (int) $pc['total'], 'done' => (int) $pc['done'], 'open' => (int) $pc['total'] - (int) $pc['done']];
            $projScope['status'] = $completed === null ? 'all' : ($done ? 'done' : 'open');
        }
        $wf = BoardService::waiting($uid, 500);
        $flowCounts = ['review' => count($wf['review']), 'rework' => count($wf['rework'])];
        $counts = [
            // «وظایف من» شامل تسک‌های گروه‌هایی که عضوشان هستم (v5.10)
            'mine_open'   => (int) DB::value('SELECT COUNT(*) FROM tasks t WHERE ' . TaskModel::mine($uid) . ' AND t.is_completed = 0 AND t.blocked_at IS NULL', [$uid]),
            'mine_done'   => (int) DB::value('SELECT COUNT(*) FROM tasks t WHERE ' . TaskModel::mine($uid) . ' AND t.is_completed = 1 AND t.blocked_at IS NULL', [$uid]),
            'others_open' => (int) DB::value('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND (assignee_id IS NULL OR assignee_id <> ?) AND is_completed = 0 AND blocked_at IS NULL', [$uid, $uid]),
            'others_done' => (int) DB::value('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND (assignee_id IS NULL OR assignee_id <> ?) AND is_completed = 1 AND blocked_at IS NULL', [$uid, $uid]),
            // «در جریان» جدا از «منتظر تأیید»: کار تحویل‌داده‌شده دیگر کار مسئول نیست (v5.4)
            'mine_review' => (int) DB::value('SELECT COUNT(*) FROM tasks t WHERE ' . TaskModel::mine($uid) . " AND t.is_completed = 0 AND t.blocked_at IS NULL AND t.project_id IS NOT NULL AND t.archived_at IS NULL AND t.board_status = 'review'", [$uid]),
            'others_review' => (int) DB::value("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND (assignee_id IS NULL OR assignee_id <> ?) AND is_completed = 0 AND blocked_at IS NULL AND project_id IS NOT NULL AND archived_at IS NULL AND board_status = 'review'", [$uid, $uid]),
        ];

        // نمای اشتراکی: /tasks?task=<token>
        $shared = null;
        $tok = Validate::shareToken((string) ($r->query['task'] ?? ''));
        if ($tok !== null) {
            $t = TaskModel::findByToken($tok, $uid);
            if ($t !== null && TaskService::canViewShared($t, $uid)) {
                TaskService::markMentionsSeen((int) $t['id'], $uid);
                $shared = $this->detail($t, $uid);
            } else {
                // خطای دسترسی و بازگشت به تسک‌های خود کاربر
                $this->flash($t === null ? 'لینک تسک نامعتبر است.' : 'شما اجازه‌ی مشاهده‌ی این تسک را ندارید.', 'error');
                $this->redirect('/tasks');
            }
        }

        $this->view('tasks/index', [
            'tasks' => $res['rows'], 'total' => $res['total'], 'page' => $page, 'pages' => $pages,
            'scope' => $scope, 'done' => $done, 'statusAll' => $completed === null, 'q' => $q, 'counts' => $counts, 'filters' => $filters,
            'dueDates' => TaskModel::dueDates($uid, $scope, $completed, $proj), 'projScope' => $projScope,
            'subjects' => SubjectModel::forUser($uid),
            'projects' => ProjectModel::forUser($uid),
            'assignees' => self::assigneeOptions($uid),
            'shared' => $shared,
            'flowCounts' => $flowCounts,
            'blockedCount' => \KarlixLaravel\Shared\Domain\BlockService::list('task', $uid, 1)['total'],
        ], ['title' => 'تسک‌ها', 'page' => 'tasks']);
    }

    /** گزینه‌های مسئول: خودم + همکاران + هم‌پروژه‌ای‌ها (فرم تسک در صفحه‌ی تسک‌ها و برد). */
    public static function assigneeOptions(int $uid): array
    {
        $rows = DB::all("SELECT DISTINCT u.id, u.first_name, u.last_name, u.mobile, u.avatar FROM users u
            WHERE u.status = 'active' AND u.is_bot = 0 AND u.id <> ? AND (
              u.id IN (SELECT c.colleague_user_id FROM colleagues c WHERE c.user_id = ? AND " . Access::approvedSql('c') . ")
              OR u.id IN (SELECT pm2.user_id FROM project_members pm2 WHERE pm2.project_id IN (SELECT project_id FROM project_members WHERE user_id = ?))
            ) ORDER BY u.first_name, u.last_name", [$uid, $uid, $uid]);
        $me = DB::one('SELECT id, first_name, last_name, mobile, avatar FROM users WHERE id = ?', [$uid]);
        array_unshift($rows, $me + ['is_me' => true]);
        Pid::prime('users', array_column($rows, 'id'));
        return array_map(static fn($u) => ['id' => Pid::of('users', $u['id']), 'name' => full_name($u) . (!empty($u['is_me']) ? ' (خودم)' : ''), 'avatar' => avatar_url($u['avatar'])], $rows);
    }

    /** ساختار کامل برای مودال جزئیات. */
    private function detail(array $t, int $uid): array
    {
        $can = TaskService::effective($t, $uid);
        $notes = array_reverse(NoteModel::forTask((int) $t['id']));   // جدیدترین بالا
        $bot = \KarlixLaravel\Shared\Persistence\Repositories\UserModel::botId();
        $ai = Assistant::states((int) $t['id']);
        foreach ($notes as &$n) {
            // کارلیکس (v7.19): پاسخ‌ها یادداشت کاربر ربات‌اند (ویرایش‌نشدنی)؛ ai_state = وضعیت درخواستِ یادداشتی که کارلیکس را منشن کرده
            $n['is_ai'] = (int) $n['user_id'] === $bot;
            $n['ai_state'] = $ai[(int) $n['id']] ?? null;
            $n['ai_mine'] = $n['ai_state'] !== null && (int) $n['user_id'] === $uid;
            $n['ai_confirmation'] = $n['ai_mine'] && $n['ai_state'] === 'confirmation' ? \KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::preview(\KarlixLaravel\Shared\Domain\AI\Services\Actions::class,$uid,(int)$t['id'],(int)$n['id']) : null;
            $n['id'] = Pid::row('task_notes', $n);
            unset($n['pid']);
            $n['author'] = full_name($n);
            $n['avatar_url'] = avatar_url($n['avatar']);
            $n['mine'] = (int) $n['user_id'] === $uid;
            $n['can_edit'] = empty($t['blocked_at']) && !$n['is_ai'] && ($n['mine'] || (int) $t['user_id'] === $uid);
            $n['created_fa'] = jdate($n['created_at']);
            $n['attachments'] = array_map(static fn($a) => [
                'id' => Pid::row('note_attachments', $a), 'file_name' => $a['file_name'], 'file_size' => (int) $a['file_size'], 'file_ext' => $a['file_ext'],
                'url' => url('files/note_attachments/' . rawurlencode($a['file_path'])), 'size_fa' => human_size((int) $a['file_size']), 'icon' => file_icon($a['file_ext']),
            ], $n['attachments']);
        }
        unset($n, $a);
        // خروجی صریح (whitelist): ردیف خام دیتابیس (موبایل آپلودکننده، مسیر/MIME داخلی) به JSON نرود
        $files = array_map(static fn($f) => [
            'id' => Pid::row('task_attachments', $f), 'file_name' => $f['file_name'], 'file_size' => (int) $f['file_size'], 'file_ext' => $f['file_ext'],
            'url' => url('files/task_attachments/' . rawurlencode($f['file_path'])), 'size_fa' => human_size((int) $f['file_size']),
            'icon' => file_icon($f['file_ext']), 'uploader' => full_name($f),
        ], NoteModel::taskAttachments((int) $t['id']));
        return [
            'id' => Pid::row('tasks', $t), 'title' => $t['title'], 'description' => $t['description'], 'priority' => $t['priority'],
            'priority_percent' => $t['priority_percent'] !== null ? (int) $t['priority_percent'] : Priority::PERCENT[$t['priority']] ?? 50,
            'priority_type' => $t['project_priority_type'] ?? 'category',
            'mentionable' => $t['project_id'] ? TaskService::mentionablePublic((int) $t['project_id'], $uid, $t) : [],
            'assistant' => Assistant::info($t, $uid, (bool) ($can['notes'] ?? false)),
            'recurrence' => \KarlixLaravel\Shared\Domain\Tasks\Services\TaskRecurrence::present($t),
            'is_completed' => (int) $t['is_completed'] === 1, 'is_quick' => (int) ($t['is_quick'] ?? 0) === 1, 'due_date' => $t['due_date'], 'due_time' => $t['due_time'] ? substr((string) $t['due_time'], 0, 5) : null,
            'reminder_every' => $t['reminder_every'] === null ? null : (int) $t['reminder_every'], 'reminder_unit' => $t['reminder_unit'],
            'due_fa' => $t['due_date'] ? jdate($t['due_date'] . ' 00:00:00', false) . ($t['due_time'] ? ' - ' . fa_num(substr((string) $t['due_time'], 0, 5)) : '') : null,
            'subject_id' => $t['subject_id'] !== null ? (int) $t['subject_id'] : null, 'subject_title' => $t['subject_title'], 'subject_color' => $t['subject_color'] ?? null,
            'project_id' => $t['project_id'] !== null ? (int) $t['project_id'] : null, 'project_title' => $t['project_title'],
            'assignee_id' => $t['assignee_id'] !== null ? (int) $t['assignee_id'] : null, 'assignee_name' => $t['assignee_id'] ? full_name($t, 'assignee_') : null,
            'creator_id' => (int) $t['user_id'], 'creator_name' => full_name($t, 'creator_'),
            'creator_avatar' => avatar_url($t['creator_avatar'] ?? null), 'assignee_avatar' => $t['assignee_id'] ? avatar_url($t['assignee_avatar'] ?? null) : null,
            'created_fa' => jdate($t['created_at']), 'completed_fa' => $t['completed_at'] ? jdate($t['completed_at']) : null,
            'share_token' => $t['share_token'], 'can' => $can, 'on_board' => BoardService::canSee($t, $uid), 'notes' => $notes, 'files' => $files,
            'board' => BoardService::taskState($t, $uid),
            'workflow' => \KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow::present($t, $uid),
            'confidential' => TaskService::confidentialInfo($t, $uid),          // تسک محرمانه (v6.1)
            // مسدود کردن به‌جای حذف: تسک مسدود فقط‌خواندنی است و از پنجره‌ی «مسدودشده‌ها»ی صفحه‌ی تسک‌ها برمی‌گردد
            'is_blocked' => !empty($t['blocked_at']), 'blocked_fa' => !empty($t['blocked_at']) ? jdate((string) $t['blocked_at']) : null,
            'blocked_by_name' => !empty($t['blocked_by']) ? full_name(DB::one('SELECT first_name, last_name FROM users WHERE id = ?', [(int) $t['blocked_by']]) ?? []) : null,
        ];
    }

    public function show(string $id)
    {
        $uid = $this->uid();
        $t = TaskModel::find((int) $id, $uid);
        if ($t === null || !Access::canTask($t, $uid, 'view')) {
            $this->fail('تسک یافت نشد.', 404);
        }
        TaskService::markMentionsSeen((int) $t['id'], $uid);
        $this->ok('', ['task' => $this->detail($t, $uid)]);
    }

    /** تغییر وضعیت بورد از جزئیات تسک */
    /** صندوق بررسی سرپرست (v7.9): تحویل‌های منتظر تأیید کاربر جاری + خلاصه (بیشترین انتظار اول) */
    public function reviewPending()
    {
        $this->rateLimit('review_inbox', 60);
        $this->ok('', \KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::pending($this->uid()));
    }

    /** صندوق بررسی (v7.9): تأیید گروهی — برای هر تسک همان تأیید تکی؛ موفق‌ها و ناموفق‌ها جدا */
    public function reviewBulkApprove()
    {
        $this->rateLimit('review_inbox', 60);
        $raw = $this->request->input('ids');
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $res = \KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::bulkApprove($this->uid(), \KarlixLaravel\Shared\Core\Pid::ids('tasks', array_slice($list, 0, \KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::BULK_MAX)));
        $res['ok'] ? $this->ok($res['message'], $res['data']) : $this->fail($res['message'], (int) $res['http'], $res['data'] + ['error_code' => $res['code']]);
    }

    /** «تغییر گروهی» (v7.8): گزینه‌های پنجره برای تسک‌های انتخاب‌شده (ids = شناسه‌های عمومی با کاما) */
    public function bulkOptions()
    {
        $this->rateLimit('task_bulk', 60);
        $ids = \KarlixLaravel\Shared\Core\Pid::ids('tasks', array_slice(explode(',', (string) ($this->request->query['ids'] ?? '')), 0, TaskService::BULK_MAX));
        $res = TaskService::bulkOptions($this->uid(), $ids);
        $res['ok'] ? $this->ok('', $res['data']) : $this->fail($res['message'], $res['http'] ?? 422);
    }

    /** «تغییر گروهی» (v7.8): اعمال یک یا چند پارامتر روی همه‌ی تسک‌های انتخاب‌شده */
    public function bulk()
    {
        $this->rateLimit('task_bulk', 30);
        $ids = \KarlixLaravel\Shared\Core\Pid::ids('tasks', array_slice(explode(',', $this->request->str('ids', 2000)), 0, TaskService::BULK_MAX));
        $in = [];
        foreach (['priority', 'status', 'due_date', 'due_time', 'clear_due'] as $k) {
            $v = $this->request->input($k);
            if ($v !== null && $v !== '') {
                $in[$k] = (string) $v;
            }
        }
        foreach (['assignee_id', 'project_id', 'subject_id'] as $k) {
            $v = $this->request->input($k);
            if ($v !== null && $v !== '') {
                $in[$k] = (int) $v;                // Request شناسه‌ی عمومی را به عددی برگردانده (نامعتبر = -1)
            }
        }
        if (($this->request->input('subject_none') ?? '') === '1') {
            $in['subject_id'] = 0;                  // حذف لیبل
        }
        if (isset($in['assignee_id']) && $in['assignee_id'] < 0 || isset($in['project_id']) && $in['project_id'] < 0 || isset($in['subject_id']) && $in['subject_id'] < 0) {
            $this->fail('مقدار انتخاب‌شده معتبر نیست.');
        }
        $res = TaskService::bulk($this->uid(), $ids, $in);
        $d = $res['data'] ?? [];
        $this->respond($res['ok'], $res['message'], '/tasks', $d);
    }

    public function status(string $id)
    {
        // v7.9: دسته‌های علت برگشت (reason_category: آرایه یا رشته‌ی جداشده با کاما)
        $cats = $this->request->input('reason_category');
        $res = BoardService::setStatus($this->uid(), (int) $id, $this->request->str('status', 24), $this->request->str('reason', 255), BoardService::reworkCategories(is_array($cats) ? $cats : (string) $cats), (string)$this->request->input('return_to', ''), $this->request->str('expected_from', 24));
        $d = $res['ok'] ? Pid::tag((array) $res['data'], 'tasks') : [];
        // «تأیید و بستن» (جزئیات / پیشخوان): پیام با دکمه‌ی «بازگردانی» چند دقیقه‌ای (v5.4)
        if ($res['ok'] && ($d['status'] ?? '') === 'done') {
            $d['undo'] = url('/tasks/' . Pid::of('tasks', $id) . '/undo-done');
        }
        $this->respond($res['ok'], $res['message'], '/tasks', $d);
    }

    /** «انتقال به مرحله‌ی بعد» در جزئیات تسک (همان قواعد بورد: دسترسی مرحله‌ها، تکمیل و سقف ستون) */
    public function advance(string $id)
    {
        $res = BoardService::advance($this->uid(), (int) $id, $this->request->str('from', 20));
        $this->respond($res['ok'], $res['message'], '/tasks', $res['ok'] ? Pid::tag((array) $res['data'], 'tasks') : []);
    }

    /** تاریخچه‌ی تغییرات تسک (همان دسترسی مشاهده‌ی جزئیات) */
    public function history(string $id)
    {
        $uid = $this->uid();
        $t = TaskModel::find((int) $id, $uid);
        // نمای اشتراکی فقط با خود توکن لینک (نه شناسه‌ی عددی) مجاز است
        $tok = Validate::shareToken((string) ($this->request->query['token'] ?? ''));
        $viaLink = $t !== null && $tok !== null && $t['share_token'] && hash_equals((string) $t['share_token'], $tok) && TaskService::canViewShared($t, $uid);
        if ($t === null || (!Access::canTask($t, $uid, 'view') && !$viaLink)) {
            $this->fail('تسک یافت نشد.', 404);
        }
        $this->ok('', ['items' => TaskHistory::forTask($t)]);
    }

    /** «ثبت سریع تسک»: فقط عنوان + مسئول (@) و پروژه (#)؛ بدون پروژه = پروژه‌ی پیش‌فرض */
    public function quick()
    {
        $uid = $this->uid();
        $r = $this->request;
        $pid = $r->int('project_id') ?: (int) TaskService::defaultProject($uid);
        if ($pid <= 0) {
            $this->respond(false, 'برای ثبت تسک ابتدا یک پروژه بسازید یا عضو پروژه‌ای شوید.', $this->tasksUrl());
        }
        $res = TaskService::create($uid, ['title' => $r->str('title', 300), 'project_id' => $pid, 'assignee_id' => $r->int('assignee_id') ?: $uid], true);
        if (!$res['ok']) {
            $this->respond(false, $res['message'], $this->tasksUrl());
        }
        $t = $res['data'];
        $this->respond(true, 'تسک با ثبت سریع ایجاد شد.', $this->tasksUrl(), ['id' => Pid::row('tasks', $t), 'share_token' => $t['share_token'] ?? null]);
    }

    public function quickOptions()
    {
        $this->json(['status' => 'success'] + TaskService::quickOptions($this->uid()));
    }

    public function store()
    {
        $uid = $this->uid();
        $in = $this->request->all();
        $res = TaskService::create($uid, $in);
        if ($res['ok']) {
            $files = Uploader::normalize($this->request->files['attachments'] ?? null);
            $errors = [];
            if ($files) {
                [, $errors] = NoteModel::storeAttachments('task', (int) $res['data']['id'], $uid, $files);
            }
            $msg = $res['message'] . ($errors ? ' (برخی فایل‌ها ذخیره نشد: ' . implode('، ', $errors) . ')' : '');
            $this->respond(true, $msg, $this->tasksUrl(), ['id' => Pid::row('tasks', $res['data'])]);
        }
        $this->respond(false, $res['message'], $this->tasksUrl());
    }

    private function tasksUrl(): string
    {
        return '/tasks';
    }

    public function update(string $id)
    {
        $res = TaskService::update($this->uid(), (int) $id, $this->request->all());
        $this->respond($res['ok'], $res['message'], '/tasks');
    }

    public function toggle(string $id)
    {
        $res = TaskService::toggle($this->uid(), (int) $id, $this->request->str('return_to',24), $this->request->str('reason',255));
        // بعد از «انجام شد»، دکمه‌ی «بازگردانی» در پیام (همان مسیر تیک، چند ثانیه)
        // تحویل برای بررسی ← «بازگردانی» = پس گرفتن تحویل؛ تکمیل مستقیم (تسک قدیمی بی‌پروژه) ← همان تیک
        $d = $res['ok'] ? Pid::tag((array) $res['data'], 'tasks') : [];
        $undo = ($d['status'] ?? '') === 'review' && isset($d['from']) ? url('/tasks/' . Pid::of('tasks', $id) . '/withdraw')
            : (($d['status'] ?? '') === 'done' && isset($d['from']) ? url('/tasks/' . Pid::of('tasks', $id) . '/undo-done')   // تکمیل مستقیم با تیک (دسترسی تأیید)
            : (!empty($d['is_completed']) && !isset($d['status']) ? url('/tasks/' . Pid::of('tasks', $id) . '/toggle') : null));
        // board_status (v5.13.1): کلید status پاسخ JSON با «success» پر می‌شود؛ وضعیت تازه‌ی تسک جدا برای به‌روزرسانی فوری تیک
        $extra = $res['ok'] ? Pid::tag($d, 'tasks') + ($undo ? ['undo' => $undo] : []) + (isset($d['status']) ? ['board_status' => $d['status']] : []) : [];
        $this->respond($res['ok'], $res['message'], '/tasks', $extra);
    }

    /** تسک محرمانه (v6.1): on=1|0 و viewers[] (شناسه‌ی عمومی کاربران، حداکثر ۳) */
    public function confidential(string $task)
    {
        $viewers = array_map(static fn($v) => (int) \KarlixLaravel\Shared\Core\Pid::id('users', (string) $v), $this->request->arr('viewers'));
        $res = TaskService::setConfidential($this->uid(), (int) $task, (string) $this->request->input('on', '0') === '1', $viewers);
        $this->respond($res['ok'], $res['message'], '/tasks', $res['ok'] ? (array) $res['data'] : []);
    }

    /** «بازگردانی» بعد از تکمیل مستقیم یا تأیید (v5.4) */
    public function undoDone(string $id)
    {
        $res = BoardService::undoDone($this->uid(), (int) $id);
        $this->respond($res['ok'], $res['message'], '/tasks', $res['ok'] ? Pid::tag((array) $res['data'], 'tasks') : []);
    }

    /** پس گرفتن تحویل (دکمه‌ی «بازگردانی» پیام بعد از تیک) */
    public function withdraw(string $id)
    {
        $res = BoardService::withdraw($this->uid(), (int) $id);
        $this->respond($res['ok'], $res['message'], '/tasks', $res['ok'] ? Pid::tag((array) $res['data'], 'tasks') : []);
    }

    public function share(string $id)
    {
        $uid = $this->uid();
        $t = TaskModel::raw((int) $id);
        if ($t === null || !Access::canTask($t, $uid, 'view')) {
            $this->fail('تسک یافت نشد.', 404);
        }
        $tok = TaskModel::ensureShareToken((int) $id);
        $this->ok('', ['token' => $tok, 'url' => full_url('tasks?task=' . $tok)]);
    }

    public function addNote(string $id)
    {
        $uid = $this->uid();
        $text = $this->request->str('note', 5000);
        $res = TaskService::addNote($uid, (int) $id, $text, Uploader::normalize($this->request->files['attachments'] ?? null), array_map('intval', $this->request->arr('mentions')));
        $extra = [];
        // کارلیکس (v7.19): یادداشتی که «@کارلیکس» دارد در صف دستیار قرار می‌گیرد؛ مرورگر بعد از ثبت، اجرا را صدا می‌زند
        if ($res['ok']) {
            $q = Assistant::queue((int) $id, (int) $res['data']['id'], $uid, $text);
            if ($q !== null) {
                $extra = $q['queued'] ? ['assistant' => Pid::of('task_notes', (int) $res['data']['id'])] : ['assistant_message' => $q['message']];
            }
        }
        $this->respond($res['ok'], $res['message'], '/tasks', $res['ok'] ? Pid::tag((array) $res['data'], 'task_notes') + $extra : []);
    }

    /** اجرای درخواست کارلیکس روی یک یادداشت (فقط درخواست‌کننده؛ تکرارش امن است) */
    public function assistantRun(string $task, string $note)
    {
        if ($this->request->has('decision')) {
            $this->rateLimit('karlix_confirm', \KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::DECISIONS_PER_MINUTE);
            $res = \KarlixLaravel\Shared\Domain\AI\Services\NoteConfirmation::decide(\KarlixLaravel\Shared\Domain\AI\Services\Actions::class,$this->uid(),(int)$task,(int)$note,$this->request->str('decision',20),$this->request->str('token',100));
            if (!$res['ok']) $this->fail($res['message'],$res['http']);
            $this->ok('', ['state'=>$res['state']]);
            return;
        }
        // v7.26 (AI-08): پرسیدن وضعیت (هر ۲ ثانیه برای هر درخواست در انتظار) سقف جدا و بزرگ‌تری دارد؛ karlix_run فقط اجرای واقعی را می‌شمارد
        $this->rateLimit('karlix_poll', 150);
        \KarlixLaravel\Shared\Core\Session::release();                       // v7.24: بقیه‌ی درخواست‌های کاربر پشت قفل نشست نمانند
        $res = Assistant::run($this->uid(), (int) $task, (int) $note, fn() => $this->rateLimit('karlix_run', 40));
        if (!$res['ok']) {
            $this->fail($res['message'], $res['http']);
        }
        $this->ok('', (array) $res['data']);
    }

    public function checklist(string $task)
    {
        $this->rateLimit('task_checklist',120);
        $line=$this->request->input('line');$checked=$this->request->input('checked');
        if(!is_scalar($line)||!preg_match('/^\d{1,5}$/D',(string)$line)||!in_array($checked,['0','1',0,1],true))$this->fail('مورد چک‌لیست معتبر نیست.',422);
        $expected=$this->request->input('expected');if(!is_string($expected)||mb_strlen($expected)>20000)$this->fail('مورد چک‌لیست معتبر نیست.',422);
        $note=$this->request->str('note',12);
        $r=\KarlixLaravel\Shared\Domain\Tasks\Services\TaskChecklist::toggle($this->uid(),(int)$task,$this->request->str('scope',20),$note!==''?Pid::id('task_notes',$note):null,(int)$line,(string)$checked==='1',$expected);
        $this->ok('', $r);
    }

    public function updateNote(string $id)
    {
        $res = TaskService::updateNote($this->uid(), (int) $id, $this->request->str('note', 5000), array_map('intval', $this->request->arr('mentions')));
        $this->respond($res['ok'], $res['message'], '/tasks');
    }

    public function addFiles(string $id)
    {
        $res = TaskService::addTaskFiles($this->uid(), (int) $id, Uploader::normalize($this->request->files['attachments'] ?? null));
        $this->respond($res['ok'], $res['message'], '/tasks', $res['ok'] ? Pid::tag((array) $res['data'], 'tasks') : []);
    }

    /** حذف یک پیوست تسک (v7.18)؛ $file = شناسه‌ی عمومی پیوست */
    public function removeFile(string $id, string $file)
    {
        $res = TaskService::removeTaskFile($this->uid(), (int) $id, (int) (Pid::id('task_attachments', $file) ?? 0));
        $this->respond($res['ok'], $res['message'], '/tasks', $res['data'] ?? []);
    }

    /** اعلان سررسید برای مرورگر (polling). */
    /** یادآوری‌هایی که مرورگر نمایش داد: ثبت notified_at (POST + CSRF) */
    public function dueAck()
    {
        $refs = null;
        if ($this->request->has('refs')) {
            $refs = json_decode($this->request->str('refs', 10000), true);
            if (!is_array($refs)) { $this->fail('شناسه نوبت یادآوری نامعتبر است.'); }
        }
        $claimed = TaskModel::claimNotifications($this->uid(), Pid::ids('tasks', $this->request->arr('ids')), $refs);
        $this->json(['status' => 'success', 'marked' => count($claimed),
            'claimed' => array_map(static fn($id) => pid('tasks', $id), $claimed)]);
    }

    public function due()
    {
        $rows = TaskModel::dueNotifications($this->uid());
        $out = [];
        foreach ($rows as $r) {
            $tok = $r['share_token'] ?: TaskModel::ensureShareToken((int) $r['id']);
            $out[] = ['id' => Pid::row('tasks', $r), 'title' => $r['title'], 'project_title' => $r['project_title'], 'reminder_ref' => $r['reminder_ref'], 'url' => url('tasks?task=' . $tok), 'due_time' => substr((string) $r['due_time'], 0, 5)];
        }
        $this->json(['status' => 'success', 'tasks' => $out]);
    }
}
