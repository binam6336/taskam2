<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Workflows\Services;
use KarlixLaravel\Shared\Domain\Notifications\Services\Notifier;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;

/** مسیر تأیید پروژه؛ تنظیم تازه فقط روی تحویل تازه اثر دارد. نقش‌ها از دسترسی همان پروژه خوانده می‌شوند. */
final class ProjectWorkflow
{
    public const LABELS = ['member' => 'عضو پروژه', 'supervisor' => 'سرپرست', 'unit_manager' => 'مدیر پروژه', 'admin' => 'مدیر کل', 'done' => 'تکمیل‌شده'];
    public const TARGETS = ['member' => ['supervisor', 'done'], 'supervisor' => ['unit_manager', 'admin', 'done'], 'unit_manager' => ['admin', 'done'], 'admin' => ['done']];
    public const DEFAULTS = ['member' => 'supervisor', 'supervisor' => 'done', 'unit_manager' => 'done', 'admin' => 'done'];

    public static function role(int $project, int $uid): ?string
    {
        $p = DB::one('SELECT user_id, blocked_at FROM projects WHERE id=?', [$project]);
        if (!$p || $p['blocked_at'] || !DB::value("SELECT 1 FROM users WHERE id=? AND status='active' AND is_bot=0", [$uid])) return null;
        if ((int) $p['user_id'] === $uid) return 'admin';
        $m = DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?', [$project, $uid]);
        if (!$m) return null;
        $role = Access::memberRole($m);
        if (isset(self::TARGETS[$role])) return $role;
        // دسترسی سفارشیِ دارای تکمیل، بررسی‌کنندهٔ پایه است؛ نقش تازه یا دسترسی بیشتری ایجاد نمی‌شود.
        return in_array('complete', Access::decode($m['task_permissions'], array_keys(Access::TASK_PERMS)), true) ? 'supervisor' : 'member';
    }

    public static function canManage(int $project, int $uid): bool
    {
        if (RoleWorkflowRelease::canManage($project,$uid)) return true;
        return in_array(self::role($project, $uid), ['unit_manager', 'admin'], true) || Access::projectCan($project,$uid,'manage_board');
    }

    public static function config(int $project): ?array
    {
        $raw = DB::value('SELECT workflow_config FROM projects WHERE id=?', [$project]);
        $v = json_decode((string) $raw, true);
        return is_array($v) && self::valid($v['routes'] ?? null) && (!isset($v['graph']) || WorkflowGraph::valid($v['graph'])) ? $v : null;
    }

    public static function valid($routes): bool
    {
        if (!is_array($routes) || count($routes) !== 4) return false;
        foreach (self::TARGETS as $role => $allowed) {
            if (!is_string($routes[$role] ?? null) || !in_array($routes[$role], $allowed, true)) return false;
        }
        foreach (array_keys(self::TARGETS) as $role) {
            $seen = []; $node = $role;
            while ($node !== 'done') {
                if (isset($seen[$node]) || !isset($routes[$node])) return false;
                $seen[$node] = true; $node = $routes[$node];
            }
        }
        return true;
    }

    public static function members(int $project): array
    {
        $out = array_fill_keys(array_keys(self::TARGETS), []);
        $ids = DB::all('SELECT user_id FROM project_members WHERE project_id=? UNION SELECT user_id FROM projects WHERE id=?', [$project, $project]);
        foreach ($ids as $row) {
            $uid = (int) $row['user_id']; $role = self::role($project, $uid);
            if ($role) {
                $u = DB::one('SELECT id, first_name, last_name, avatar FROM users WHERE id=?', [$uid]);
                $out[$role][] = ['name' => full_name($u), 'avatar' => avatar_url($u['avatar']), 'initial' => initial(full_name($u))];
            }
        }
        return $out;
    }

