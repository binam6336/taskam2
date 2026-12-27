<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Workflows\Services;
use KarlixLaravel\Shared\Domain\Projects\Services\ProjectService;
use KarlixLaravel\Shared\Domain\Access;

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Pid;

/** گراف کاربران واقعی؛ شناسه‌های عمومی در JSON و مجوزهای موجود پروژه، بدون نقش تازه. */
final class WorkflowGraph
{
    public const LABELS = ProjectWorkflow::LABELS + ['none' => 'بدون دسترسی', 'custom' => 'سفارشی'];

    public static function people(int $project, int $actor): array
    {
        $creator = (int) DB::value('SELECT user_id FROM projects WHERE id=?', [$project]);
        $out = [];
        foreach (DB::all("SELECT id, first_name, last_name, avatar FROM users WHERE status='active' AND is_bot=0 AND (id=? OR id IN (SELECT user_id FROM project_members WHERE project_id=?)) ORDER BY id", [$creator, $project]) as $u) {
            $id = (int) $u['id'];
            $row = DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?', [$project, $id]);
            $role = $id === $creator ? 'admin' : Access::memberRole($row ?? []);
            $roles = [$role];
            foreach (array_keys(Access::ROLES) as $candidate) if (self::mayAssign($project, $actor, $id, $candidate)) $roles[] = $candidate;
            $out[] = ['id' => pid('users', $u), 'name' => full_name($u), 'avatar' => avatar_url($u['avatar']), 'initial' => initial(full_name($u)),
                'role' => $role, 'route_role' => ProjectWorkflow::role($project, $id), 'can_review' => in_array('complete', Access::projectTaskPerms($project, $id), true),
                'access_revision' => hash('sha256',json_encode([$row['task_permissions'] ?? null,$row['permissions'] ?? null,$row['board_permissions'] ?? null,$row['board_view_users'] ?? null,$row['board_limits']??null,BoardConfig::project($project)])),
                'default_limit'=>Access::roleLimit($project,$id),'access'=>MemberAccess::data($project,$id,$row),'can_customize'=>MemberAccess::canEdit($project,$actor,$id), 'creator' => $id === $creator, 'roles' => array_values(array_unique($roles))];
        }
        return $out;
    }

    private static function mayAssign(int $project, int $actor, int $target, string $role): bool
    {
        $creator = (int) DB::value('SELECT user_id FROM projects WHERE id=?', [$project]);
        if ($target === $creator || !Access::projectCan($project, $actor, 'manage_permissions') || !ProjectService::canManageMember($project, $actor, $target)) return false;
        $pkg = Access::rolePackage($role);
        if (!$pkg) return false;
        if ($actor === $creator) return true;
        [$t, $p, $b, $all] = $pkg;
        $own = DB::one('SELECT board_view_users FROM project_members WHERE project_id=? AND user_id=?', [$project, $actor]);
        return !array_diff($t, Access::projectTaskPerms($project, $actor) ?? []) && !array_diff($p, Access::projectPerms($project, $actor))
            && !array_diff($b, Access::projectBoardPerms($project, $actor)) && (!$all || Access::viewAll($own['board_view_users'] ?? null));
    }

    public static function roster(array $people): string
    {
        return hash('sha256', json_encode(array_map(static fn($p) => [$p['id'], $p['role'], $p['access_revision']], $people)));
    }

    /** کنترل صرفاً ساختاری برای snapshot؛ اعتبار عضویت و مجوز جداگانه و تازه سنجیده می‌شود. */
    public static function valid($graph): bool
    {
        if (!is_array($graph) || !is_array($graph['nodes'] ?? null) || !$graph['nodes'] || strlen(json_encode($graph)) > 58000) return false;
        $nodes = $graph['nodes'];
        foreach ($nodes as $id => $n) {
            if (!is_string($id) || !preg_match('/^[2-9a-hjkmnp-z]{12}$/D', $id) || !is_array($n) || !is_string($n['role'] ?? null) || !isset(self::LABELS[$n['role']]) || $n['role'] === 'done') return false;
            if (!is_numeric($n['x'] ?? null) || !is_numeric($n['y'] ?? null) || !is_finite((float)$n['x']) || !is_finite((float)$n['y']) || $n['x'] < 0 || $n['x'] > 24000 || $n['y'] < 0 || $n['y'] > 24000) return false;
            if ($n['role'] === 'none') { if (($n['next'] ?? null) !== null) return false; continue; }
        }
        foreach ($nodes as $id => $n) {
            if ($n['role'] === 'none') continue;
            $seen = []; $cursor = $id;
            while ($cursor !== 'done') {
                if (isset($seen[$cursor]) || !isset($nodes[$cursor]) || $nodes[$cursor]['role'] === 'none') return false;
                $seen[$cursor] = true; $cursor = $nodes[$cursor]['next'] ?? null;
                if (!is_string($cursor)) return false;
            }
        }
        return true;
    }

