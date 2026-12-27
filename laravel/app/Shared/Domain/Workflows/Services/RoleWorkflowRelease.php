<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\Workflows\Services;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Tasks\Services\TaskHistory;

use KarlixLaravel\Shared\Database\DB;
use DomainException;

/** انتشار مستقل از مسیر تأیید اعضا؛ نسخهٔ منتشرشده فقط برای همین پروژه است. */
final class RoleWorkflowRelease
{
    private static array $cache = [];
    private static array $roles = [];
    private static array $ceoProjects = [];
    private static array $viewScopes = [];
    private static array $storedStatuses = [];

    public static function forgetRoles(): void
    {
        self::$roles = [];
        self::$ceoProjects = [];
        self::$viewScopes = [];
    }

    public static function initialConfig(): string
    {
        return json_encode(['role_workflow' => [
            'revision' => bin2hex(random_bytes(8)),
            'active' => RoleWorkflow::preview(RoleWorkflow::defaults(), [])['draft'],
            'previous' => null,
            'can_rollback' => false,
        ]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function active(int $project): ?array
    {
        if ($project <= 0) return null;
        if (!array_key_exists($project, self::$cache)) {
            $config = self::decode(DB::value('SELECT workflow_config FROM projects WHERE id=?', [$project]));
            self::$cache[$project] = self::withRecoveredStatuses($project, $config['role_workflow']['active'] ?? null);
        }
        return self::$cache[$project];
    }

    public static function publication(int $project): array
    {
        $config = self::decode(DB::value('SELECT workflow_config FROM projects WHERE id=?', [$project]));
        $publication = $config['role_workflow'] ?? ['revision' => '', 'active' => null, 'previous' => null];
        self::$cache[$project] = self::withRecoveredStatuses($project, $publication['active']);
        return $publication;
    }

    public static function designerDraft(int $project, ?array $active): array
    {
        if ($active !== null) return self::withRecoveredStatuses($project, $active);
        $board = BoardConfig::project($project);
        return RoleWorkflow::fromBoard($board);
    }

    public static function recoveredStatuses(int $project, array $known): array
    {
        $keys = self::$storedStatuses[$project] ??= DB::column(
            'SELECT DISTINCT board_status FROM tasks WHERE project_id=? AND archived_at IS NULL AND is_completed=0 ORDER BY board_status',
            [$project]
        );
        $missing = array_filter(array_diff($keys, $known), RoleWorkflow::isStatusKey(...));
        if (!$missing) return [];
        $labels = BoardConfig::legacyLabels($project);
        return array_map(static fn(string $id): array => [
            'id' => $id,
            'label' => $labels[$id] ?? ($id === 'cancelled' ? 'کنسل شده' : 'ستون قدیمی (' . $id . ')'),
            'column' => $id,
            'enabled' => true,
        ], array_values($missing));
    }

    private static function withRecoveredStatuses(int $project, ?array $active): ?array
    {
        if ($active === null) return null;
        $active['statuses'] = array_merge($active['statuses'],
            self::recoveredStatuses($project, array_column($active['statuses'], 'id')));
        return $active;
    }

    public static function publish(int $project, int $actor, string $revision, ?array $draft, bool $rollback, array $mapping = []): array
    {
        return DB::transaction(static function () use ($project, $actor, $revision, $draft, $rollback, $mapping): array {
            $row = DB::one('SELECT workflow_config, user_id, blocked_at FROM projects WHERE id=? FOR UPDATE', [$project]);
            Access::forgetProjectRoles();
            if (!$row || $row['blocked_at'] || !self::canManage($project,$actor)) {
                throw new DomainException('برای مدیریت این فرآیند باید مالک آن یا مدیرعامل همین پروژه باشید.', 403);
            }
            $config = self::decode($row['workflow_config']);
            $current = $config['role_workflow'] ?? ['revision' => '', 'active' => null, 'previous' => null];
            if ($current['revision'] !== $revision) throw new DomainException('فرآیند در این فاصله تغییر کرده است؛ صفحه را تازه کنید.', 409);
            if ($rollback && ($current['active'] === null || !($current['can_rollback'] ?? true))) {
                throw new DomainException('نسخهٔ فعالی برای بازگشت وجود ندارد.', 409);
            }

            $candidate = $rollback ? $current['previous'] : $draft;
            if (!$rollback && $candidate === null) throw new DomainException('ساختار پیش‌نویس فرآیند معتبر نیست.', 422);
            if ($candidate !== null) {
                $preview = RoleWorkflow::preview($candidate, []);
                $candidate = $preview['draft'];
            }
            if (!$current['active'] && DB::value("SELECT 1 FROM tasks WHERE project_id=? AND board_status='review' AND workflow_state IS NOT NULL LIMIT 1", [$project])) {
                throw new DomainException('ابتدا بررسی‌های در جریان فرآیند قبلی را به پایان برسانید.', 409);
            }
            $allowed = $candidate === null ? BoardConfig::legacyKeys($project) :
                array_column(array_filter($candidate['statuses'], static fn(array $status): bool => $status['enabled']), 'id');
            $affected = DB::all('SELECT id, board_status FROM tasks WHERE project_id=? AND archived_at IS NULL AND is_completed=0 AND board_status NOT IN (' . DB::in($allowed) . ') FOR UPDATE', [$project, ...$allowed]);
            foreach ($affected as $task) {
                $from = $task['board_status'];
                $to = $mapping[$from] ?? null;
                if ($from === 'cancelled' || !is_string($to) || !in_array($to, $allowed, true) || in_array($to, ['done', 'cancelled', 'review'], true)) {
                    throw new DomainException('برای وضعیت‌های تسک‌های موجود، مقصد کاری معتبر تعیین کنید.', 409);
                }
            }
            $config['role_workflow'] = ['owner_pid'=>$current['owner_pid'] ?? pid('users',$current['active'] !== null ? (int)$row['user_id'] : $actor), 'revision' => bin2hex(random_bytes(8)), 'active' => $candidate, 'previous' => $current['active'], 'can_rollback' => $candidate !== null];
            $encoded = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (strlen($encoded) > 65535) throw new DomainException('حجم نسخه‌های فرآیند بیش از فضای ذخیره‌سازی است.', 422);
            foreach ($affected as $task) {
                $from = $task['board_status'];
                $to = $mapping[$from];
                DB::run('UPDATE tasks SET board_status=?, board_moved_at=NOW() WHERE id=?', [$to, (int) $task['id']]);
                TaskHistory::log((int) $task['id'], $actor, 'board', ['from' => $from, 'to' => $to, 'reason' => 'نگاشت وضعیت هنگام انتشار فرآیند']);
            }

            DB::update('projects', ['workflow_config' => $encoded], 'id=?', [$project]);
            unset(self::$cache[$project], self::$storedStatuses[$project]);
            self::$viewScopes = [];
            BoardConfig::flush($project);
            return $config['role_workflow'];
        });
    }

    public static function role(int $project, int $actor): ?string
    {
        $key = "$project:$actor";
        if (!array_key_exists($key, self::$roles)) self::$roles[$key] = self::resolveRole($project, $actor);
        return self::$roles[$key];
    }

    private static function resolveRole(int $project, int $actor): ?string
    {
        $row = DB::one('SELECT p.user_id AS owner, m.* FROM projects p
            JOIN users u ON u.id=? AND u.status=\'active\' AND u.is_bot=0
            LEFT JOIN project_members m ON m.project_id=p.id AND m.user_id=u.id
            WHERE p.id=? AND p.blocked_at IS NULL', [$actor, $project]);
        if (!$row) return null;
        if ((int) $row['owner'] === $actor) return 'ceo';
        if ($row['user_id'] === null) return null;
        return self::fromMember($row);
    }

    private static function fromMember(array $row): ?string
    {
        return match (Access::memberRole($row)) {
            'admin' => 'ceo', 'unit_manager' => 'unit_manager', 'supervisor' => 'supervisor',
            'member' => 'expert', 'none' => 'guest', default => null,
        };
    }

    /** Organizational authority is scoped to an active membership in this project. */
    public static function isCeo(int $project, int $actor): bool { return $project > 0 && $actor > 0 && self::role($project,$actor) === 'ceo'; }

    public static function ceoProjectIds(int $actor): array
    {
        if ($actor <= 0) return [];
        if (!array_key_exists($actor,self::$ceoProjects)) {
            $ids=[];
            foreach(DB::all("SELECT p.id AS project,p.user_id AS owner,m.* FROM projects p JOIN users u ON u.id=? AND u.status='active' AND u.is_bot=0 LEFT JOIN project_members m ON m.project_id=p.id AND m.user_id=u.id WHERE p.blocked_at IS NULL AND (p.user_id=u.id OR m.user_id IS NOT NULL)",[$actor]) as $row) {
                if ((int)$row['owner']===$actor || self::fromMember($row)==='ceo') $ids[]=(int)$row['project'];
            }
            self::$ceoProjects[$actor]=$ids;
        }
        return self::$ceoProjects[$actor];
    }

    public static function ceoTaskSql(int $actor,string $alias): string
    {
        $ids=self::ceoProjectIds($actor);return $ids ? "$alias.project_id IN (".implode(',',$ids).')' : '0=1';
    }

    public static function workflowOwner(int $project): ?int
    {
        $publication=self::publication($project);
        if (!empty($publication['owner_pid'])) return \KarlixLaravel\Shared\Core\Pid::id('users',$publication['owner_pid']);
        return (int)DB::value('SELECT user_id FROM projects WHERE id=?',[$project]) ?: null;
    }

    public static function canManage(int $project,int $actor): bool
    {
        if (self::isCeo($project,$actor)) return true;
        if (self::workflowOwner($project)!==$actor) return false;
        // Ownership is independent of the inferred organizational role, including custom packages.
        return (bool)DB::value("SELECT 1 FROM projects p JOIN users u ON u.id=? AND u.status='active' AND u.is_bot=0 WHERE p.id=? AND p.blocked_at IS NULL AND (p.user_id=u.id OR EXISTS (SELECT 1 FROM project_members m WHERE m.project_id=p.id AND m.user_id=u.id))",[$actor,$project]);
    }

    public static function allowsOperation(int $project, int $actor, string $operation, ?array $task = null): bool
    {
        if (self::isCeo($project,$actor)) return true;
        $permissions = self::active($project)['permissions'] ?? null;
        if ($permissions === null) return true;
        $role = self::role($project, $actor);
        return match ($permissions[$role][$operation] ?? null) {
            'visible' => true,
            'own' => $task !== null && (int) $task['user_id'] === $actor,
            'assigned' => $task !== null && Access::isAssignee($task, $actor),
            default => false,
        };
    }

    /** محدودیت دید نسخهٔ فعال باید پیش از صفحه‌بندی و جست‌وجو در SQL اعمال شود. */
    public static function taskViewSql(int $actor, string $alias): string
    {
        if ($actor <= 0) return '1=1';
        if (!array_key_exists($actor, self::$viewScopes)) {
            $scopes = [];
            $rows = DB::all('SELECT p.id AS project, p.user_id AS owner, p.workflow_config, m.*
                FROM projects p LEFT JOIN project_members m ON m.project_id=p.id AND m.user_id=?
                WHERE p.workflow_config IS NOT NULL AND (p.user_id=? OR m.user_id IS NOT NULL)', [$actor, $actor]);
            foreach ($rows as $row) {
                $graph = self::decode($row['workflow_config'])['role_workflow']['active'] ?? null;
                if ($graph === null) continue;
                $role = (int) $row['owner'] === $actor ? 'ceo' : self::fromMember($row);
                if ($role === 'ceo') continue;
                $scope = isset($graph['permissions']) ? ($graph['permissions'][$role]['view'] ?? 'deny') : 'visible';
                if ($role === 'guest' && $scope !== 'deny') $scope = $scope === 'own' ? 'both' : 'assigned';
                if ($scope !== 'visible') $scopes[$scope][] = (int) $row['project'];
            }
            self::$viewScopes[$actor] = $scopes;
        }
        $clauses = [];
        foreach (self::$viewScopes[$actor] as $scope => $projects) {
            $outside = "$alias.project_id NOT IN (" . implode(',', $projects) . ')';
            $condition = match ($scope) {
                'own' => " OR $alias.user_id=$actor",
                'assigned' => " OR $alias.assignee_id=$actor",
                'both' => " OR ($alias.user_id=$actor AND $alias.assignee_id=$actor)",
                default => '',
            };
            $clauses[] = "($alias.project_id IS NULL OR $outside$condition)";
        }
        return $clauses ? implode(' AND ', $clauses) : '1=1';
    }

    public static function targets(array $graph, array $task, int $actor, string $from, bool $administrative = true): array
    {
        $role = self::role((int) $task['project_id'], $actor);
        $assignee = Access::isAssignee($task, $actor);
        $requester = (int) $task['user_id'] === $actor;
        $targets = [];
        if ($role === null || ($role === 'guest' && !$assignee)) return $targets;
        $statuses = array_column($graph['statuses'], null, 'id');
        if ($role==='ceo' && $administrative) {
            $normal=self::targets($graph,$task,$actor,$from,false);
            foreach($statuses as $id=>$status) if($id!==$from && !empty($status['enabled'])) {
                $targets[$id]=['from'=>$from,'to'=>$id,'roles'=>['ceo'],'assignee_only'=>false,'requester_only'=>false,'reason_required'=>false,
                    'workflow_override'=>!isset($normal[$id]) || !empty($normal[$id]['reason_required'])];
            }
            return $targets;
        }

        if (isset($statuses[$from]['exit_roles']) && !in_array($role, $statuses[$from]['exit_roles'], true)) return [];
        foreach ($graph['transitions'] as $edge) {
            if ($edge['from'] === $from && in_array($role, $edge['roles'], true) &&
                (!isset($statuses[$edge['to']]['entry_roles']) || in_array($role, $statuses[$edge['to']]['entry_roles'], true)) &&
                (!$edge['assignee_only'] || $assignee) && (empty($edge['requester_only']) || $requester)) {
                $targets[$edge['to']] = $edge;
            }
        }
        $source = $statuses[$from] ?? [];
        if ($source && in_array('change_status', Access::boardPerms($task, $actor), true)) {
            foreach ($statuses as $id => $status) {
                if (RoleWorkflow::canEnterIndependent($source, $status)
                    && (!isset($status['entry_roles']) || in_array($role, $status['entry_roles'], true))) {
                    $targets[$id] = ['from' => $from, 'to' => $id, 'roles' => [$role],
                        'assignee_only' => false, 'requester_only' => false, 'reason_required' => false];
                }
            }
        }
        return $targets;
    }

    private static function decode(?string $raw): array
    {
        $config = json_decode((string) $raw, true);
        return is_array($config) ? $config : [];
    }
}