    public static function save(int $project, int $actor, $routes, string $revision, $graph = null, string $roster = ''): array
    {
        $rolesChanged = false;
        try { $result = DB::transaction(static function () use ($project, $actor, $routes, $revision, $graph, $roster, &$rolesChanged): array {
            DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE', [$project]);
            if (RoleWorkflowRelease::publication($project)['active'] !== null) return self::result(false, 'مسیر ذخیرهٔ قدیمی برای پروژهٔ دارای فرآیند نقش‌محور فعال نیست.', 409);
            $editFlow=self::canManage($project,$actor);
            if (!$editFlow && !Access::projectCan($project,$actor,'manage_permissions')) return self::result(false, 'اجازهٔ ویرایش فرآیند این پروژه را ندارید.', 403);
            if ($graph !== null) $routes = array_fill_keys(array_keys(self::TARGETS), 'done');
            if (!self::valid($routes)) return self::result(false, 'مسیر فرآیند باید معتبر، بدون حلقه و منتهی به تکمیل‌شده باشد.', 422);
            $old = self::config($project);
            if (($old['revision'] ?? '') !== $revision) return self::result(false, 'فرآیند در این فاصله تغییر کرده است؛ صفحه را تازه کنید.', 409);
            DB::all('SELECT user_id FROM project_members WHERE project_id=? FOR UPDATE', [$project]);
            $members = self::members($project);
            foreach (array_unique(array_values($routes)) as $target) {
                if ($target !== 'done' && !$members[$target]) return self::result(false, 'برای مقصد «' . self::LABELS[$target] . '» بررسی‌کنندهٔ فعال در پروژه وجود ندارد.', 422);
            }
            if(!$editFlow && $graph===null)return self::result(false,'اجازهٔ تغییر مسیر یا چیدمان فرآیند را ندارید.',403);
            if(!$editFlow){
                if(!is_array($graph)||!is_array($graph['nodes']??null))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
                foreach($graph['nodes'] as $n)if(!is_array($n)||!isset($n['x'],$n['y'],$n['role']))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
                $expected=WorkflowGraph::editor($project,$actor)['graph']['nodes'];
                foreach($graph['nodes']??[] as $pid=>$n){$e=$expected[$pid]??null;if(!$e || $n['x']!=$e['x'] || $n['y']!=$e['y'] || (($n['next']??null)!==($e['next']??null) && !($n['role']==='none' && empty($n['next'])) && !($e['role']==='none' && ($n['next']??null)==='done')))return self::result(false,'اجازهٔ تغییر مسیر یا چیدمان فرآیند را ندارید.',403);}
            }
            $config = ['routes' => $routes, 'revision' => bin2hex(random_bytes(8))];
            if ($graph !== null) {
                [$clean, $changes] = WorkflowGraph::prepare($project, $actor, $graph, $roster);
                WorkflowGraph::applyRoles($project, $changes);
                $rolesChanged = (bool)$changes;
                $config['graph'] = $clean;
            }
            if(!$editFlow){
                $responseGraph=$config['graph']??null;
                if($old){$config=$old;if(isset($old['graph'])){$config['graph']=$responseGraph;$config['revision']=bin2hex(random_bytes(8));}DB::update('projects',['workflow_config'=>json_encode($config)],'id=?',[$project]);$config['graph']=$responseGraph;}
                else $config=['routes'=>self::DEFAULTS,'revision'=>'','graph'=>$responseGraph];
                $config['enabled']=$old!==null;
            }else{
                $release = RoleWorkflowRelease::publication($project);
                if ($release['revision'] !== '') $config['role_workflow'] = $release;
                DB::update('projects', ['workflow_config' => json_encode($config)], 'id=?', [$project]);
                $config['enabled']=true;
            }
            return self::result(true, 'فرآیند ذخیره شد؛ مسیر تسک‌های در حال بررسی حفظ شد.', 200, $config);
        });
        } catch (\DomainException $e) { Access::forgetProjectRoles(); return self::result(false, $e->getMessage(), 422); }
        if ($result['ok'] && $graph !== null) {
            if ($rolesChanged && class_exists(\KarlixLaravel\Shared\Domain\Meetings\Services\MeetingService::class)) \KarlixLaravel\Shared\Domain\Meetings\Services\MeetingService::projectAccessChanged($project);
            $result['data']['editor'] = WorkflowGraph::editor($project, $actor);
        }
        return $result;
    }

