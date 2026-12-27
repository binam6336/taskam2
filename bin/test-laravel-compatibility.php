<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/laravel/bootstrap/app.php';
require BASE_PATH . '/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
use Illuminate\Support\Facades\DB as LaravelDB;
use KarlixLaravel\Shared\Http\ExceptionRenderer;
if (!str_ends_with((string) env('DB_NAME'), '_test')) exit(1);
function compatibilityCheck(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); echo "PASS $label\n"; }
$connection = LaravelDB::connection('karlix');
$uid = DB::insert('users', ['mobile'=>'099'.random_int(10000000,99999999),'first_name'=>'آزمون سازگاری','password_hash'=>'fixture','status'=>'active']);
$new = static fn(string $title) => DB::insert('texts',['id'=>bin2hex(random_bytes(8)).'_'.bin2hex(random_bytes(4)),'user_id'=>$uid,'title'=>$title,'content'=>'محتوای آزمون']);
$count = static fn() => (int) DB::value('SELECT COUNT(*) FROM texts WHERE user_id=?',[$uid]);
$flag = STORAGE_PATH . '/cache/schema-' . \KarlixLaravel\Shared\Core\Schema::VERSION;
$previous = is_file($flag) ? file_get_contents($flag) : null;
try {
    $committed = false;
    DB::transaction(static function () use ($connection, $new, $uid, &$committed): void {
        compatibilityCheck($connection->transactionLevel() === 1 && DB::pdo()->inTransaction(),'شمارنده Laravel با تراکنش سرویس همگام است');
        LaravelDB::afterCommit(static function () use (&$committed): void { $committed = true; });
        LaravelDB::transaction(static function () use ($connection,$new): void {
            compatibilityCheck($connection->transactionLevel() === 2,'تراکنش تو در تو Laravel از savepoint استفاده می‌کند');
            $new('تراکنش ترکیبی');
        });
        $model = new \KarlixLaravel\Shared\Persistence\Models\Text();
        $model->forceFill(['id'=>bin2hex(random_bytes(8)).'_'.bin2hex(random_bytes(4)),'user_id'=>$uid,'title'=>'مدل لاراول','content'=>'مدل رمزگذاری‌شده']);
        $model->saveOrFail();
        compatibilityCheck($model->fresh()->content === 'مدل رمزگذاری‌شده','ذخیره مدل با saveOrFail داخل تراکنش سرویس کار می‌کند');
        compatibilityCheck(!$committed,'afterCommit پیش از commit اصلی اجرا نمی‌شود');
    });
    compatibilityCheck($committed && $count() === 2 && !$connection->transactionLevel() && !DB::pdo()->inTransaction(),'تراکنش و afterCommit بدون قفل یا شمارنده باز پایان می‌یابند');
    $before=$count();
    try {
        DB::transaction(static function () use ($new): void {
            $new('ردیف بیرونی');
            LaravelDB::transaction(static fn() => $new('ردیف درونی'));
            throw new \DomainException('fixture rollback');
        });
    } catch (\DomainException $e) {}
    compatibilityCheck($count() === $before && !$connection->transactionLevel() && !DB::pdo()->inTransaction(),'شکست سرویس، ردیف‌های تراکنش درونی و بیرونی را برمی‌گرداند');
    DB::transaction(static function () use ($new): void {
        $new('بیرونی باقی بماند');
        try { LaravelDB::transaction(static function () use ($new): void { $new('درونی برگردد'); throw new \DomainException('fixture savepoint'); }); }
        catch (\DomainException $e) {}
    });
    compatibilityCheck($count() === $before+1,'rollback savepoint فقط تغییر درونی Laravel را برمی‌گرداند');
    $before=$count();
    LaravelDB::transaction(static function () use ($connection,$new): void {
        DB::transaction(static function () use ($connection,$new): void { compatibilityCheck($connection->transactionLevel()===1,'سرویس به تراکنش موجود Laravel می‌پیوندد'); $new('میزبان Laravel'); });
    });
    compatibilityCheck($count()===$before+1 && !$connection->transactionLevel(),'تراکنش Laravel میزبان نیز درست commit می‌شود');
    $before=$count();
    DB::pdo()->beginTransaction();
    DB::transaction(static fn()=>$new('PDO موجود'));
    compatibilityCheck(DB::pdo()->inTransaction() && !$connection->transactionLevel(),'تراکنش خام مشترک بدون تصاحب یا commit زودرس حفظ می‌شود');
    DB::pdo()->rollBack();
    compatibilityCheck($count()===$before,'rollback مالک PDO همچنان تمام تغییراتش را برمی‌گرداند');
    $attempts=0;
    DB::transaction(static function () use (&$attempts,$new): void {
        $attempts++; $new('تلاش قفل');
        if ($attempts===1) {
            // شبیه‌سازی rollback خودکار MySQL در deadlock؛ بدون دست‌کاری اتصال کاربر دیگر.
            DB::pdo()->rollBack();
            $error=new \PDOException('fixture deadlock'); $error->errorInfo=['40001',1213,'fixture']; throw $error;
        }
    },1);
    compatibilityCheck($attempts===2 && $count()===$before+1 && !$connection->transactionLevel(),'پس از rollback خودکار و retry، شمارنده Laravel و داده‌ها درست‌اند');
    $before=$count(); $runs=0; $callbackFailed=false;
    try {
        DB::transaction(static function () use ($new,&$runs): void {
            $runs++; $new('نباید دوباره ثبت شود');
            LaravelDB::afterCommit(static function (): void { $error=new \PDOException('fixture callback deadlock'); $error->errorInfo=['40001',1213,'fixture']; throw $error; });
        },1);
    } catch (\PDOException $e) { $callbackFailed=true; }
    compatibilityCheck($callbackFailed && $runs===1 && $count()===$before+1 && !$connection->transactionLevel(),'خطای afterCommit باعث اجرای دوبارهٔ عملیات از قبل ثبت‌شده نمی‌شود');
    file_put_contents($flag,'compatibility-fixture');
    try { DB::value('SELECT kx_compatibility_missing_column FROM users LIMIT 1'); }
    catch (\PDOException $e) {
        $wrapped=new \Illuminate\Database\QueryException('karlix','SELECT kx_compatibility_missing_column FROM users LIMIT 1',[],$e);
        $response=ExceptionRenderer::render($wrapped);
        compatibilityCheck($response->getStatusCode()===500 && !str_contains($response->getContent(),'kx_compatibility_missing_column'),'خطای PDO بسته‌بندی‌شده Laravel بدون نشت SQL پاسخ داده می‌شود');
    }
    compatibilityCheck(!is_file($flag),'خطای ستون ناموجود در Laravel نیز نشانه مهاجرت را برای بازیابی حذف می‌کند');
    file_put_contents($flag,'compatibility-fixture');
    try { DB::value('SELECT 1 FROM kx_compatibility_missing_table LIMIT 1'); }
    catch (\PDOException $e) { $response=ExceptionRenderer::render($e); }
    compatibilityCheck($response->getStatusCode()===500 && !is_file($flag),'خطای جدول ناموجود نیز بازیابی مشترک را فعال می‌کند');
    file_put_contents($flag,'compatibility-fixture');
    ExceptionRenderer::render(new \RuntimeException('fixture private failure'));
    compatibilityCheck(is_file($flag),'خطای عمومی نشانه مهاجرت سالم را حذف نمی‌کند');
    $response=ExceptionRenderer::render(new \KarlixLaravel\Shared\Core\HttpException(403,'دسترسی به این بخش مجاز نیست.','FORBIDDEN'));
    compatibilityCheck($response->getStatusCode()===403 && is_file($flag),'قرارداد خطاهای دسترسی حفظ می‌شود');
} finally {
    if ($connection->transactionLevel()) $connection->rollBack(0);
    elseif (DB::pdo()->inTransaction()) DB::pdo()->rollBack();
    DB::run('DELETE FROM users WHERE id=?',[$uid]);
    if ($previous!==null) file_put_contents($flag,$previous); else @unlink($flag);
}
