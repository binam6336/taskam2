<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Notifications\Services;
use KarlixLaravel\Shared\Database\DB;

/** فقط کانال اطلاع‌رسانی؛ پیام‌ها و سابقهٔ فعالیت حذف یا مسدود نمی‌شوند. */
final class NotificationPreferences
{
    public const DEFAULTS = ['enabled'=>true,'reminders'=>true,'overdue'=>true,'colleagues'=>true,'karlix'=>true];
    private static function decode(?string $raw): array
    {
        if($raw===null)return self::DEFAULTS;
        $data=json_decode($raw,true);
        if(!is_array($data))return array_fill_keys(array_keys(self::DEFAULTS),false);
        return array_replace(self::DEFAULTS,array_intersect_key($data,self::DEFAULTS));
    }
    public static function get(int $uid): array
    {
        $row=DB::one('SELECT notification_preferences FROM users WHERE id=?',[$uid]);
        return $row?self::decode($row['notification_preferences']):array_fill_keys(array_keys(self::DEFAULTS),false);
    }
    public static function set(int $uid,string $key,bool $enabled): array
    {
        if(!array_key_exists($key,self::DEFAULTS))throw new \InvalidArgumentException('تنظیم اطلاع‌رسانی معتبر نیست.');
        return DB::transaction(static function()use($uid,$key,$enabled){
            $row=DB::one('SELECT notification_preferences FROM users WHERE id=? FOR UPDATE',[$uid]);
            if(!$row)throw new \RuntimeException('کاربر پیدا نشد.');
            $preferences=self::decode($row['notification_preferences']);$preferences[$key]=$enabled;
            DB::update('users',['notification_preferences'=>json_encode($preferences,JSON_THROW_ON_ERROR)],'id=?',[$uid]);
            return $preferences;
        });
    }
    public static function allows(int $uid,string $kind): bool
    {
        $p=self::get($uid);if(!$p['enabled'])return false;
        $category=match($kind){'due'=>'reminders','overdue'=>'overdue','chat'=>'colleagues','test'=>null,default=>'karlix'};
        return $category===null || (bool)$p[$category];
    }
    /** همان موعد SQL: تسک بدون ساعت، انتهای روز سررسید محسوب می‌شود. */
    public static function reminderSql(int $uid,string $t='t'): string
    {
        $p=self::get($uid);
        if(!$p['enabled'] || (!$p['reminders'] && !$p['overdue']))return '0=1';
        if($p['reminders'] && $p['overdue'])return '1=1';
        $due="CASE WHEN $t.due_time IS NULL THEN DATE_ADD(TIMESTAMP($t.due_date), INTERVAL 1 DAY) ELSE TIMESTAMP($t.due_date,$t.due_time) END";
        $next="CASE $t.reminder_unit ";
        foreach(array_keys(\KarlixLaravel\Shared\Core\ReminderSchedule::UNITS)as$unit)$next.=" WHEN '$unit' THEN DATE_ADD(($due), INTERVAL $t.reminder_every ".strtoupper($unit).')';
        $next.=' ELSE NULL END';
        $late="CASE WHEN COALESCE($t.reminder_every,0)>0 AND ($t.notified_at IS NOT NULL OR ($next)<=NOW()) THEN 1 ELSE 0 END";
        return $p['overdue']?"($late)=1":"($late)=0";
    }
    public static function reminderKind(array $task): string
    {
        $n=(int)($task['reminder_every']??0);$unit=$task['reminder_unit']??'';
        if($n<1 || !isset(\KarlixLaravel\Shared\Core\ReminderSchedule::UNITS[$unit]))return 'due';
        if(!empty($task['notified_at']))return 'overdue';
        if(empty($task['due_date']))return 'due';
        $due=new \DateTimeImmutable($task['due_date'].' '.($task['due_time']??'00:00:00'));
        if(empty($task['due_time']))$due=$due->modify('+1 day');
        if($unit==='month'){
            $month=$due->modify('first day of +'.$n.' months');
            $next=$month->setDate((int)$month->format('Y'),(int)$month->format('n'),min((int)$due->format('j'),(int)$month->format('t')));
        }else $next=$due->modify('+'.$n.' '.$unit);
        return $next<=new \DateTimeImmutable('now')?'overdue':'due';
    }
}
