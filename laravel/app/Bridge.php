<?php
declare(strict_types=1);

namespace KarlixLaravel;

use KarlixLaravel\Shared\Core\Request;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Support\Facades\Route;
use KarlixLaravel\Shared\Console\Commands\AIWorker;
use KarlixLaravel\Shared\Console\Commands\RecoverOccurrences;
use KarlixLaravel\Shared\Console\Commands\SendReminders;
use KarlixLaravel\Shared\Http\CompletedResponse;
use KarlixLaravel\Shared\Http\Controllers\EndpointController;
use KarlixLaravel\Shared\Http\ExceptionRenderer;
use KarlixLaravel\Shared\Http\Middleware\Checks\ApiAuth;
use KarlixLaravel\Shared\Http\Middleware\PanelAccess;
use KarlixLaravel\Shared\Http\Middleware\ResolvePanelRoute;
use KarlixLaravel\Shared\Http\Response;

/** ورودی بک‌اند کاربر؛ هیچ handler کاربری به روتر یا Controller قدیمی ارسال نمی‌شود. */
final class Bridge
{
    private static ?Application $instance = null;

    public static function application(): Application
    {
        if (self::$instance !== null) return self::$instance;
        $routes = require dirname(__DIR__) . '/routes/panel.php';
        $app = Application::configure(basePath: dirname(__DIR__))
            ->withRouting(using: static function () use ($routes): void {
                Route::options('/{any?}', static function () use ($routes): void {
                    // فقط API پیش‌درخواست CORS دارد؛ وب همان قرارداد ۴۰۴/۴۰۵ روتر مشترک را حفظ می‌کند.
                    $path = Request::capture()->path();
                    if (!str_starts_with($path, '/api/')) {
                        foreach ($routes as $route) {
                            if (preg_match($route['regex'], $path)) {
                                throw new \KarlixLaravel\Shared\Core\HttpException(405, 'متد درخواست مجاز نیست.', 'METHOD_NOT_ALLOWED');
                            }
                        }
                        throw new \KarlixLaravel\Shared\Core\HttpException(404, 'صفحه‌ی مورد نظر یافت نشد.', 'NOT_FOUND');
                    }
                    ApiAuth::cors();
                    Response::noContent();
                })->where('any', '.*');

                foreach ($routes as $route) {
                    $middleware = [ResolvePanelRoute::class];
                    foreach ($route['mw'] as $name) {
                        $middleware[] = 'panel.check:' . $name;
                    }
                    if (str_starts_with($route['handler'][0], 'KarlixLaravel\\Modules\\Admin\\')) $middleware[] = \KarlixLaravel\Modules\Admin\Http\Middleware\ValidateAdminInput::class;
                    Route::match([$route['method']], $route['path'], str_starts_with($route['handler'][0], 'KarlixLaravel\\Modules\\Admin\\') ? $route['handler'] : EndpointController::class)
                        ->defaults('_panel_method', $route['method'])
                        ->defaults('_panel_path', $route['path'])
                        ->defaults('_panel_handler', $route['handler'])
                        ->middleware($middleware);
                }
            })
            ->withSchedule(static function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
                $schedule->command('karlix:recurring')->everyMinute()->withoutOverlapping(2);
                $schedule->command('karlix:reminders')->everyMinute()->withoutOverlapping(2);
                $schedule->command('karlix:ai-worker --seconds=50 --procs=1')->everyMinute()->withoutOverlapping(2);
            })
            ->withCommands([RecoverOccurrences::class, SendReminders::class, AIWorker::class])
            ->withExceptions(static function (Exceptions $exceptions): void {
                $exceptions->dontReport([CompletedResponse::class, \KarlixLaravel\Shared\Core\HttpException::class]);
                $exceptions->render(static fn (\Throwable $error) => ExceptionRenderer::render($error));
            })
            ->create();

        $app->instance('panel.routes', $routes);
        $kernel = $app->make(Kernel::class);
        $kernel->bootstrap();
        // هدر، Session و تبدیل PID توسط ورودی مشترک و middlewareهای سازگار انجام می‌شوند.
        $kernel->setGlobalMiddleware([\KarlixLaravel\Shared\Http\Middleware\BootstrapPanel::class]);
        $app['router']->aliasMiddleware('panel.check', PanelAccess::class);
        $app['config']->set('app.timezone', (string)env('APP_TIMEZONE', 'Asia/Tehran'));
        $app['config']->set('cache.default', 'file');
        $app['config']->set('cache.stores.file', ['driver'=>'file','path'=>STORAGE_PATH.'/cache/laravel','lock_path'=>STORAGE_PATH.'/cache/laravel']);
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('filesystems.default', 'karlix');
        $app['config']->set('filesystems.disks.karlix', ['driver'=>'local','root'=>STORAGE_PATH.'/uploads','visibility'=>'private','throw'=>true]);
        $app['config']->set('logging.default', 'karlix');
        $app['config']->set('logging.channels.karlix', ['driver'=>'karlix']);
        $app['config']->set('database.default', 'karlix');
        $app['config']->set('database.connections.karlix', [
            'driver' => 'mysql',
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', 3306),
            'database' => env('DB_NAME', 'taskam'),
            'username' => env('DB_USER', ''),
            'password' => env('DB_PASS', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
        ]);
        // یک PDO برای تراکنش‌های دامنه، audit و نشست مشترک؛ اتصال جداگانه برای قفل سهمیه حفظ می‌شود.
        $app['db']->connection('karlix')->setPdo(\KarlixLaravel\Shared\Database\DB::connection());
        date_default_timezone_set((string) env('APP_TIMEZONE', 'Asia/Tehran'));
        \KarlixLaravel\Shared\Core\ErrorHandler::register();
        return self::$instance = $app;
    }

    public static function dispatch(Request $panel): void
    {
        $app = self::application();
        register_shutdown_function(static function (): void {
            try {
                \KarlixLaravel\Shared\Domain\Notifications\Services\Push::sweepDue();
                \KarlixLaravel\Shared\Domain\Notifications\Services\Push::flush();
            } catch (\Throwable $error) {
                \KarlixLaravel\Shared\Core\ErrorHandler::log($error);
            }
        });
        $kernel = $app->make(Kernel::class);
        $incoming = \Illuminate\Http\Request::createFromGlobals();
        $query = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
        $incoming->server->set('REQUEST_URI', $panel->path() . $query);
        $incoming->server->set('SCRIPT_NAME', '/index.php');
        $response = $kernel->handle($incoming);
        if ($app->resolved('session.store')) {
            $app['session.store']->save();
        }
        // PHP session/cookie و هدرهای سازگار قبلاً نوشته شده‌اند؛ ارسال دوباره CORS/CSP را خراب می‌کند.
        foreach (headers_list() as $line) {
            if (str_contains($line, ':')) {
                [$name] = explode(':', $line, 2);
                $response->headers->remove($name);
            }
        }
        $response->send();
        $kernel->terminate($incoming, $response);
    }
}
