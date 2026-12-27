<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Boards\Http\Controllers\Api;
use KarlixLaravel\Modules\Tasks\Http\Controllers\Api\TaskApi;

use KarlixLaravel\Shared\Http\Controllers\ApiController;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;

/** بورد پروژه (کانبان): ستون‌ها، جابه‌جایی و آرشیو — با همان دسترسی‌ها و قواعد پنل */
final class BoardApi extends ApiController
{
    protected const TABLE = 'tasks';

    /** تسک + فیلدهای برد؛ allowed_moves = ستون‌هایی که کاربر اجازه‌ی انتقال کارت به آن‌ها را دارد */
    public static function card(array $t): array
    {
        return TaskApi::format($t) + [
            'blocked_reason' => $t['blocked_reason'] ?? null, 'board_moved_at' => $t['board_moved_at'] ?? null,
            'archived_at' => $t['archived_at'] ?? null, 'allowed_moves' => array_values($t['moves'] ?? []), 'lock_reason' => $t['lock_reason'] ?? null,
        ];
    }

    /** فیلترها از query یا بدنه (پروژه فقط اگر کاربر عضوش باشد) */
    private function filters(): array
    {
        $r = $this->request;
        $pid = (int) ($r->query['project_id'] ?? $r->input('project_id', 0));
        // از v6.1 هر پروژه بورد خودش را دارد: پروژه الزامی است
        if ($pid === 0) {
            $this->err('پارامتر project_id الزامی است (هر پروژه بورد خودش را دارد).', 400, 'PROJECT_REQUIRED');
        }
        if (!in_array($pid, array_map(static fn($p) => (int) $p['id'], BoardService::projects($this->uid)), true)) {
            $this->err('پروژه یافت نشد یا عضو آن نیستید.', 404, 'PROJECT_NOT_FOUND');
        }
        $mine = $r->query['mine'] ?? $r->input('mine', 0);
        return ['project' => $pid, 'mine' => in_array((string) $mine, ['1', 'true'], true), 'q' => trim(mb_substr((string) ($r->query['q'] ?? $r->input('q', '')), 0, 100))];
    }

    /** ستون‌های بورد همان پروژه (v6.1) به ترتیب؛ fixed = ماهیت ثابت (rework/review/done) */
    private static function statuses(int $projectId): array
    {
        $out = [];
        foreach (\KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::statuses($projectId) as $k => $s) {
            $out[] = ['key' => $k, 'label' => $s['label'], 'en' => $s['en'], 'icon' => $s['icon'], 'color' => $s['tone'], 'fixed' => $s['fixed']];
            if (isset($s['column'])) {
                $out[array_key_last($out)]['column'] = $s['column'];
                if (isset($s['color'])) $out[array_key_last($out)]['status_color'] = $s['color'];
            }
        }
        $out[] = ['key' => 'archived', 'label' => 'آرشیو', 'en' => 'Archived'];
        return $out;
    }

    public function list()
    {
        $f = $this->filters();
        [$cols, $archivable] = BoardService::columns($this->uid, $f);
        $archive = BoardService::archive($this->uid, $f);
        $columns = [];
        foreach ($cols as $k => $cards) {
            $columns[$k] = array_map([self::class, 'card'], $cards);
        }
        $this->ok(['filters' => ['project_id' => $f['project'], 'mine' => $f['mine'], 'q' => $f['q']], 'statuses' => self::statuses($f['project']),
            'start_status' => \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::start($f['project']),
            'columns' => $columns, 'archivable' => $archivable, 'archive_total' => $archive['total']]);
    }

    public function archive()
    {
        [$limit, $offset] = $this->paging();
        $res = BoardService::archive($this->uid, $this->filters(), 0);
        $rows = array_map([self::class, 'card'], array_slice($res['cards'], $offset, $limit));
        $this->ok(['total' => $res['total'], 'count' => count($rows), 'limit' => $limit, 'offset' => $offset, 'tasks' => $rows]);
    }

    public function move()
    {
        $id = $this->id();
        $cats = $this->request->input('reason_category');   // v7.9: دسته‌های علت برگشت (فقط با rework)
        $res = BoardService::move($this->uid, $id, trim((string) $this->request->input('status', '')), (string) $this->request->input('reason', ''), false, BoardService::reworkCategories(is_array($cats) ? $cats : (string) $cats), (string)$this->request->input('return_to', ''), $this->request->str('expected_from', 24));
        $this->fromService($res, function () use ($id) {
            $t = TaskModel::find($id, $this->uid);
            if ($t) { $state = BoardService::taskState($t, $this->uid); $t['moves'] = array_column($state['targets'], 'key'); $t['lock_reason'] = $state['lock']; }
            return $t ? self::card($t) : ['id' => pid('tasks', $id)];
        });
    }

    public function archiveDone()
    {
        $this->fromService(BoardService::archiveDone($this->uid, $this->filters()));
    }
}