    /** چیدمان لایه‌ای از تحویل تا تکمیل؛ ترتیب ورودی ثابت و ردیف‌ها وسط‌چین و بدون هم‌پوشانی‌اند. */
    public static function arrange(array $nodes): array
    {
        if (!$nodes) return [];
        $depths=[]; $groups=[];
        foreach ($nodes as $id=>$n) {
            $cursor=$id; $seen=[]; $depth=0;
            while ($cursor!=='done' && isset($nodes[$cursor]) && !isset($seen[$cursor])) { $seen[$cursor]=true; $depth++; $cursor=$nodes[$cursor]['next'] ?? ''; }
            $depths[$id]=$cursor==='done'?$depth:0;
        }
        $top=max(1,...array_values($depths));
        foreach ($nodes as $id=>$n) $groups[$depths[$id] ?: $top][]=$id;
        ksort($groups); $order=['done'=>0];
        foreach ($groups as &$ids) {
            // شاخه‌های مقصد مشترک کنار هم قرار می‌گیرند؛ ترتیب برابر همان ترتیب اعضای پروژه است.
            usort($ids,static fn($a,$b)=>($order[$nodes[$a]['next'] ?? ''] ?? PHP_INT_MAX)<=>($order[$nodes[$b]['next'] ?? ''] ?? PHP_INT_MAX));
            foreach ($ids as $i=>$id) $order[$id]=$i;
        }
        unset($ids); krsort($groups);
        $columns=min(6,max(array_map('count',$groups))); $width=max(780,$columns*288-64+160); $y=80;
        foreach ($groups as $ids) {
            foreach (array_chunk($ids,6) as $row) {
                $left=($width-(count($row)*288-64))/2;
                foreach ($row as $i=>$id) { $nodes[$id]['x']=(int)round($left+$i*288); $nodes[$id]['y']=$y; }
                $y+=220;
            }
        }
        return $nodes;
    }

