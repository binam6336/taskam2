<?php
// فقط برای سرور CLI محلی بنچمارک؛ هیچ متن SQL، کوکی یا رمز ذخیره نمی‌شود.
if (PHP_SAPI !== 'cli-server' || !getenv('KARLIX_PROFILE_LOG')) return;
final class KarlixTestProfile
{
    public static int $queries = 0;
    public static int $direct = 0;
}
class KarlixTestProfileStatement extends PDOStatement
{
    public function execute(?array $params = null): bool { if (!KarlixTestProfile::$direct) KarlixTestProfile::$queries++; return parent::execute($params); }
}
class KarlixTestProfilePDO extends PDO
{
    public function __construct(string $dsn, ?string $user = null, #[SensitiveParameter] ?string $password = null, ?array $options = null)
    {
        parent::__construct($dsn,$user,$password,$options);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS,[KarlixTestProfileStatement::class]);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        KarlixTestProfile::$queries++; KarlixTestProfile::$direct++;
        try { return $fetchMode === null ? parent::query($query) : parent::query($query,$fetchMode,...$args); }
        finally { KarlixTestProfile::$direct--; }
    }
    public function exec(string $statement): int|false { KarlixTestProfile::$queries++; return parent::exec($statement); }
}
$profileStarted = hrtime(true);
register_shutdown_function(static function () use ($profileStarted): void {
    register_shutdown_function(static function () use ($profileStarted): void {
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH);
        $path = preg_replace('~/as/[^/]+~','/as/[window]',$path);
        file_put_contents(getenv('KARLIX_PROFILE_LOG'),json_encode(['path'=>$path,'method'=>$_SERVER['REQUEST_METHOD']??'GET','queries'=>KarlixTestProfile::$queries,'ms'=>(hrtime(true)-$profileStarted)/1e6,'status'=>http_response_code()])."\n",FILE_APPEND|LOCK_EX);
    });
});
