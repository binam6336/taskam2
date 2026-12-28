<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Tasks\Http\Controllers\Api;

use KarlixLaravel\Shared\Http\Controllers\ApiController;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskService;

final class TaskApi extends ApiController
{
    protected const TABLE = 'tasks';
    public const MAX_COUNT = 100;

    public static function format(array $t): array
    {
        return [
            'workflow' => \KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow::describe($t),
            'id' => pid('tasks', $t), 'title' => $t['title'], 'description' => $t['description'], 'priority' => $t['priority'], 'priority_percent' => isset($t['priority_percent']) ? (int) $t['priority_percent'] : null,
            'recurrence' => \KarlixLaravel\Shared\Domain\Tasks\Services\TaskRecurrence::present($t),
            'is_completed' => (bool) $t['is_completed'], 'is_quick' => (bool) ($t['is_quick'] ?? false), 'is_confidential' => (bool) ($t['is_confidential'] ?? false), 'due_date' => $t['due_date'], 'due_time' => $t['due_time'] ? substr((string) $t['due_time'], 0, 5) : null,
            'reminder_every' => $t['reminder_every'] === null ? null : (int) $t['reminder_every'], 'reminder_unit' => $t['reminder_unit'],
            'created_at' => $t['created_at'], 'completed_at' => $t['completed_at'],
            'user_id' => (int) $t['user_id'], 'assignee_id' => $t['assignee_id'] !== null ? (int) $t['assignee_id'] : null,
            'subject_id' => $t['subject_id'] !== null ? (int) $t['subject_id'] : null, 'project_id' => $t['project_id'] !== null ? (int) $t['project_id'] : null,
            'project_title' => $t['project_title'] ?? null, 'subject_title' => $t['subject_title'] ?? null, 'subject_color' => isset($t['subject_color']) ? (\KarlixLaravel\Shared\Persistence\Repositories\SubjectModel::colorName($t['subject_color']) ?? $t['subject_color']) : null, 'subject_color_hex' => $t['subject_color'] ?? null,
            'board_status' => !empty($t['project_id']) ? \KarlixLaravel\Shared\Domain\Boards\Services\BoardService::statusOf($t) : ($t['board_status'] ?? null),
            'assignee_first_name' => $t['assignee_first_name'] ?? null, 'assignee_last_name' => $t['assignee_last_name'] ?? null, 'assignee_mobile' => mask_mobile($t['assignee_mobile'] ?? null),
            'creator_first_name' => $t['creator_first_name'] ?? null, 'creator_last_name' => $t['creator_last_name'] ?? null, 'creator_mobile' => mask_mobile($t['creator_mobile'] ?? null),
            'notes_count' => (int) ($t['notes_count'] ?? 0), 'attachments_count' => (int) ($t['attachments_count'] ?? 0),
            'is_blocked' => !empty($t['blocked_at']), 'blocked_at' => $t['blocked_at'] ?? null,
            'delivered_at' => $t['delivered_at'] ?? null, 'approved_by' => isset($t['approved_by']) ? (int) $t['approved_by'] : null,
        ];
    }