    public static function editor(int $project, int $actor): array
    {
        $people = self::people($project, $actor); $cfg = ProjectWorkflow::config($project); $board = BoardConfig::project($project);
        $nodes = []; $suggestions = []; $rank = ['member'=>0, 'none'=>0, 'custom'=>1, 'supervisor'=>1, 'unit_manager'=>2, 'admin'=>3];
        foreach ($people as $i => $p) $nodes[$p['id']] = ['role'=>$p['role'], 'next'=>$p['role']==='none'?null:'done', 'x'=>80 + ($i % 3) * 300, 'y'=>80 + intdiv($i,3)*170];
        $suggestions[] = ['id'=>'direct', 'title'=>'سریع و مستقیم', 'reason'=>'مناسب کارهای مستقل؛ پایان کار هر نفر، تکمیل نهایی است.', 'nodes'=>$nodes];
        $creator = array_values(array_filter($people, static fn($p) => $p['creator']))[0];
        if (count($people) > 1) {
            $hub = $nodes;
            foreach ($people as $p) if (!$p['creator'] && $p['role'] !== 'none') $hub[$p['id']]['next'] = $creator['id'];
            $suggestions[] = ['id'=>'team', 'title'=>'بررسی متمرکز تیم', 'reason'=>'برای تیم '.fa_num(count($people)).' نفره؛ همهٔ تحویل‌ها به سازندهٔ پروژه می‌رسند.', 'nodes'=>$hub];
            $chain = $nodes;
            foreach ($people as $p) {
                if ($p['role']==='none') continue;
                $r = $rank[$p['role']];
                $eligible = array_values(array_filter($people, static fn($q) => $q['can_review'] && $rank[$q['role']] > $r));
                usort($eligible, static fn($a,$b) => $rank[$a['role']] <=> $rank[$b['role']]);
                $chain[$p['id']]['next'] = $eligible[0]['id'] ?? 'done';
            }
            if ($chain !== $hub && $chain !== $nodes) $suggestions[] = ['id'=>'full','title'=>'تأیید چندمرحله‌ای','reason'=>'هماهنگ با '.fa_num(count($board['columns'])).' ستون بورد؛ تحویل به نزدیک‌ترین نقش بالاتر و سپس تکمیل.', 'nodes'=>$chain];
        }
        $working = count(array_filter($board['columns'],static fn($c)=>!in_array($c['key'],BoardConfig::FIXED,true)));
        $recommended = count($people)<=1 || (count($people)<=3 && $working<=2) ? 'direct' : (count($people)>4 && $working>=3 && in_array('full',array_column($suggestions,'id'),true) ? 'full' : 'team');
        foreach ($suggestions as &$suggestion) { $suggestion['recommended']=$suggestion['id']===$recommended; $suggestion['nodes']=self::arrange($suggestion['nodes']); }
        unset($suggestion);
        $graph = $cfg['graph'] ?? null; $stale = false;
        if ($graph && self::valid($graph)) {
            $stale = array_keys($graph['nodes']) !== array_keys($nodes);
            foreach ($nodes as $id => &$n) {
                if (isset($graph['nodes'][$id])) { $n = $graph['nodes'][$id]; if ($n['role'] !== $people[array_search($id,array_column($people,'id'))]['role']) $stale=true; $n['role']=$people[array_search($id,array_column($people,'id'))]['role']; }
                if ($n['role']==='none') $n['next']=null;
            }
            unset($n);
        } elseif ($cfg) {
            // تبدیل دیداری مسیر نقش‌های قبلی؛ تا ذخیرهٔ صریح، موتور قدیمی تغییر نمی‌کند.
            foreach ($people as $p) { $target=$cfg['routes'][$p['route_role']] ?? 'done'; if ($p['role']==='none') continue; $match=array_values(array_filter($people,static fn($q)=>$q['route_role']===$target && $q['can_review'] && $q['id']!==$p['id'])); $nodes[$p['id']]['next']=$target==='done'?'done':($match[0]['id'] ?? null); }
            $nodes=self::arrange($nodes);
        } else $nodes = $suggestions[array_search($recommended,array_column($suggestions,'id'))]['nodes'];
        return ['people'=>$people,'graph'=>['nodes'=>$nodes], 'roster'=>self::roster($people), 'suggestions'=>$suggestions,'graph_stale'=>$stale,
            'access_catalogue'=>MemberAccess::catalogue($project,$actor), 'can_edit_access'=>Access::projectCan($project,$actor,'manage_permissions'), 'role_labels'=>self::LABELS, 'board'=>['columns'=>count($board['columns']),'custom'=>!empty($board['custom']),'working_columns'=>$working,'review'=>BoardConfig::label($project,'review'),'done'=>BoardConfig::label($project,'done')]];
    }

    /** همهٔ نقش‌ها و مسیرها پیش از اولین UPDATE اعتبارسنجی می‌شوند. */
    public static function prepare(int $project, int $actor, $graph, string $roster): array
    {
        if (is_array($graph['nodes'] ?? null)) foreach ($graph['nodes'] as &$node) { if (is_array($node) && ($node['next'] ?? null) === '') $node['next'] = null; }
        unset($node);
        if(!is_array($graph)||!is_array($graph['nodes']??null)||strlen(json_encode($graph))>512000)throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
        $structure=['nodes'=>[]];foreach($graph['nodes'] as $pid=>$entry)$structure['nodes'][$pid]=is_array($entry)?array_intersect_key($entry,array_flip(['role','next','x','y'])):$entry;
        if (!self::valid($structure)) throw new \DomainException('اتصال‌ها باید معتبر، بدون حلقه و برای همهٔ کاربران فعال منتهی به تکمیل‌شده باشند.');
        $people = self::people($project, $actor);
        if (!hash_equals(self::roster($people), $roster)) throw new \DomainException('اعضا، ستون‌ها یا دسترسی‌های پروژه تغییر کرده‌اند؛ صفحه را تازه کنید.');
        $nodes = $graph['nodes']; $a = array_keys($nodes); $b = array_column($people,'id'); sort($a); sort($b);
        if ($a !== $b) throw new \DomainException('کارت‌ها باید دقیقاً اعضای فعال همین پروژه باشند.');
        $changes = [];
        foreach ($people as $p) {
            $n = $nodes[$p['id']]; $uid = Pid::id('users',$p['id']);
            $value=$n['access']??null;
            if($p['role']!==$n['role'] && $n['role']!=='custom' && (!in_array($n['role'],$p['roles'],true)||!self::mayAssign($project,$actor,$uid,$n['role'])))throw new \DomainException('اجازهٔ واگذاری این نقش را ندارید.');
            if($value===null && $p['role']!==$n['role'])$value=MemberAccess::fromRole($project,$actor,$uid,$n['role']);
            if($value!==null){$updates=MemberAccess::prepare($project,$actor,$uid,$value);if($updates)$changes[$uid]=$updates;}
            $effective=$changes[$uid]??[];
            $n['role']=$effective?Access::memberRole($effective):$p['role'];
            if($n['role']==='none')$n['next']=null;
            $nodes[$p['id']] = ['role'=>$n['role'],'next'=>$n['next'] ?? null,'x'=>round((float)$n['x']),'y'=>round((float)$n['y'])];
        }
        foreach ($nodes as $n) {
            $target = $n['next']; if (!$target || $target==='done') continue;
            $person = $people[array_search($target,array_column($people,'id'))];$targetId=Pid::id('users',$target);$can=isset($changes[$targetId])?in_array('complete',Access::decode($changes[$targetId]['task_permissions'],array_keys(Access::TASK_PERMS)),true):$person['can_review'];
            if (!$can) throw new \DomainException('مقصد پیکان باید کاربری با دسترسی بررسی و تکمیل باشد.');
        }
        if(!self::valid(['nodes'=>$nodes]))throw new \DomainException('اتصال‌ها باید معتبر، بدون حلقه و برای همهٔ کاربران فعال منتهی به تکمیل‌شده باشند.');
        return [['nodes'=>$nodes],$changes];
    }

