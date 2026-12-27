<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Workflows\Services;
use KarlixLaravel\Shared\Domain\Projects\Services\ProjectService;
use KarlixLaravel\Shared\Domain\Access;
use KarlixLaravel\Shared\Domain\Boards\Services\BoardService;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Pid;

/** داده و اعتبارسنجی دسترسی کارت عضو؛ هیچ مجوزی از عنوان نقش به‌تنهایی اعطا نمی‌شود. */
final class MemberAccess
{
    public static function canEdit(int $project,int $actor,int $target): bool
    {
        return $target!==(int)DB::value('SELECT user_id FROM projects WHERE id=?',[$project]) && Access::projectCan($project,$actor,'manage_permissions') && ProjectService::canManageMember($project,$actor,$target);
    }
    public static function data(int $project,int $uid,?array $row=null): array
    {
        $creator=(int)DB::value('SELECT user_id FROM projects WHERE id=?',[$project]);
        if($uid===$creator)return ['task'=>array_keys(Access::TASK_PERMS),'project'=>array_keys(Access::PROJECT_PERMS),'board'=>array_keys(Access::BOARD_PERMS),'view_all'=>true,'view_users'=>[],'limits'=>(object)[],'transitions'=>null];
        $row??=DB::one('SELECT * FROM project_members WHERE project_id=? AND user_id=?',[$project,$uid])??[];
        $users=array_map(static fn($id)=>pid('users',$id),Access::ids($row['board_view_users']??null));sort($users);
        $limits=BoardService::decodeLimits($row['board_limits']??null,BoardConfig::limited($project));ksort($limits);
        $map=BoardTransitions::raw($row['board_permissions']??null);
        if($map!==null){$keys=BoardConfig::keys($project);$map=array_intersect_key($map,array_flip($keys));foreach($map as $from=>&$tos){$tos=is_array($tos)?array_values(array_intersect($tos,$keys)):[];$tos=array_values(array_diff($tos,[$from]));sort($tos);}unset($tos);ksort($map);}
        return ['task'=>Access::decode($row['task_permissions']??null,array_keys(Access::TASK_PERMS)),'project'=>Access::decode($row['permissions']??null,array_keys(Access::PROJECT_PERMS)),'board'=>Access::decode($row['board_permissions']??null,array_keys(Access::BOARD_PERMS)),
            'view_all'=>Access::viewAll($row['board_view_users']??null),'view_users'=>$users,'limits'=>(object)$limits,'transitions'=>$map===null?null:(object)$map];
    }
    public static function catalogue(int $project,int $actor): array
    {
        $roles=[];foreach(Access::ROLES as $key=>$r)$roles[$key]=['label'=>$r['label'],'desc'=>$r['desc'],'limit'=>$r['limit'],'pkg'=>Access::rolePackage($key)];
        $scope=Access::boardViewScope($project,$actor);
        return ['task'=>Access::TASK_PERMS,'project'=>Access::PROJECT_PERMS,'board'=>Access::BOARD_PERMS,'roles'=>$roles,'columns'=>array_values(BoardConfig::statuses($project)),'limited'=>BoardConfig::limited($project),'max_limit'=>BoardService::MAX_LIMIT,
            'grant'=>['task'=>Access::projectTaskPerms($project,$actor),'project'=>Access::projectPerms($project,$actor),'board'=>Access::projectBoardPerms($project,$actor),'view_all'=>$scope===null,'view_users'=>$scope===null?[]:array_map(static fn($id)=>pid('users',$id),$scope),'transitions'=>BoardTransitions::map($project,$actor)]];
    }
    private static function keys($value,array $defs): array
    {
        if(!is_array($value)||!array_is_list($value)||count($value)>count($defs))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
        foreach($value as $key)if(!is_string($key)||!isset($defs[$key]))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
        return array_values(array_intersect(array_keys($defs),$value));
    }
    /** خروجی فقط ستون‌های مجاز است؛ شناسهٔ عضو هرگز از داخل payload انتخاب نمی‌شود. */
    public static function prepare(int $project,int $actor,int $target,$value): array
    {
        if(!is_array($value)||array_diff(array_keys($value),['task','project','board','view_all','view_users','limits','transitions']))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
        $task=self::keys($value['task']??null,Access::TASK_PERMS);$proj=self::keys($value['project']??null,Access::PROJECT_PERMS);$board=self::keys($value['board']??null,Access::BOARD_PERMS);
        if(!is_bool($value['view_all']??null)||!is_array($value['view_users']??null)||!array_is_list($value['view_users'])||count($value['view_users'])>100||!is_array($value['limits']??null))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
        $users=[];foreach($value['view_users'] as $pid){if(!is_string($pid)||!($uid=Pid::id('users',$pid))||!Access::isProjectMember($project,$uid))throw new \DomainException('بیننده‌های بورد باید اعضای همین پروژه باشند.');if($uid!==$target)$users[]=$uid;}
        $users=array_values(array_unique($users));sort($users);$pub=array_map(static fn($id)=>pid('users',$id),$users);sort($pub);$all=$value['view_all'];if($all){$users=[];$pub=[];}
        if(array_diff(array_keys($value['limits']),BoardConfig::limited($project)))throw new \DomainException('ستون‌های قواعد جابه‌جایی باید متعلق به همین پروژه باشند.');
        [$limits,$error]=ProjectService::cleanBoardLimits($value['limits'],$project);if($error)throw new \DomainException($error);ksort($limits);
        if(!array_key_exists('transitions',$value))throw new \DomainException('ساختار دسترسی‌های عضو معتبر نیست.');
        $map=BoardTransitions::clean($value['transitions'],$project);
        $clean=['task'=>$task,'project'=>$proj,'board'=>$board,'view_all'=>$all,'view_users'=>$pub,'limits'=>(object)$limits,'transitions'=>$map===null?null:(object)$map];
        if(json_encode($clean)===json_encode(self::data($project,$target)))return [];
        if(!self::canEdit($project,$actor,$target))throw new \DomainException('فقط اعضایی را می‌توانید مدیریت کنید که دسترسی کمتری از شما دارند.');
        $creator=(int)DB::value('SELECT user_id FROM projects WHERE id=?',[$project]);
        if($actor!==$creator){
            if(array_diff($task,Access::projectTaskPerms($project,$actor))||array_diff($proj,Access::projectPerms($project,$actor))||array_diff($board,Access::projectBoardPerms($project,$actor))||!BoardTransitions::mayGrant($project,$actor,$map))throw new \DomainException('اجازهٔ واگذاری این دسترسی‌ها را ندارید.');
            $scope=Access::boardViewScope($project,$actor);if($scope!==null&&($all||array_diff($users,$scope)))throw new \DomainException('اجازهٔ واگذاری این دسترسی‌ها را ندارید.');
        }
        return ['task_permissions'=>json_encode($task),'permissions'=>json_encode($proj),'board_permissions'=>BoardTransitions::encode($board,$map),'board_view_users'=>json_encode($all?'all':$users),'board_limits'=>json_encode((object)$limits)];
    }
    public static function fromRole(int $project,int $actor,int $target,string $role): array
    {
        $pkg=Access::rolePackage($role);if(!$pkg)return [];
        [$task,$proj,$board,$all]=$pkg;$current=self::data($project,$target);
        return ['task'=>$task,'project'=>$proj,'board'=>$board,'view_all'=>$all,'view_users'=>[],'limits'=>(array)$current['limits'],'transitions'=>BoardTransitions::map($project,$actor)];
    }
}
