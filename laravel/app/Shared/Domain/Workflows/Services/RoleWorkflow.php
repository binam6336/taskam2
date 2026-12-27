<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\Workflows\Services;
use KarlixLaravel\Shared\Domain\Access;

use DomainException;

final class RoleWorkflow
{
    public const ROLES = [
        'guest' => 'مهمان', 'expert' => 'کارشناس', 'supervisor' => 'سرپرست',
        'unit_manager' => 'مدیر واحد', 'ceo' => 'مدیرعامل',
    ];
    private const OPERATIONS = [
        'view', 'create_task', 'edit_info', 'edit_due', 'edit_meta', 'reassign', 'notes',
        'change_project', 'edit_project', 'add_member', 'remove_member', 'manage_permissions',
        'view_storage', 'view_analytics', 'manage_board', 'create_label',
    ];

    public static function defaultPermissions(): array
    {
        $out = ['guest' => ['view' => 'assigned']];
        foreach (['expert' => 'member', 'supervisor' => 'supervisor', 'unit_manager' => 'unit_manager', 'ceo' => 'admin'] as $role => $legacy) {
            [$tasks, $project] = Access::rolePackage($legacy);
            $rules = array_fill_keys(['view', 'create_task', ...$tasks, ...$project], 'visible');
            foreach (['edit_info', 'edit_due', 'edit_meta', 'notes', 'change_project'] as $operation) {
                $rules[$operation] ??= $role === 'ceo' ? 'visible' : 'own';
            }
            $out[$role] = array_intersect_key($rules, array_flip(self::OPERATIONS));
        }
        return $out;
    }

    public static function defaults(): array
    {
        $statuses = [
            'planning' => 'برنامه‌ریزی', 'todo' => 'صف تسک‌ها', 'doing' => 'در حال انجام',
            'review' => 'بررسی مبدأ (درخواست‌دهنده)', 'done' => 'تکمیل', 'cancelled' => 'کنسل شده',
        ];
        $managers = ['supervisor', 'unit_manager', 'ceo'];
        $edges = [];
        foreach (['planning' => 'todo', 'todo' => 'doing', 'doing' => 'review', 'review' => 'done'] as $from => $to) {
            $edges[] = ['from' => $from, 'to' => $to, 'roles' => ['expert', ...$managers],
                'requester_only' => $from === 'review'];
            if ($to !== 'done') {
                $edges[] = ['from' => $to, 'to' => $from, 'roles' => $managers];
            }
        }
        foreach (array_keys($statuses) as $from) {
            if ($from !== 'done' && $from !== 'cancelled') {
                $edges[] = ['from' => $from, 'to' => 'cancelled', 'roles' => $managers, 'reason_required' => true];
            }
        }
        return [
            'start' => 'planning',
            'statuses' => array_map(static fn(string $id, string $label): array => ['id' => $id, 'label' => $label, 'column' => $id], array_keys($statuses), $statuses),
            'transitions' => $edges,
        ];
    }

    public static function fromBoard(array $board): array
    {
        $columns = array_values(array_filter($board['columns'], static fn(array $column): bool => self::isStatusKey($column['key'])));
        $statuses = array_map(static fn(array $column): array => [
            'id' => $column['key'], 'label' => $column['label'], 'column' => $column['key'],
        ], $columns);
        $keys = array_column($statuses, 'id');
        $working = array_values(array_diff($keys, ['done', 'cancelled', 'review']));
        $start = in_array($board['start'], $working, true) ? $board['start'] : $working[0];
        $managers = ['supervisor', 'unit_manager', 'ceo'];
        $roles = ['expert', ...$managers];
        $edges = [];
        foreach ($working as $index => $from) {
            $to = $working[$index + 1] ?? 'review';
            $edges[] = ['from' => $from, 'to' => $to, 'roles' => $roles];
            $edges[] = ['from' => $to, 'to' => $from, 'roles' => $managers];
        }
        $edges[] = ['from' => 'review', 'to' => 'done', 'roles' => $roles, 'requester_only' => true];
        foreach ([...$working, 'review'] as $from) {
            $edges[] = ['from' => $from, 'to' => 'cancelled', 'roles' => $managers, 'reason_required' => true];
        }
        return ['start' => $start, 'statuses' => $statuses, 'transitions' => $edges];
    }

