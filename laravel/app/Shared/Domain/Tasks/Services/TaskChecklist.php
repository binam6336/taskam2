<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Tasks\Services;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Persistence\Repositories\TaskModel;
use KarlixLaravel\Shared\Persistence\Repositories\UserModel;

final class TaskChecklist
{
    public static function toggle(int $actor,int $task,string $scope,?int $note,int $line,bool $checked,string $expected): array
    {
        $hint=TaskModel::raw($task);
        if(!$hint||!Access::canTask($hint,$actor,'view'))throw new \KarlixLaravel\Shared\Core\HttpException(404,'تسک یافت نشد.','TASK_NOT_FOUND');
        return DB::transaction(static function()use($actor,$task,$scope,$note,$line,$checked,$expected,$hint):array{
            if($hint['project_id'])DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE',[$hint['project_id']]);
            if(!empty($hint['recurrence_id']))DB::one('SELECT id FROM task_recurrences WHERE id=? FOR UPDATE',[$hint['recurrence_id']]);
            $t=DB::one('SELECT * FROM tasks WHERE id=? FOR UPDATE',[$task]);
            if(!$t||!Access::canTask($t,$actor,'view'))throw new \KarlixLaravel\Shared\Core\HttpException(404,'تسک یافت نشد.','TASK_NOT_FOUND');
            if($t['project_id']!==$hint['project_id']||$t['recurrence_id']!==$hint['recurrence_id'])throw new \KarlixLaravel\Shared\Core\HttpException(409,'اطلاعات تسک تغییر کرده است؛ دوباره آن را باز کنید.','CHECKLIST_STALE');
            if(!empty($t['blocked_at']))throw new \KarlixLaravel\Shared\Core\HttpException(409,'این تسک مسدود شده است؛ ابتدا مسدودی آن را بردارید.','TASK_BLOCKED');
            if($scope==='description'){
                if(!Access::canTask($t,$actor,'edit_info'))throw new \KarlixLaravel\Shared\Core\HttpException(403,'اجازهٔ تغییر چک‌لیست را ندارید.','FORBIDDEN');
                $text=(string)$t['description'];
            }elseif($scope==='note'){
                $n=DB::one('SELECT * FROM task_notes WHERE id=? AND task_id=? FOR UPDATE',[$note,$task]);
                if(!$n)throw new \KarlixLaravel\Shared\Core\HttpException(404,'یادداشت یافت نشد.','NOTE_NOT_FOUND');
                if(((int)$n['user_id']!==$actor&&(int)$t['user_id']!==$actor)||(int)$n['user_id']===UserModel::botId())throw new \KarlixLaravel\Shared\Core\HttpException(403,'اجازهٔ تغییر چک‌لیست را ندارید.','FORBIDDEN');
                $text=(string)$n['note'];
            }else throw new \KarlixLaravel\Shared\Core\HttpException(422,'مورد چک‌لیست معتبر نیست.','CHECKLIST_INVALID');
            if(str_replace(["\r\n","\r"],"\n",$text)!==str_replace(["\r\n","\r"],"\n",$expected))throw new \KarlixLaravel\Shared\Core\HttpException(409,'متن چک‌لیست تغییر کرده است؛ تسک را دوباره باز کنید.','CHECKLIST_STALE');
            $lines=explode("\n",str_replace(["\r\n","\r"],"\n",$text));
            if($line<0||!isset($lines[$line])||!preg_match('/^(\s*[-*] \[)([ xX])(\] .+)$/u',$lines[$line],$m))throw new \KarlixLaravel\Shared\Core\HttpException(422,'مورد چک‌لیست معتبر نیست.','CHECKLIST_INVALID');
            $lines[$line]=$m[1].($checked?'x':' ').$m[3];$new=implode("\n",$lines);
            if($new!==$text){
                if($scope==='description'){
                    $r=TaskService::update($actor,$task,['description'=>$new]);if(!$r['ok'])throw new \KarlixLaravel\Shared\Core\HttpException($r['http'],$r['message'],$r['code']);$new=(string)TaskModel::raw($task)['description'];
                }else{DB::update('task_notes',['note'=>$new,'updated_at'=>date('Y-m-d H:i:s')],'id=?',[$note]);TaskHistory::log($task,$actor,'note_edited',['author'=>(int)$n['user_id']]);}
            }
            return ['text'=>$new];
        });
    }
}
