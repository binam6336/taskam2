<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\AI\Services;

use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Domain\Access;

/** مشارکت ثبت‌شده، بدون ارسال متن یادداشت/اطلاعات تماس یا استنباط کارکرد از صرف عضویت پروژه. */
final class TaskParticipants
{
    public static function describe(array $task,int $actor): array
    {
        if(!Access::canTask($task,$actor,'view'))return ['ok'=>false,'text'=>'تسک یافت نشد.'];
        $id=(int)$task['id'];$people=[];
        $add=static function($uid,string $kind,int $count=1)use(&$people):void{if((int)$uid>0)$people[(int)$uid][$kind]=($people[(int)$uid][$kind]??0)+$count;};
        $add($task['user_id'],'سازنده');$add($task['assignee_id'],'مسئول فعلی');
        foreach(['task_notes'=>'یادداشت','task_attachments'=>'پیوست','task_events'=>'تغییر ثبت‌شده'] as $table=>$label){
            foreach(DB::all('SELECT user_id, COUNT(*) AS n FROM '.$table.' WHERE task_id=? AND user_id IS NOT NULL GROUP BY user_id',[$id]) as $r)$add($r['user_id'],$label,(int)$r['n']);
        }
        foreach(DB::all("SELECT data FROM task_events WHERE task_id=? AND type='assignee'",[$id]) as $r){
            $d=json_decode((string)$r['data'],true);foreach(['from','to'] as $key)if(isset($d[$key])&&is_numeric($d[$key]))$add($d[$key],'مسئول در تاریخچه');
        }
        $rows=[];
        if($people){foreach(DB::all('SELECT id,first_name,last_name FROM users WHERE is_bot=0 AND id IN ('.DB::in(array_keys($people)).') ORDER BY id',array_keys($people)) as $u){
            $roles=[];foreach($people[(int)$u['id']] as $role=>$n)$roles[]=$role.(in_array($role,['یادداشت','پیوست','تغییر ثبت‌شده'],true)?' ('.fa_num($n).')':'');
            $rows[]=['name'=>full_name($u),'contributions'=>$roles];
        }}
        $lines=array_map(static fn($r)=>$r['name'].' — '.implode('، ',$r['contributions']),array_slice($rows,0,20));
        if(count($rows)>20)$lines[]='و '.fa_num(count($rows)-20).' نفر دیگر؛ فهرست کامل در تاریخچهٔ تسک قابل مشاهده است.';
        return ['ok'=>true,'text'=>"بر اساس سوابق ثبت‌شدهٔ همین تسک:\n".implode("\n",$lines)."\nمسئول‌بودن به‌تنهایی به معنی انجام کار نیست؛ فقط مشارکت‌های ثبت‌شده قابل تأیید هستند.", 'people'=>$rows];
    }
}
