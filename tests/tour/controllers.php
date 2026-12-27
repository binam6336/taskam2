<?php
declare(strict_types=1);
namespace TourTest {
    final class Request {
        public function __construct(private array $values) {}
        public function str(string $key, int $max): string {return substr((string)($this->values[$key] ?? ''),0,$max);}
    }
    class Controller {
        public array $response=[];
        public function __construct(protected Request $request, private int $id) {}
        protected function uid(): int {return $this->id;}
        protected function respond(bool $ok,string $message,string $url): void {$this->response=['ok'=>$ok];}
    }
    class Auth {public static bool $impersonating=false;public static function isImpersonating(): bool{return self::$impersonating;}}
    class DB {
        public static array $rows=[1=>null,2=>null];
        public static bool $locked=false;
        public static function transaction(callable $fn): void {self::$locked=true;try{$fn();}finally{self::$locked=false;}}
        public static function one(string $sql,array $ids): array {if(!self::$locked||!str_contains($sql,'FOR UPDATE'))throw new \RuntimeException('Missing row lock');return ['tour'=>self::$rows[$ids[0]]];}
        public static function update(string $table,array $values,string $where,array $ids): void {if(!self::$locked||$table!=='users'||$where!=='id = ?')throw new \RuntimeException('Unsafe update');self::$rows[$ids[0]]=$values['tour'];}
    }
}
namespace KarlixLaravel\Auth {class Authentication extends \TourTest\Auth {}}
namespace KarlixLaravel\Database {class DB extends \TourTest\DB {}}
namespace KarlixLaravel\Http\Controllers {class Controller extends \TourTest\Controller {}}
namespace App\Core {class Auth extends \TourTest\Auth {} class DB extends \TourTest\DB {} class Controller extends \TourTest\Controller {}}
namespace {
    require_once __DIR__.'/../../laravel/app/Shared/Domain/Users/Services/TourProgress.php';
    require_once __DIR__.'/../../laravel/app/Modules/Users/Http/Controllers/TourController.php';
    require_once __DIR__.'/../../laravel/app/Modules/Users/Http/Controllers/TourController.php';
    $checks=0;
    $check=function(bool $v)use(&$checks){$checks++;if(!$v)throw new RuntimeException('check '.$checks);};
    foreach([KarlixLaravel\Modules\Users\Http\Controllers\TourController::class,KarlixLaravel\Modules\Users\Http\Controllers\TourController::class] as $class){
        TourTest\DB::$rows=[1=>null,2=>null];
        $call=function(array $args)use($class){$c=new $class(new TourTest\Request($args),1);$c->update();return $c->response['ok'];};
        $check($call(['action'=>'show','page'=>'dashboard','user_id'=>2]));
        $check(TourTest\DB::$rows[2]===null);
        $check(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::seen(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::decode(TourTest\DB::$rows[1]),'dashboard'));
        $check($call(['action'=>'skip','page'=>'tasks']));
        $check(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::seen(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::decode(TourTest\DB::$rows[1]),'dashboard'));
        $check(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::seen(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::decode(TourTest\DB::$rows[1]),'tasks'));
        $before=TourTest\DB::$rows;
        $check(!$call(['action'=>'overwrite','page'=>'tasks']));$check(TourTest\DB::$rows===$before);
        $check(!$call(['action'=>'show','page'=>'unknown']));$check(TourTest\DB::$rows===$before);
        TourTest\Auth::$impersonating=true;$check($call(['action'=>'show','page'=>'projects']));$check(TourTest\DB::$rows===$before);TourTest\Auth::$impersonating=false;
    }
    echo "PASS $checks real native/legacy controller assertions (isolated DB/Auth doubles; no integration DB)\n";
}
