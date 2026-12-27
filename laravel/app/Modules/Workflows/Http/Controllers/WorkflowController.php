<?php
declare(strict_types=1);
namespace KarlixLaravel\Modules\Workflows\Http\Controllers;
use KarlixLaravel\Shared\Http\Controllers\Controller;

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Persistence\Repositories\ProjectModel;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig;
use KarlixLaravel\Shared\Domain\Workflows\Services\ProjectWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease;
use KarlixLaravel\Shared\Domain\Workflows\Services\WorkflowGraph;

final class WorkflowController extends Controller
{
    protected function uid(): int { return (int) ($this->request->params['_api_user'] ?? parent::uid()); }

    private function project(string $id): array
    {
        $p = ProjectModel::find((int) $id);
        if (!$p || !empty($p['blocked_at']) || !Access::isProjectMember((int) $id, $this->uid())) $this->fail('پروژه یافت نشد.', 404);
        return $p;
    }

    public function show(string $id)
    {
        $p = $this->project($id);
        $role = RoleWorkflowRelease::role((int) $id, $this->uid());
        if ($role === 'guest' && RoleWorkflowRelease::active((int) $id) !== null) {
            $this->fail('پروژه یافت نشد.', 404);
        }
        if (!$this->request->isApi() && !$this->request->isAjax()) {
            $designer = $this->roleDesignerState($p, null);
            $this->view('projects/workflow', [
                'project' => ['id' => pid('projects', $p), 'title' => $p['title']],
                'designer' => $designer,
            ], ['title' => 'فرآیند • ' . $p['title'], 'page' => 'projects']);
            return;
        }
        $cfg = ProjectWorkflow::config((int) $id);
        $data = ['project' => ['id' => pid('projects', $p), 'title' => $p['title']], 'routes' => $cfg['routes'] ?? ProjectWorkflow::DEFAULTS,
            'revision' => $cfg['revision'] ?? '', 'enabled' => $cfg !== null, 'can_edit' => ProjectWorkflow::canManage((int) $id, $this->uid()),
            'labels' => ProjectWorkflow::LABELS, 'targets' => ProjectWorkflow::TARGETS, 'members' => ProjectWorkflow::members((int) $id)] + WorkflowGraph::editor((int)$id, $this->uid());
        $data['role_workflow'] = RoleWorkflowRelease::active((int) $id);
        if ($data['role_workflow'] === null && $role !== 'guest') {
            $data['role_workflow_draft'] = RoleWorkflowRelease::designerDraft((int) $id, null);
        }
        if ($this->request->isApi()) $this->json(['success'=>true,'status'=>'success','data'=>$data]);
        if ($this->request->isAjax()) $this->ok('', $data);
    }

    public function previewRoleWorkflow(string $id)
    {
        $this->rateLimit('project_workflow', 30);
        $p = $this->project($id);
        if (!ProjectWorkflow::canManage((int) $id, $this->uid())) {
            $this->fail('اجازهٔ ویرایش فرآیند این پروژه را ندارید.', 403);
        }
        $draft = $this->request->input('draft');
        if (is_string($draft)) {
            $draft = strlen($draft) <= 512000 ? json_decode($draft, true) ?? false : false;
        }
        if ($draft !== null && !is_array($draft)) {
            $this->fail('ساختار پیش‌نویس فرآیند معتبر نیست.', 422);
        }
        return $this->json(['success' => true, 'status' => 'success', 'data' => $this->roleDesignerState($p, $draft)]);
    }

