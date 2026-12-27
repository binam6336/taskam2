<?php
declare(strict_types=1);
// Unit regression for the empty-input optimization; no database required.
require dirname(__DIR__).'/laravel/bootstrap/runtime.php';

use Illuminate\Container\Container;
use Illuminate\Http\Request;
use KarlixLaravel\Modules\Admin\Http\Middleware\ValidateAdminInput;
use KarlixLaravel\Modules\Admin\Http\Requests\AdminRequest;

function check(bool $valid, string $label): void
{
    if (!$valid) throw new RuntimeException($label);
    echo "PASS $label\n";
}

// The fast path is sound only as long as every admin GET rule is optional
// and FormRequest authorization itself remains unconditional; actual admin
// access is enforced by RequireAdmin and Gate before entering the handler.
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/admin';
$validation = AdminRequest::create('/admin', 'GET');
check($validation->authorize(), 'empty admin input does not bypass FormRequest authorization');
foreach ($validation->rules() as $name => $rules) {
    check(in_array('sometimes', $rules, true), 'admin GET rule remains optional: '.$name);
}

// Spy on FormRequest resolution: no-input GET/HEAD is the only fast path.
$container = new Container();
Container::setInstance($container);
$resolved = 0;
$container->bind(AdminRequest::class, static function () use (&$resolved) {
    ++$resolved;
    return new stdClass();
});
$middleware = new ValidateAdminInput();
foreach ([
    ['GET', [], false],
    ['HEAD', [], false],
    ['GET', ['q'=>['invalid']], true],
    ['GET', ['q'=>''], true],
    ['GET', ['page'=>1], true],
    ['POST', [], true],
    ['POST', ['q'=>['invalid']], true],
] as [$method,$input,$expected]) {
    $request = Request::create('/admin', $method, $input);
    $before = $resolved;
    $result = $middleware->handle($request, static fn($forwarded) => $forwarded);
    check($result === $request && (($resolved > $before) === $expected), $method.' input '.json_encode($input).' resolves validation only as expected');
}