    public static function state(array $t): ?array
    {
        $v = json_decode((string) ($t['workflow_state'] ?? ''), true);
        if (is_array($v) && ($v['stage'] ?? '') === 'rework') return null; // وضعیت قدیمی اصلاح دیگر مرحلهٔ فرآیند نیست.
        return is_array($v) && self::valid($v['routes'] ?? null) && (!isset($v['graph']) || WorkflowGraph::valid($v['graph'])) ? $v : null;
    }

    public static function handles(array $t): bool
    {
        if (empty($t['project_id'])) return false;
        if (RoleWorkflowRelease::active((int) $t['project_id']) !== null) return false;
        if (self::state($t)) return true;
        // صف قدیمی بدون snapshot با فعال‌کردن فرآیند به مرحلهٔ دیگری منتقل نمی‌شود.
        return BoardService::statusOf($t) !== 'review' && self::config((int) $t['project_id']) !== null;
    }

    public static function canReview(array $t, int $uid): bool
    {
        $s = self::state($t);
        if($s){$next=isset($s['graph'])?($s['graph']['nodes'][$s['target_user']??'']['next']??null):($s['routes'][$s['stage']??'']??null);if($next==='done'&&!BoardTransitions::allowed((int)$t['project_id'],$uid,'review','done'))return false;}
        return $s !== null && BoardService::statusOf($t) === 'review' && empty($t['blocked_at']) && empty($t['archived_at'])
            && (isset($s['graph']) ? (($s['target_user'] ?? '') === pid('users', $uid) && self::role((int)$t['project_id'], $uid) !== null && in_array('complete',Access::projectTaskPerms((int)$t['project_id'],$uid),true)) : ($s['stage'] ?? '') === self::role((int) $t['project_id'], $uid))
            && Access::canBoardView($t, $uid) && Access::canTask($t, $uid, 'view') && Access::canTask($t, $uid, 'complete');
    }

    public static function present(array $t, int $uid): ?array
    {
        if (!self::handles($t)) return null;
        $s = self::state($t); $cfg = $s ?? self::config((int) $t['project_id']);
        $role = self::role((int) $t['project_id'], $uid) ?? 'member';
        $stage = $s['stage'] ?? null;
        $next = $cfg['routes'][isset(self::TARGETS[$stage ?? '']) ? $stage : ($s['start_role'] ?? $role)];
        $extra = [];
        if (isset($cfg['graph'])) {
            $cursor = in_array($stage, ['done', null], true) ? ($s['source_user'] ?? pid('users', $uid)) : ($s['target_user'] ?? '');
            $next = $cfg['graph']['nodes'][$cursor]['next'] ?? null;
            $extra = ['target_user' => $s['target_user'] ?? null, 'stage_label' => !empty($s['target_user']) && !in_array($stage,['done'],true) ? WorkflowGraph::name($s['target_user']) . ' · ' . (self::LABELS[$stage] ?? '') : (self::LABELS[$stage ?? ''] ?? ''), 'next_label' => $next === 'done' ? self::LABELS['done'] : ($next ? WorkflowGraph::name($next) : 'مسیر تعریف نشده')];
        }
        return $extra + ['stage' => $stage, 'stage_label' => self::LABELS[$stage ?? ''] ?? '', 'next' => $next, 'next_label' => self::LABELS[$next ?? ''] ?? '',
            'can_review' => self::canReview($t, $uid), 'can_withdraw' => $s && empty($s['approved_count']) && BoardService::statusOf($t) === 'review' && (int) ($t['delivered_by'] ?? 0) === $uid,
            'revision' => $cfg['revision'], 'routes' => $cfg['routes']];
    }

