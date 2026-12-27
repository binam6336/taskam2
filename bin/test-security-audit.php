<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
ob_start(); // تست نشست پس از چاپ نتیجه‌ها هم باید هدر قابل نوشتن داشته باشد.
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
require BASE_PATH . '/laravel/bootstrap/app.php';
set_exception_handler(static function (Throwable $e): void { fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n"); exit(1); });
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\AI\Services\StoredAccess;
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
$n = 0;
function securityCheck(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); $GLOBALS['n']++; echo "PASS $label\n"; }
$paths=[];
DB::pdo()->beginTransaction();
try {
 foreach (['KarlixLaravel','App'] as $root) {
  $services = $root . '\\Services\\';
  $agent=$services.'Karlix\\BoardAgent'; $ops=$services.'Karlix\\BoardOps'; $export=$services.'Karlix\\Export'; $access=$services.'Access';
  $owner=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Owner','status'=>'active','password_hash'=>'fixture']);
  $actor=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'Actor','status'=>'active','password_hash'=>'fixture']);
  $project=DB::insert('projects',['user_id'=>$owner,'title'=>'Security fixture']);
  [$t,$pr,$b]=$access::rolePackage('member');
  DB::insert('project_members',['project_id'=>$project,'user_id'=>$actor,'permissions'=>json_encode($pr),'task_permissions'=>json_encode($t),'board_permissions'=>json_encode($b),'board_view_users'=>'"all"']);
  $secret='WITHDRAWN-CONTENT-'.bin2hex(random_bytes(6));
  $task=DB::insert('tasks',['user_id'=>$owner,'assignee_id'=>$owner,'project_id'=>$project,'title'=>$secret,'board_status'=>'todo']);
  $c=$agent::session($actor,null,$project,null,true); securityCheck($c!==null && $c->task($task)!==null,"$root visible fixture");
  DB::insert('ai_board_messages',['session_id'=>$c->session['id'],'role'=>'user','content'=>$secret,'blocks'=>json_encode(StoredAccess::seal($c,[]))]);
  DB::run('UPDATE ai_board_sessions SET title=? WHERE id=?',[$secret,$c->session['id']]);
  $blocks=[['type'=>'text','segs'=>[['t'=>'s','v'=>$secret]]],['type'=>'kpis','items'=>[['value'=>$secret]]],['type'=>'table','rows'=>[[$secret]]],['type'=>'preview','items'=>[['title'=>$secret]]],['type'=>'result','done'=>[['title'=>$secret]]],['type'=>'export','title'=>$secret]];
  $mid=$agent::note($c,$secret,$blocks,[['summary'=>$secret]]);
  DB::run('UPDATE ai_board_messages SET client_ref=? WHERE id=?',['ABCDEF0123456789',$mid]);
  DB::insert('ai_board_messages',['session_id'=>$c->session['id'],'role'=>'user','content'=>'current request','blocks'=>json_encode(StoredAccess::seal($c,[]))]);
  $history=new ReflectionMethod($agent,'history');
  securityCheck(str_contains(json_encode($agent::transcript($c)),$secret) && str_contains(json_encode($history->invoke(null,$c)),$secret),"$root authorized stored response/history retained");
  securityCheck($agent::status($c,'ABCDEF0123456789')['state']==='done',"$root authorized poll");
  $e=$export::make($c,'board','csv'); securityCheck($e['ok'],"$root real CSV export");parse_str(parse_url(html_entity_decode($e['block']['url']),PHP_URL_QUERY),$url);
  $resolved=$export::resolve($url['f'],(int)$url['e'],$url['s'],$actor);securityCheck($resolved!==null && str_contains(file_get_contents($resolved[0]),$secret),"$root signed export contains authorized real data");$paths[]=$resolved[0];
  DB::update('tasks',['is_confidential'=>1],'id=?',[$task]); $access::forgetProjectRoles();
  $c=$agent::session($actor,null,$project,$c->session['pid']);securityCheck($c->task($task)===null,"$root visibility revoked");
  securityCheck(!str_contains(json_encode($agent::transcript($c)),$secret) && !str_contains(json_encode($history->invoke(null,$c)),$secret),"$root every stored block and model history revalidated");
  securityCheck(!str_contains(json_encode($agent::sessions($actor,$project)),$secret) && !str_contains(json_encode($c->session['title']),$secret),"$root session titles do not leak withdrawn content");
  securityCheck($agent::status($c,'ABCDEF0123456789')['state']==='none',"$root old poll withheld");
  securityCheck($export::resolve($url['f'],(int)$url['e'],$url['s'],$actor)===null,"$root signed file denied after confidentiality change");
  $run=new ReflectionMethod($ops,'runBulk');$r=$run->invoke(null,$c,['tasks'=>[['id'=>$task]]]);
  securityCheck($r['fail']===1 && !isset($r['results'][0]['task']) && !str_contains(json_encode($r),$secret),"$root rejected bulk has no title/token/PID");
  $act=DB::insert('ai_actions',['pid'=>KarlixLaravel\Shared\Core\Pid::new(),'session_id'=>$c->session['id'],'user_id'=>$actor,'project_id'=>$project,'kind'=>'create_tasks','status'=>'applied','payload'=>'{}','payload_hash'=>hash('sha256','{}'),'undo'=>json_encode([['id'=>$task,'created'=>true]]),'expires_at'=>date('Y-m-d H:i:s',time()+1800),'applied_at'=>date('Y-m-d H:i:s')]);
  $r=$ops::undo($c,pid('ai_actions',$act));securityCheck(!str_contains(json_encode($r),$secret) && !isset($r['data']['block']['errors'][0]['task']),"$root undo has no inaccessible task metadata");
  DB::update('tasks',['is_confidential'=>0],'id=?',[$task]);$access::forgetProjectRoles();$c=$agent::session($actor,null,$project,$c->session['pid']);
  $e=$export::make($c,'board','csv');parse_str(parse_url(html_entity_decode($e['block']['url']),PHP_URL_QUERY),$url);$r=$export::resolve($url['f'],(int)$url['e'],$url['s'],$actor);$paths[]=$r[0];
  securityCheck($export::resolve($url['f'],(int)$url['e'],str_repeat('0',64),$actor)===null && $export::resolve($url['f'],time()-1,$url['s'],$actor)===null && $export::resolve($url['f'],(int)$url['e'],$url['s'],$owner)===null,"$root wrong signature/expiry/owner denied");
  DB::run('DELETE FROM project_members WHERE project_id=? AND user_id=?',[$project,$actor]);$access::forgetProjectRoles();
  securityCheck($export::resolve($url['f'],(int)$url['e'],$url['s'],$actor)===null,"$root file denied after project membership revocation");
  securityCheck(StoredAccess::open($c,[['type'=>'text','segs'=>[['t'=>'s','v'=>$secret]]]])===null,"$root unsealed legacy derived content fails closed");
 }
 // File controller policies, with real session identity and real support ticket records.
 $ticket=DB::insert('support_tickets',['user_id'=>$owner,'subject'=>'Security support fixture']);
 $name='audit-security-'.bin2hex(random_bytes(6)).'.txt';
 DB::insert('support_messages',['ticket_id'=>$ticket,'sender_id'=>$owner,'message'=>'fixture','attachment'=>$name]);
 foreach (['KarlixLaravel\\Shared\\Http\\Controllers\\FileController'=>'KarlixLaravel\\Shared\\Auth\\Authentication','KarlixLaravel\\Shared\\Http\\Controllers\\FileController'=>'KarlixLaravel\\Shared\\Auth\\Authentication'] as $controller=>$auth) {
  $method=new ReflectionMethod($controller,'allowed');$object=(new ReflectionClass($controller))->newInstanceWithoutConstructor();
  foreach ([['user',null,null,false],['admin','internal','[]',false],['admin','internal','["support_view"]',true],['admin','super',null,true]] as [$role,$admin,$permissions,$expected]) {
   DB::update('users',['role'=>$role,'admin_role'=>$admin,'admin_permissions'=>$permissions],'id=?',[$actor]);$user=DB::one('SELECT * FROM users WHERE id=?',[$actor]);$auth::login($user,KarlixLaravel\Shared\Core\Request::capture());
   securityCheck($method->invoke($object,'support_files',$name,$actor)===$expected,"$controller support_view policy $role/$admin");
  }
  $auth::login(DB::one('SELECT * FROM users WHERE id=?',[$owner]),KarlixLaravel\Shared\Core\Request::capture());securityCheck($method->invoke($object,'support_files',$name,$owner),"$controller ticket owner");
  securityCheck(!$method->invoke($object,'support_files','absent-security.txt',$actor),"$controller missing support file");
 }
} finally { if(session_status()===PHP_SESSION_ACTIVE) \KarlixLaravel\Shared\Core\Session::destroy(); DB::pdo()->rollBack();foreach($paths as $path)@unlink($path); }
echo "PASS $n security regression assertions; isolated test database rolled back\n";
