<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Workflows\Services;
use KarlixLaravel\Shared\Database\DB;

/** قواعد جابه‌جاییِ همان پروژه؛ null = رفتار آزاد قدیمی، [] = هیچ انتقالی. */
final class BoardTransitions
{
    private static array $cache=[], $creators=[];
    public static function forget(): void { self::$cache=[]; self::$creators=[]; }
    private static function creator(int $project): int { return self::$creators[$project]??= (int)DB::value('SELECT user_id FROM projects WHERE id=?',[$project]); }
    public static function raw(?string $json): ?array
    {
        $v=json_decode((string)$json,true);
        if (!is_array($v) || array_is_list($v)) return null;
        if (($v['version']??null)!==2) return [];
        $map=$v['transitions']??null;
        return $map===null?null:(is_array($map)?$map:[]);
    }
    public static function map(int $project,int $uid): ?array
    {
        $key="$project:$uid";
        if(!array_key_exists($key,self::$cache))self::$cache[$key]=self::raw(DB::value('SELECT board_permissions FROM project_members WHERE project_id=? AND user_id=?',[$project,$uid])?:null);
        return self::$cache[$key];
    }
    public static function allowed(int $project,int $uid,string $from,string $to): bool
    {
        if($project<=0 || $from===$to || $from==='archived' || $to==='archived')return true;
        if(RoleWorkflowRelease::isCeo($project,$uid))return true;
        $map=self::map($project,$uid);
        return $map===null || (isset($map[$from]) && is_array($map[$from]) && in_array($to,$map[$from],true));
    }
    public static function encode(array $permissions,?array $map): string
    {
        return json_encode($map===null?array_values($permissions):['version'=>2,'permissions'=>array_values($permissions),'transitions'=>(object)$map],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    /** قواعد نسخهٔ قدیمی اجازهٔ پاک‌کردن ناخواستهٔ محدودیت‌های جدید را ندارند. */
    public static function withPermissions(?string $raw,array $permissions): string { return self::encode($permissions,self::raw($raw)); }
    public static function clean($map,int $project): ?array
    {
        if($map===null)return null;
        if(!is_array($map) || count($map)>BoardConfig::MAX_COLUMNS)throw new \DomainException('قواعد جابه‌جایی بورد معتبر نیست.');
        $keys=BoardConfig::keys($project);$out=[];
        foreach($map as $from=>$targets){
            if(!is_string($from)||!in_array($from,$keys,true)||!is_array($targets)||count($targets)>BoardConfig::MAX_COLUMNS)throw new \DomainException('ستون‌های قواعد جابه‌جایی باید متعلق به همین پروژه باشند.');
            $out[$from]=[];
            foreach($targets as $to){if(!is_string($to)||$to===$from||!in_array($to,$keys,true))throw new \DomainException('ستون‌های قواعد جابه‌جایی باید متعلق به همین پروژه باشند.');$out[$from][]=$to;}
            $out[$from]=array_values(array_unique($out[$from]));sort($out[$from]);
        }
        ksort($out);return $out;
    }
    public static function mayGrant(int $project,int $actor,?array $map): bool
    {
        if(self::creator($project)===$actor || self::map($project,$actor)===null)return true;
        if($map===null)return false;
        foreach($map as $from=>$targets)foreach($targets as $to)if(!self::allowed($project,$actor,$from,$to))return false;
        return true;
    }
    public static function dominates(int $project,int $actor,int $target): bool { return self::mayGrant($project,$actor,self::map($project,$target)); }
}
