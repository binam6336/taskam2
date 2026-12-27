<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Core;
use KarlixLaravel\Shared\Core\Env;
use KarlixLaravel\Shared\Core\Validate;
use KarlixLaravel\Shared\Database\DB;

/** هویت Creator از env؛ ردیف users فقط شناسهٔ پایدارِ ارتباط لاگ‌ها و داده‌های موجود است. */
final class Creator
{
    public const ENV_MESSAGE = 'اطلاعات ادمین اصلی فقط در فایل env قابل تغییر است.';

    public static function username(): string { return trim((string)Env::raw('CREATOR_USERNAME','')); }
    public static function matches(string $login): bool { return self::username()!=='' && hash_equals(self::username(),trim($login)); }
    public static function loginName(string $raw): ?string { return self::matches($raw) ? self::username() : Validate::mobile($raw); }

    public static function identity(): ?array
    {
        $pid=trim((string)Env::raw('CREATOR_USER_PID',''));$id=(string)Env::raw('CREATOR_USER_ID','');
        if($pid!==''&&!preg_match('/^[2-9a-hjkmnp-z]{12}$/D',$pid))return null;
        if($id!==''&&(!ctype_digit($id)||(int)$id<=0))return null;
        static $cache=[];$key=$pid.':'.$id;
        if(!array_key_exists($key,$cache))$cache[$key]=$pid!==''?DB::one('SELECT id,pid FROM users WHERE pid=? AND is_bot=0',[$pid]):($id!==''?DB::one('SELECT id,pid FROM users WHERE id=? AND is_bot=0',[(int)$id]):DB::one("SELECT id,pid FROM users WHERE role='admin' AND is_bot=0 ORDER BY id LIMIT 1"));
        return $cache[$key];
    }
    public static function id(): int { return (int)(self::identity()['id']??0); }
    public static function isId(int $id): bool { return $id>0&&$id===self::id(); }
    /** تا قبل از پیکربندی، رمز قدیمیِ اولین مدیر هم راه ورود Creator نمی‌شود. */
    public static function protectedIdentityId(): int
    {
        return self::id() ?: (int) DB::value("SELECT id FROM users WHERE role='admin' AND is_bot=0 ORDER BY id LIMIT 1");
    }

    public static function protectedId(int $id): bool
    {
        return $id > 0 && $id === self::protectedIdentityId();
    }
    public static function ready(): bool
    {
        $password=(string)Env::raw('CREATOR_PASSWORD','');
        return self::id()>0&&self::username()!==''&&strlen(self::username())<=100&&$password!==''&&strlen($password)<=200;
    }
    public static function verify(#[\SensitiveParameter] string $password): bool
    {
        return self::ready()&&$password!==''&&strlen($password)<=200&&hash_equals(hash('sha256',(string)Env::raw('CREATOR_PASSWORD','')),hash('sha256',$password));
    }
    public static function stamp(): string
    {
        return hash_hmac('sha256',implode("\0",[self::username(),(string)Env::raw('CREATOR_PASSWORD',''),(string)self::id()]),(string)env('APP_KEY','creator'));
    }
    public static function tokenHash(#[\SensitiveParameter] string $token): string { return hash_hmac('sha256',$token,self::stamp()); }

    public static function user(): ?array
    {
        if(!self::ready())return null;
        $identity=self::identity();
        // هیچ رمز یا هش قابل‌ورودی در آرایهٔ کاربر، HTML، JSON یا لاگ قرار نمی‌گیرد.
        return ['id'=>(int)$identity['id'],'pid'=>$identity['pid'],'mobile'=>self::username(),'first_name'=>(string)Env::raw('CREATOR_NAME','Creator'),'last_name'=>'',
            'email'=>(string)Env::raw('CREATOR_EMAIL',''),'avatar'=>null,'role'=>'admin','admin_role'=>'super','admin_permissions'=>null,'status'=>'active','is_bot'=>0,'password_hash'=>'',
            'created_at'=>null,'last_login_at'=>null,'last_seen'=>null,'last_active_at'=>null,'tour'=>'done','privacy_profile'=>'colleagues','privacy_mobile'=>0,'privacy_email'=>0,'allow_colleague_requests'=>1,'project_join_requires_approval'=>1,'task_link_access'=>'members'];
    }
    public static function overlay(array $row): array { return self::isId((int)($row['id']??0)) ? array_replace($row,self::user()??[]) : $row; }
}