    public static function preview(array $draft, array $counts): array
    {
        $statuses = [];
        foreach (self::rows($draft, 'statuses') as $row) {
            $id = $row['id'] ?? null;
            $label = $row['label'] ?? null;
            $enabled = $row['enabled'] ?? true;
            $independent = $row['independent'] ?? false;
            $position = [];
            foreach (['x', 'y'] as $axis) {
                if (!array_key_exists($axis, $row)) continue;
                if (!is_int($row[$axis]) || $row[$axis] < 0 || $row[$axis] > 24000) {
                    throw new DomainException('عنوان، شناسه، موقعیت یا ستون وضعیت معتبر نیست.');
                }
                $position[$axis] = $row[$axis];
            }
            if (!self::isStatusKey($id) || isset($statuses[$id]) ||
                !is_string($label) || trim($label) === '' || mb_strlen($label) > 80 ||
                !is_bool($enabled)) {
                throw new DomainException('عنوان، شناسه، موقعیت یا ستون وضعیت معتبر نیست.');
            }
            $status = ['id' => $id, 'label' => trim($label), 'column' => $id, 'enabled' => $enabled] + $position;
            if (!is_bool($independent) || ($independent && in_array($id, ['done', 'cancelled'], true))) {
                throw new DomainException('فقط وضعیت‌های کاری می‌توانند مستقل باشند.');
            }
            if ($independent) $status['independent'] = true;
            foreach (['entry_roles', 'exit_roles'] as $gate) {
                if (!array_key_exists($gate, $row)) continue;
                if (!is_array($row[$gate]) || !array_is_list($row[$gate])) throw new DomainException('نقش انتقال معتبر نیست.');
                foreach ($row[$gate] as $role) {
                    if (!is_string($role) || !isset(self::ROLES[$role])) throw new DomainException('نقش انتقال معتبر نیست.');
                }
                $status[$gate] = array_values(array_unique($row[$gate]));
            }
            if (isset($row['color'])) {
                if (!is_string($row['color']) || !preg_match('/\A#[a-f0-9]{6}\z/i', $row['color'])) {
                    throw new DomainException('رنگ وضعیت معتبر نیست.');
                }
                $status['color'] = strtolower($row['color']);
            }
            $statuses[$id] = $status;
        }
        $active = array_filter($statuses, static fn(array $status): bool => $status['enabled']);
        $start = $draft['start'] ?? null;
        if (!self::isStatusKey($start) || !isset($active[$start], $active['done'], $active['cancelled']) || in_array($start, ['done', 'cancelled'], true)) {
            throw new DomainException('فرآیند باید وضعیت شروع کاری و دو وضعیت پایانی فعال داشته باشد.');
        }
        $edges = [];
        $incoming = [];
        foreach (self::rows($draft, 'transitions') as $row) {
            $from = $row['from'] ?? null;
            $to = $row['to'] ?? null;
            $roles = $row['roles'] ?? null;
            $assigneeOnly = $row['assignee_only'] ?? false;
            $requesterOnly = $row['requester_only'] ?? false;
            $reasonRequired = $row['reason_required'] ?? false;
            if (!self::isStatusKey($from) || !self::isStatusKey($to) || $from === $to || !isset($active[$from], $active[$to]) ||
                isset($edges[$from][$to]) || !is_array($roles) || !array_is_list($roles) || !$roles ||
                !is_bool($assigneeOnly) || !is_bool($requesterOnly) || !is_bool($reasonRequired)) {
                throw new DomainException('مبدأ، مقصد یا شروط انتقال معتبر نیست.');
            }
            if (!empty($active[$to]['independent'])) {
                throw new DomainException('وضعیت مستقل نمی‌تواند اتصال ورودی داشته باشد.');
            }
            foreach ($roles as $role) {
                if (!is_string($role) || !isset(self::ROLES[$role])) throw new DomainException('نقش انتقال معتبر نیست.');
            }
            $edges[$from][$to] = ['from' => $from, 'to' => $to, 'roles' => array_values(array_unique($roles)),
                'assignee_only' => $assigneeOnly, 'requester_only' => $requesterOnly, 'reason_required' => $reasonRequired];
            if (isset($row['routing'])) {
                $routing = $row['routing'];
                if (!is_array($routing) || array_diff(array_keys($routing), ['source', 'target', 'bend'])) throw new DomainException('تنظیم مسیر اتصال معتبر نیست.');
                $clean = [];
                foreach (['source', 'target'] as $side) {
                    if (!isset($routing[$side])) continue;
                    if (!is_string($routing[$side]) || !in_array($routing[$side], ['left', 'right', 'top', 'bottom'], true)) throw new DomainException('تنظیم مسیر اتصال معتبر نیست.');
                    $clean[$side] = $routing[$side];
                }
                if (isset($routing['bend'])) {
                    if (!is_array($routing['bend']) || array_diff(array_keys($routing['bend']), ['x','y'])) throw new DomainException('تنظیم مسیر اتصال معتبر نیست.');
                    foreach (['x','y'] as $axis) {
                        $v = $routing['bend'][$axis] ?? null;
                        if ((!is_int($v) && !is_float($v)) || !is_finite((float)$v) || $v < 0 || $v > 24000) throw new DomainException('تنظیم مسیر اتصال معتبر نیست.');
                        $clean['bend'][$axis] = round($v);
                    }
                }
                if ($clean) $edges[$from][$to]['routing'] = $clean;
            }
            $incoming[$to][$from] = true;
        }
        $paths = $edges;
        $inputs = $incoming;
        foreach ($active as $id => $status) {
            if (empty($status['independent'])) continue;
            foreach ($active as $from => $source) {
                if (!self::canEnterIndependent($source, $status)) continue;
                $paths[$from][$id] = true;
                $inputs[$id][$from] = true;
            }
        }
        $reachable = self::reachable([$start], $paths);
        $canFinish = self::reachable(['done', 'cancelled'], $inputs);
        $impact = array_diff_key($counts, $active);
        $transitions = [];
        foreach ($edges as $outgoing) foreach ($outgoing as $edge) $transitions[] = $edge;
        return [
            'draft' => ['start' => $start, 'statuses' => array_values($statuses), 'transitions' => $transitions]
                + self::operationalPermissions($draft),
            'diagnostics' => [
                'unreachable' => array_keys(array_diff_key($active, $reachable)),
                'without_input' => array_keys(array_diff_key($active, $inputs, [$start => true])),
                'without_output' => array_keys(array_diff_key($active, $paths, ['done' => true, 'cancelled' => true])),
                'without_terminal_path' => array_keys(array_diff_key($active, $canFinish)),
            ],
            'mapping_required' => (object) $impact,
            'affected_tasks' => array_sum($impact),
        ];
    }

