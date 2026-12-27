<?php
declare(strict_types=1);
require dirname(__DIR__).'/laravel/bootstrap/app.php';
require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
if(PHP_SAPI!=='cli'||!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);});
$n=0;
function archiveCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);++$GLOBALS['n'];echo "PASS $label\n";}
DB::pdo()->beginTransaction();
try {
 $owner=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'password_hash'=>'fixture','first_name'=>'archive owner','status'=>'active']);
 $other=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'password_hash'=>'fixture','first_name'=>'outsider','status'=>'active']);
 foreach(['App','KarlixLaravel']as$ns){
  $board=$ns.'\\Services\\BoardService';
  $config=($ns.'\\Services\\BoardConfig')::project(null);$config['columns'][]=['key'=>'cancelled','label'=>'کنسل‌شده','icon'=>'fa-ban','tone'=>'muted','desc'=>''];
  $p=DB::insert('projects',['user_id'=>$owner,'title'=>'archive regression '.$ns,'board_config'=>json_encode($config)]);
  foreach(['cancelled','done','todo'] as $state){
   $id=DB::insert('tasks',['user_id'=>$owner,'assignee_id'=>$owner,'project_id'=>$p,'title'=>'archive '.$state,'board_status'=>$state,'is_completed'=>(int)($state==='done')]);
   [$cols]=$board::columns($owner,['project'=>$p]);$card=current(array_filter($cols[$state],fn($t)=>(int)$t['id']===$id));
   archiveCheck(in_array('archived',$card['moves'],true)===($state!=='todo'),"$ns $state archive option");
   archiveCheck(!$board::move($other,$id,'archived')['ok'],"$ns outsider denied");
   $r=$board::move($owner,$id,'archived');
   if($state==='todo'){archiveCheck(!$r['ok']&&DB::value('SELECT archived_at FROM tasks WHERE id=?',[$id])===null,"$ns open task cannot archive");continue;}
   archiveCheck($r['ok']&&$r['data']['is_completed']===($state==='done'),"$ns $state archive response");
   $row=DB::one('SELECT * FROM tasks WHERE id=?',[$id]);
   archiveCheck(!empty($row['archived_at'])&&$row['board_status']===$state&&(bool)$row['is_completed']===($state==='done'),"$ns archive preserves task state");
   $archive=$board::archive($owner,['project'=>$p],0);$card=current(array_filter($archive['cards'],fn($t)=>(int)$t['id']===$id));
   archiveCheck($card['moves']===[$state],"$ns restore target preserves $state");
   $r=$board::move($owner,$id,$state==='done'?'cancelled':'done');archiveCheck(!$r['ok'],"$ns cannot change state through restore");
   $r=$board::move($owner,$id,$state);$row=DB::one('SELECT * FROM tasks WHERE id=?',[$id]);
   archiveCheck($r['ok']&&$row['archived_at']===null&&$row['board_status']===$state,"$ns restored to original column");
   archiveCheck((int)DB::value("SELECT COUNT(*) FROM task_events WHERE task_id=? AND type IN ('archived','unarchived')",[$id])===2,"$ns history preserved");
  }
 }
} finally {DB::pdo()->rollBack();}
echo "OK $n assertions; isolated test database, transaction rolled back\n";