    public static function applyRoles(int $project, array $changes): void
    {
        if (!$changes) return;
        $waiting = DB::all("SELECT * FROM tasks WHERE project_id=? AND board_status = 'review' AND is_completed=0 AND archived_at IS NULL AND blocked_at IS NULL FOR UPDATE",[$project]);
        $members = DB::column('SELECT user_id FROM project_members WHERE project_id=? UNION SELECT user_id FROM projects WHERE id=?',[$project,$project]);
        $probes = [];
        foreach ($waiting as $t) {
            $state = ProjectWorkflow::state($t);
            if (!$state) { if ($t['board_status']==='review') $probes[]=$t; continue; }
            $t['board_status']='review';
            if (isset($state['graph'])) {
                $target = $state['target_user'];
                while ($target !== 'done') {
                    $probe=$t; $copy=$state; $copy['target_user']=$target; $copy['stage']=self::stage($copy,$target); $probe['workflow_state']=json_encode($copy); $probes[]=$probe;
                    $target=$state['graph']['nodes'][$target]['next'];
                }
            } else {
                $stage=$state['stage'];
                while ($stage!=='done') { $probe=$t; $copy=$state; $copy['stage']=$stage; $probe['workflow_state']=json_encode($copy); $probes[]=$probe; $stage=$state['routes'][$stage]; }
            }
        }
        $had=[];
        foreach ($probes as $i=>$t) foreach ($members as $uid) if (Access::canApprove($t,(int)$uid)) { $had[$i]=true; break; }
        // این متد ممکن است در تراکنش فراخواننده باشد؛ شکست هیچ تغییر نقشی باقی نمی‌گذارد.
        DB::run('SAVEPOINT kx_workflow_roles');
        try {
            foreach ($changes as $uid => $fields) {if(array_is_list($fields)){[$t,$p,$b,$all]=$fields;$fields=['task_permissions'=>json_encode($t),'permissions'=>json_encode($p),'board_permissions'=>json_encode($b),'board_view_users'=>json_encode($all?'all':[])];}DB::update('project_members',$fields,'project_id=? AND user_id=?',[$project,$uid]);}
            Access::forgetProjectRoles();
            foreach ($probes as $i=>$t) {
                if (!isset($had[$i])) continue;
                $any=false;
                foreach ($members as $uid) if (Access::canApprove($t,(int)$uid)) { $any=true; break; }
                if (!$any) throw new \DomainException('این تغییر نقش، تسک منتظر بررسی را بدون بررسی‌کننده می‌گذارد؛ ابتدا صف فعلی را تعیین تکلیف کنید.');
            }
            DB::run('RELEASE SAVEPOINT kx_workflow_roles');
        } catch (\Throwable $e) {
            DB::run('ROLLBACK TO SAVEPOINT kx_workflow_roles');
            DB::run('RELEASE SAVEPOINT kx_workflow_roles');
            Access::forgetProjectRoles();
            throw $e;
        }
    }

    public static function name(string $pid): string
    {
        $u=DB::one('SELECT first_name,last_name FROM users WHERE pid=?',[$pid]);
        return $u ? full_name($u) : 'کاربر پیشین';
    }
    public static function stage(array $s, string $target): string { return $target==='done'?'done':self::routeRole($s['graph']['nodes'][$target]['role']); }
    public static function routeRole(string $role): string { return isset(ProjectWorkflow::TARGETS[$role]) ? $role : 'supervisor'; }
}
