<?php
declare(strict_types=1);
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;use KarlixLaravel\Shared\Domain\Tasks\Services\TaskChecklist as C;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString());exit(1);});
function ck(bool $b,string $label):void{if(!$b)throw new RuntimeException($label);echo "PASS $label\n";}
DB::pdo()->beginTransaction();try{
 $u=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'owner','status'=>'active','password_hash'=>'fixture']);$v=DB::insert('users',['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'outsider','status'=>'active','password_hash'=>'fixture']);$text="شرح\n- [ ] مورد اول\n- [x] مورد دوم";$id=DB::insert('tasks',['user_id'=>$u,'title'=>'checklist','description'=>$text]);$note=DB::insert('task_notes',['task_id'=>$id,'user_id'=>$u,'note'=>$text]);
 foreach(['description','note']as$scope){$r=C::toggle($u,$id,$scope,$note,1,true,str_replace("\n","\r\n",$text));ck(str_contains($r['text'],'- [x] مورد اول'),$scope.' persisted check');$r2=C::toggle($u,$id,$scope,$note,1,false,$r['text']);ck($r2['text']===$text,$scope.' persisted uncheck');try{C::toggle($v,$id,$scope,$note,1,true,$text);ck(false,'unauthorized');}catch(KarlixLaravel\Shared\Core\HttpException $e){ck(true,$scope.' outsider denied');}try{C::toggle($u,$id,$scope,$note,1,true,'stale');ck(false,'stale');}catch(KarlixLaravel\Shared\Core\HttpException $e){ck(true,$scope.' stale text rejected');}}
 $other=DB::insert('tasks',['user_id'=>$u,'title'=>'other']);$otherNote=DB::insert('task_notes',['task_id'=>$other,'user_id'=>$u,'note'=>$text]);try{C::toggle($u,$id,'note',$otherNote,1,true,$text);ck(false,'cross task');}catch(KarlixLaravel\Shared\Core\HttpException $e){ck(true,'cross-task note denied');}
 ck((int)DB::value('SELECT COUNT(*) FROM task_events WHERE task_id=?',[$id])===4,'history recorded for changes');
 DB::update('tasks',['assignee_id'=>$v],'id=?',[$id]);
 foreach(['description','note']as$scope){try{C::toggle($v,$id,$scope,$note,1,true,$text);ck(false,'viewer edit');}catch(KarlixLaravel\Shared\Core\HttpException $e){ck(true,$scope.' visible but not editable denied');}}
 $bot=DB::insert('task_notes',['task_id'=>$id,'user_id'=>KarlixLaravel\Shared\Persistence\Repositories\UserModel::botId(),'note'=>$text]);try{C::toggle($u,$id,'note',$bot,1,true,$text);ck(false,'bot edit');}catch(KarlixLaravel\Shared\Core\HttpException $e){ck(true,'bot note immutable');}
 DB::update('tasks',['blocked_at'=>date('Y-m-d H:i:s')],'id=?',[$id]);try{C::toggle($u,$id,'description',null,1,true,$text);ck(false,'blocked');}catch(KarlixLaravel\Shared\Core\HttpException $e){ck(true,'blocked task denied');}

}finally{DB::pdo()->rollBack();}
