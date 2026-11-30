<?php
declare(strict_types=1);
namespace KarlixLaravel\Http\Controllers;

use KarlixLaravel\Repositories\ProjectModel;
use KarlixLaravel\Services\Access;
use KarlixLaravel\Services\ProjectWorkflow;
use KarlixLaravel\Services\WorkflowGraph;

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
        $cfg = ProjectWorkflow::config((int) $id);
        $data = ['project' => ['id' => pid('projects', $p), 'title' => $p['title']], 'routes' => $cfg['routes'] ?? ProjectWorkflow::DEFAULTS,
            'revision' => $cfg['revision'] ?? '', 'enabled' => $cfg !== null, 'can_edit' => ProjectWorkflow::canManage((int) $id, $this->uid()),
            'labels' => ProjectWorkflow::LABELS, 'targets' => ProjectWorkflow::TARGETS, 'members' => ProjectWorkflow::members((int) $id)] + WorkflowGraph::editor((int)$id, $this->uid());
        if ($this->request->isApi()) $this->json(['success'=>true,'status'=>'success','data'=>$data]);
        if ($this->request->isAjax()) $this->ok('', $data);
        $this->view('projects/workflow', ['workflow' => $data], ['title' => 'فرآیند • ' . $p['title'], 'page' => 'projects']);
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