    public static function canEnterIndependent(array $from, array $to): bool
    {
        return !empty($from['enabled']) && !empty($to['enabled']) && !empty($to['independent'])
            && $from['id'] !== $to['id'] && !in_array($from['id'], ['done', 'cancelled', 'archived'], true)
            && !in_array($to['id'], ['done', 'cancelled', 'archived'], true);
    }

    private static function reachable(array $pending, array $edges): array
    {
        $reachable = [];
        while ($pending) {
            $id = array_pop($pending);
            if (isset($reachable[$id])) continue;
            $reachable[$id] = true;
            foreach ($edges[$id] ?? [] as $to => $_) $pending[] = $to;
        }
        return $reachable;
    }

    private static function operationalPermissions(array $draft): array
    {
        if (!array_key_exists('permissions', $draft)) return [];
        $permissions = $draft['permissions'];
        if (!is_array($permissions)) throw new DomainException('جدول دسترسی عملیاتی معتبر نیست.');
        foreach ($permissions as $role => $rules) {
            if (!isset(self::ROLES[$role]) || !is_array($rules)) throw new DomainException('جدول دسترسی عملیاتی معتبر نیست.');
            foreach ($rules as $operation => $scope) {
                if (!in_array($operation, self::OPERATIONS, true) || !in_array($scope, ['own', 'assigned', 'visible'], true)) {
                    throw new DomainException('جدول دسترسی عملیاتی معتبر نیست.');
                }
            }
        }
        $permissions['ceo']=array_fill_keys(self::OPERATIONS,'visible');
        return ['permissions' => $permissions];
    }

    public static function isStatusKey(mixed $value): bool
    {
        return is_string($value) && $value !== 'archived' && $value !== 'rework'
            && preg_match('/\A[a-z][a-z0-9_]{0,23}\z/', $value) === 1;
    }

    private static function rows(array $draft, string $field): array
    {
        $rows = $draft[$field] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) throw new DomainException('ساختار پیش‌نویس فرآیند معتبر نیست.');
        foreach ($rows as $row) {
            if (!is_array($row)) throw new DomainException('ساختار پیش‌نویس فرآیند معتبر نیست.');
        }
        return $rows;
    }
}