    private function roleDesignerState(array $p, ?array $draft): array
    {
        $project = (int) $p['id'];
        $publication = RoleWorkflowRelease::publication($project);
        $draft ??= RoleWorkflowRelease::designerDraft($project, $publication['active']);
        $actor = $this->uid();
        $scope = Access::boardViewScope($project, $actor);
        $params = [$project];
        $where = TaskModel::confidentialSql($actor);
        if ($scope !== null) {
            $where .= ' AND (t.user_id = ? OR t.assignee_id = ?';
            array_push($params, $actor, $actor);
            if ($scope) {
                $where .= ' OR t.assignee_id IN (' . DB::in($scope) . ')';
                array_push($params, ...$scope);
            }
            $where .= ')';
        }
        $counts = [];
        $rows = DB::all(
            'SELECT t.board_status, t.is_completed, COUNT(*) AS total FROM tasks t
             WHERE t.project_id = ? AND t.archived_at IS NULL AND t.blocked_at IS NULL AND ' . $where .
            ' GROUP BY t.board_status, t.is_completed',
            $params
        );
        foreach ($rows as $row) {
            $status = (int) $row['is_completed'] === 1 ? 'done' : $row['board_status'];
            $counts[$status] = ($counts[$status] ?? 0) + (int) $row['total'];
        }
        try {
            $preview = RoleWorkflow::preview($draft, $counts);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $canPublish = RoleWorkflowRelease::canManage($project,$actor);
        return $preview + [
            'roles' => RoleWorkflow::ROLES, 'revision' => $publication['revision'],
            'default_permissions' => $canPublish ? RoleWorkflow::defaultPermissions() : [],
            'active' => $publication['active'] !== null, 'can_publish' => $canPublish,
            'can_rollback' => $publication['active'] !== null && ($publication['can_rollback'] ?? true),
            'previous' => $canPublish ? $publication['previous'] : null,
            'legacy_columns' => $canPublish ? BoardConfig::legacyKeys($project) : [],
            'legacy_labels' => $canPublish ? BoardConfig::legacyLabels($project) : [],
            'current_columns' => $canPublish ? BoardConfig::keys($project) : [],
            'current_labels' => $canPublish ? array_map(static fn(array $status): string => $status['label'], BoardConfig::statuses($project)) : [],
            'visible_counts' => $canPublish ? (object) $counts : (object) [],
        ];
    }

    public function publishRoleWorkflow(string $id)
    {
        $this->rateLimit('project_workflow', 30);
        $this->project($id);
        $draft = $this->request->input('draft');
        if (is_string($draft)) $draft = strlen($draft) <= 512000 ? json_decode($draft, true) : null;
        if ($draft !== null && !is_array($draft)) $this->fail('ساختار پیش‌نویس فرآیند معتبر نیست.', 422);
        $rollback = $this->request->input('action') === 'rollback';
        $mapping = $this->request->input('mapping', []);
        if (is_string($mapping)) $mapping = strlen($mapping) <= 512000 ? json_decode($mapping, true) : null;
        if (!is_array($mapping)) $this->fail('ساختار پیش‌نویس فرآیند معتبر نیست.', 422);
        try {
            $release = RoleWorkflowRelease::publish((int) $id, $this->uid(), $this->request->str('revision', 32), $draft, $rollback, $mapping);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $e->getCode() ?: 422);
        }
        return $this->json(['success' => true, 'status' => 'success', 'data' => $release]);
    }

    public function allocateStatus(string $id)
    {
        $this->rateLimit('project_workflow', 30);
        $project = $this->project($id);
        if (!RoleWorkflowRelease::canManage((int)$id,$this->uid())) $this->fail('اجازهٔ ویرایش فرآیند این پروژه را ندارید.', 403);
        $keys = BoardConfig::keys((int) $id);
        do {
            $key = 's_' . bin2hex(random_bytes(10));
        } while (in_array($key, $keys, true));
        return $this->json(['success' => true, 'data' => ['key' => $key]]);
    }

    public function save(string $id)
    {
        $this->rateLimit('project_workflow', 30);
        $this->project($id);
        $graph=$this->request->input('graph');if(is_string($graph)){if(strlen($graph)>512000)$this->fail('ساختار دسترسی‌های عضو معتبر نیست.',422);$graph=json_decode($graph,true);if(!is_array($graph))$this->fail('ساختار دسترسی‌های عضو معتبر نیست.',422);}
        $r = ProjectWorkflow::save((int) $id, $this->uid(), $this->request->input('routes'), $this->request->str('revision', 32), $graph, $this->request->str('roster', 64));
        if ($this->request->isApi()) $this->json(['success'=>$r['ok'],'status'=>$r['ok']?'success':'error','message'=>$r['message'],'data'=>$r['data'],'error_code'=>$r['code']], $r['http']);
        $r['ok'] ? $this->ok($r['message'], $r['data']) : $this->fail($r['message'], $r['http'], ['error_code' => $r['code']]);
    }
}