    /** اطلاعات غیرحساس مرحله برای قرارداد API، بدون دادهٔ داخلی snapshot. */
    public static function describe(array $t): ?array
    {
        $s = self::state($t);
        // A retained snapshot can belong to the previous engine. Match present()/handles()
        // instead of treating stored history as the project's current workflow.
        if (!$s || !self::handles($t)) return null;
        if (isset($s['graph'])) {
            $v = self::present($t, (int)($t['assignee_id'] ?? $t['user_id']));
            return $v === null ? null : array_intersect_key($v, array_flip(['revision','stage','stage_label','next','next_label','target_user']));
        }
        $stage = $s['stage'];
        $next = isset(self::TARGETS[$stage]) ? $s['routes'][$stage] : null;
        return ['revision' => $s['revision'], 'stage' => $stage, 'stage_label' => self::LABELS[$stage] ?? '', 'next' => $next, 'next_label' => self::LABELS[$next ?? ''] ?? null];
    }

    private static function result(bool $ok, string $message, int $http = 200, array $data = []): array
    {
        return ['ok' => $ok, 'message' => $message, 'http' => $http, 'code' => $ok ? '' : 'WORKFLOW_' . $http, 'data' => $data];
    }

    /** همهٔ ورودی‌ها (تیک، بورد، وب و API) از این تراکنش و کنترل مرحله عبور می‌کنند. */
    public static function act(int $actor, int $id, string $action, string $target = '', string $reason = '', array $categories = []): array
    {
        $initial = TaskModel::raw($id);
        if (!$initial || empty($initial['project_id'])) return self::result(false, 'تسک یافت نشد.', 404);
        return DB::transaction(static function () use ($initial, $actor, $id, $action, $target, $reason, $categories): array {
            $project = (int) $initial['project_id'];
            DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE', [$project]);
            if (!empty($initial['recurrence_id'])) DB::one('SELECT id FROM task_recurrences WHERE id=? FOR UPDATE', [(int) $initial['recurrence_id']]);
            $t = DB::one('SELECT * FROM tasks WHERE id=? FOR UPDATE', [$id]);
            if (!$t || (int) $t['project_id'] !== $project || !Access::canTask($t, $actor, 'view') || !self::role($project, $actor)) return self::result(false, 'تسک یافت نشد.', 404);
            if (!empty($t['blocked_at']) || !empty($t['archived_at'])) return self::result(false, 'تسک مسدود یا آرشیوشده قابل تغییر نیست.', 409);
            $from = BoardService::statusOf($t); $s = self::state($t); $to = ''; $eventFrom = $s['stage'] ?? 'member';
            if ($action === 'toggle') $action = $from === 'review' ? (self::canReview($t, $actor) ? 'approve' : 'withdraw') : ($from === 'done' ? 'reopen' : 'deliver');
            if ($action === 'move') {
                $action = $from === 'review' ? ($target === 'done' ? 'approve' : (in_array($target, array_column(BoardConfig::returnTargets($project),'key'), true) ? 'rework' : 'invalid'))
                    : ($from === 'done' && in_array($target, array_column(BoardConfig::returnTargets($project),'key'), true) ? 'reopen_rework' : ($from === 'done' && $target === 'review' ? 'reopen' : ($target === 'review' ? 'deliver' : 'invalid')));
            }
            if ($action === 'deliver') {
                if (in_array($from, ['review', 'done'], true) || !Access::canDeliver($t, $actor)) return self::result(false, 'تحویل این تسک در مرحلهٔ فعلی مجاز نیست.', 409);
                $cfg = $s ?? self::config($project);
                if (!$cfg) return self::result(false, 'فرآیند پروژه تغییر کرده است؛ صفحه را تازه کنید.', 409);
                $start = $s['start_role'] ?? self::role($project, $actor);
                $graph = $cfg['graph'] ?? null; $source = $s['source_user'] ?? pid('users', $actor);
                if ($graph && (!Access::canAssignOnCreate($project,$actor) || !isset($graph['nodes'][$source]) || $graph['nodes'][$source]['role']==='none')) return self::result(false, 'برای تحویل این کاربر مسیری تعریف نشده؛ فرآیند پروژه را تازه کنید.', 409);
                $s = ['routes' => $cfg['routes'], 'revision' => $cfg['revision'], 'start_role' => $start, 'stage' => $cfg['routes'][$start], 'approved_count' => 0, 'before' => $from];
                if ($graph) { $s['graph'] = $graph; $s['source_user'] = $source; $s['target_user'] = $graph['nodes'][$source]['next']; $s['stage'] = WorkflowGraph::stage($s,$s['target_user']); }
                $to = $s['stage']; $eventFrom = $start;
            } elseif ($action === 'approve' || $action === 'rework') {
                if (!self::canReview($t, $actor)) return self::result(false, 'این تسک در صندوق بررسی نقش شما نیست.', 403);
                $eventFrom = $s['stage'];
                if ($action === 'rework' && trim($reason) === '') return self::result(false, 'دلیل برگشت برای اصلاح را بنویسید.', 422);
                $to = $action === 'rework' ? $target : $s['routes'][$s['stage']];
                if (isset($s['graph'])) {
                    $s['undo_user'] = $s['target_user'];
                    if ($action === 'approve') { $s['target_user'] = $s['graph']['nodes'][$s['target_user']]['next']; $to = WorkflowGraph::stage($s,$s['target_user']); }
                }
                $s['undo_stage'] = $s['stage']; $s['stage'] = $to;
                if ($action === 'approve') $s['approved_count']++;
            } elseif ($action === 'reopen_rework') {
                if ($from !== 'done' || !Access::canTask($t, $actor, 'complete')) return self::result(false, 'بازگرداندن این تکمیل مجاز نیست.', 403);
                if (trim($reason) === '') return self::result(false, 'دلیل برگشت برای اصلاح را بنویسید.', 422);
                if (!$s) $s = self::config($project) + ['start_role' => 'member', 'approved_count' => 0, 'before' => BoardConfig::start($project)];
                $to = $target; $s['stage'] = $to;
            } elseif ($action === 'withdraw') {
                if (!$s || $from !== 'review' || !empty($s['approved_count']) || (int) $t['delivered_by'] !== $actor) return self::result(false, 'این تحویل پس از بررسی قابل پس‌گرفتن نیست.', 409);
                $to = $s['before']; $s = null;
            } elseif ($action === 'reopen' || $action === 'undo') {
                if ($from !== 'done' || ($action === 'reopen' && !Access::canTask($t, $actor, 'complete')) || ($action === 'undo' && ((int) $t['approved_by'] !== $actor || strtotime((string) $t['completed_at']) < time() - BoardService::UNDO_DONE_MINUTES * 60))) return self::result(false, 'بازگرداندن این تکمیل مجاز نیست.', 403);
                if (!$s) { $cfg = self::config($project); $s = $cfg + ['start_role' => 'member', 'approved_count' => 0, 'before' => BoardConfig::start($project)]; }
                $to = $s['undo_stage'] ?? 'admin';
                // تکمیل مستقیم به مرحلهٔ کاری قبلی برمی‌گردد؛ تأیید نهایی به صندوق همان بررسی‌کننده.
                if ($to === 'done' || !isset(self::TARGETS[$to])) $to = $s['before'];
                if (!isset($s['undo_stage'])) $to = $s['before'];
                $s['stage'] = isset(self::TARGETS[$to]) ? $to : $s['routes'][$s['start_role']];
                if (isset($s['graph']) && isset($s['undo_user']) && isset(self::TARGETS[$to])) $s['target_user'] = $s['undo_user'];
            } else return self::result(false, 'این انتقال با مسیر تأیید پروژه سازگار نیست.', 409);

            $revision = $s['revision'] ?? '';
            if (in_array($action, ['rework','reopen_rework'], true)) {
                if (!in_array($to, array_column(BoardConfig::returnTargets($project),'key'), true)) return self::result(false, 'ستون مقصد برگشت معتبر نیست.', 422);
                if ($error = BoardService::limitError($t, $to)) return self::result(false, $error, 409);
                $s = null; // برگشت، پایان بررسی فعلی است؛ تسک دوباره یک کار عادی کانبان می‌شود.
            }
            $status = !in_array($action,['rework','reopen_rework'],true) && isset(self::TARGETS[$to]) ? 'review' : $to;
            if(!BoardTransitions::allowed($project,$actor,$from,$status))return self::result(false,'اجازهٔ این جابه‌جایی در بورد پروژه به شما داده نشده است.',403);
            if ($s && $status === 'review') {
                $probe = $t; $probe['workflow_state'] = json_encode($s); $probe['board_status'] = 'review'; $probe['is_completed'] = 0;
                $reviewers = self::reviewers($probe);
                if (!$reviewers) return self::result(false, 'برای این مرحله بررسی‌کنندهٔ مجاز و فعال وجود ندارد؛ اعضا و دسترسی‌های پروژه را بررسی کنید.', 409);
            }
            if ($status === 'review' && $from !== 'review' && ($error = BoardService::limitError($t, 'review'))) return self::result(false, $error, 409);
            DB::update('tasks', ['workflow_state' => $s ? json_encode($s) : null], 'id=?', [$id]);
            $t['workflow_state'] = $s ? json_encode($s) : null;
            if ($from === 'review' && $status === 'review') {
                DB::run('UPDATE tasks SET board_moved_at=NOW() WHERE id=?', [$id]);
                Notifier::taskInReview($t, $actor, self::reviewers($t, $actor));
            } else BoardService::apply($t, $actor, $from, $status, $reason, $action === 'withdraw', $categories, in_array($action,['rework','reopen_rework'],true));
            // ثبت اجباری؛ شکست درج، کل اقدام را برمی‌گرداند تا تأیید بی‌تاریخچه باقی نماند.
            $eventTarget = $s && isset($s['graph']) && $status === 'review' ? WorkflowGraph::name($s['target_user']) . ' · ' . self::LABELS[$to] : (self::LABELS[$to] ?? BoardConfig::label($project,$to));
            DB::insert('task_events', ['task_id' => $id, 'user_id' => $actor, 'type' => 'workflow', 'data' => json_encode(['action' => $action, 'from' => self::LABELS[$eventFrom] ?? $eventFrom, 'to' => $eventTarget, 'reason' => mb_substr(trim($reason), 0, 255), 'revision' => $revision], JSON_UNESCAPED_UNICODE)]);
            return self::result(true, $status === 'done' ? 'تسک تکمیل شد.' : ($status === 'rework' ? 'تسک برای اصلاح برگشت.' : 'تسک به «' . (self::LABELS[$to] ?? BoardConfig::label($project, $to)) . '» منتقل شد.'), 200, ['id' => $id, 'status' => $status, 'from' => $from, 'is_completed' => $status === 'done', 'workflow' => self::present(TaskModel::raw($id), $actor)]);
        });
    }