    /** فقط بدنهٔ JSON object؛ query و form ورودی این دو عملیات خواندنی نیستند. */
    private function taskJson(): array
    {
        if (strtolower(trim(explode(';', (string) ($this->request->server['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') {
            $this->err('بدنهٔ درخواست باید JSON با Content-Type: application/json باشد.', 415, 'JSON_REQUIRED');
        }
        try {
            $body = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->err('بدنهٔ JSON نامعتبر است.', 400, 'INVALID_JSON');
        }
        if (!$body instanceof \stdClass) {
            $this->err('بدنهٔ JSON باید یک object باشد.', 400, 'INVALID_JSON');
        }
        return get_object_vars($body);
    }

    public function list()
    {
        $in = $this->taskJson();
        $count = $in['count'] ?? null;
        if (!(is_int($count) || (is_float($count) && is_finite($count) && floor($count) === $count)) || $count < 1) {
            $this->err('پارامتر count باید عدد صحیح مثبت باشد.', 400, 'INVALID_COUNT');
        }
        // ابتدا تعداد مؤثر را محدود می‌کنیم؛ offset و pages نیز باید بر همین مبنا باشند.
        $count = (int) min(self::MAX_COUNT, $count);
        $page = $in['page'] ?? null;
        if (!is_int($page) || $page < 1 || $page > intdiv(PHP_INT_MAX, $count)) {
            $this->err('پارامتر page باید عدد صحیح مثبت و در محدودهٔ مجاز باشد.', 400, 'INVALID_PAGE');
        }
        $status = array_key_exists('status', $in) ? $in['status'] : 'all';
        if (!in_array($status, ['all', 'pending', 'completed'], true)) {
            $this->err('پارامتر status باید all، pending یا completed باشد.', 400, 'INVALID_STATUS');
        }
        $offset = ($page - 1) * $count;
        $total = TaskModel::apiTotal($this->uid, $status);
        $rows = array_map([self::class, 'format'], TaskModel::apiList($this->uid, $status, $count, $offset));
        $this->ok(['count' => count($rows), 'limit' => $count, 'offset' => $offset, 'status' => $status, 'total' => $total, 'tasks' => $rows], '', 200,
            ['pages' => (int) ceil($total / $count), 'currentpage' => $page]);
    }

    public function show()
    {
        $in = $this->taskJson();
        $id = $this->resolveId($in['id'] ?? null);
        $t = TaskModel::find($id, $this->uid);
        if ($t === null || !Access::canTask($t, $this->uid, 'view')) {
            $this->err('تسک یافت نشد.', 404, 'TASK_NOT_FOUND');
        }
        $out = self::format($t);
        $out['notes'] = array_map(static fn($n) => ['id' => pid('task_notes', $n), 'mobile' => mask_mobile($n['mobile'])] + $n,     // موبایل نویسنده‌ی یادداشت ماسک‌شده
            DB::all('SELECT tn.id, tn.user_id, tn.note, tn.created_at, u.first_name, u.last_name, u.mobile FROM task_notes tn LEFT JOIN users u ON u.id = tn.user_id WHERE tn.task_id = ? ORDER BY tn.created_at DESC, tn.id DESC', [$id]));
        $this->ok($out);
    }

    public function stats()
    {
        $this->ok(TaskModel::stats($this->uid));
    }

    public function create()
    {
        $this->fromService(TaskService::create($this->uid, $this->body()), fn($t) => self::format(TaskModel::find((int) $t['id'], $this->uid) ?? $t));
    }

    public function update()
    {
        $in = $this->body();
        unset($in['id']);
        $id = $this->id();
        $this->fromService(TaskService::update($this->uid, $id, $in), fn($t) => self::format(TaskModel::find((int) $t['id'], $this->uid) ?? $t));
    }

    public function toggle()
    {
        $this->fromService(TaskService::toggle($this->uid, $this->id(), $this->request->str('return_to',24), $this->request->str('reason',255)), static fn($d) => ['id' => pid('tasks', $d['id']), 'is_completed' => (bool) ($d['is_completed'] ?? false)] + (isset($d['status']) ? ['status'=>$d['status'],'workflow'=>$d['workflow'] ?? null] : []));
    }

    /** صندوق بررسی سرپرست (v7.9): تحویل‌های منتظر تأیید صاحب توکن (همان صف پیشخوان، بیشترین انتظار اول) */
    public function reviewsPending()
    {
        $this->ok(\KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::pending($this->uid));
    }

    /** تأیید گروهی (v7.9): ids = آرایه یا رشته‌ی جداشده با کاما از شناسه‌های عمومی تسک (حداکثر ۱۰۰) */
    public function reviewsBulkApprove()
    {
        $raw = $this->request->input('ids');
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $res = \KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::bulkApprove($this->uid, \KarlixLaravel\Shared\Core\Pid::ids('tasks', array_slice($list, 0, \KarlixLaravel\Shared\Domain\Workflows\Services\ReviewService::BULK_MAX)));
        if ($res['ok']) {
            $this->ok($res['data'], $res['message']);
        }
        // هیچ موردی تأیید نشد: پاسخ خطا ولی با فهرست ناموفق‌ها (هر کدام با error_code، مثلاً FORBIDDEN)
        \KarlixLaravel\Shared\Http\Response::json(['success' => false, 'status' => 'error', 'message' => $res['message'], 'error_code' => $res['code'], 'data' => $res['data']], $res['http'] === 422 ? 400 : $res['http']);
    }
}