    public static function reviewers(array $t, int $except = 0): array
    {
        $out = [];
        foreach (DB::all('SELECT user_id FROM project_members WHERE project_id=? UNION SELECT user_id FROM projects WHERE id=?', [(int) $t['project_id'], (int) $t['project_id']]) as $r) {
            $uid = (int) $r['user_id'];
            if ($uid !== $except && self::canReview($t, $uid)) $out[] = $uid;
        }
        return $out;
    }

    public static function inboxes(int $uid, array $rows): array
    {
        $out = [];
        foreach (DB::all('SELECT id FROM projects WHERE blocked_at IS NULL AND (user_id=? OR id IN (SELECT project_id FROM project_members WHERE user_id=?))', [$uid, $uid]) as $p) {
            $role = self::role((int) $p['id'], $uid);
            if (in_array($role, ['supervisor', 'unit_manager', 'admin'], true)) $out[$role] = ['role' => $role, 'label' => self::LABELS[$role], 'count' => 0];
        }
        foreach ($rows as $t) {
            $role = self::state($t)['stage'] ?? 'legacy';
            $out[$role] ??= ['role' => $role, 'label' => self::LABELS[$role] ?? 'مسیر قبلی', 'count' => 0];
            $out[$role]['count']++;
        }
        return array_values($out);
    }
}
