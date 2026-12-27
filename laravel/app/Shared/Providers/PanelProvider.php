<?php
namespace KarlixLaravel\Shared\Providers;
final class PanelProvider extends \Illuminate\Support\ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving('log', static function ($logger): void {
            $logger->extend('karlix', static fn($app, $config) => new \KarlixLaravel\Shared\Logging\KarlixLogger());
        });
        $this->app->bind(\KarlixLaravel\Shared\Core\Request::class, static fn() => \KarlixLaravel\Shared\Core\Request::capture());
        $this->app->singleton('session', \KarlixLaravel\Shared\Session\SessionManager::class);
        config(['session.driver' => 'karlix-shared']);
        $this->callAfterResolving(\Illuminate\Contracts\Auth\Access\Gate::class, static function ($gate): void {
            $gate->define('admin.permission', static fn($actor, string $permission) => app(\KarlixLaravel\Modules\Admin\Policies\AdminPolicy::class)->allows($actor instanceof \Illuminate\Database\Eloquent\Model ? $actor->getAttributes() : null, $permission));
            $gate->policy(\KarlixLaravel\Shared\Persistence\Models\Task::class, \KarlixLaravel\Modules\Tasks\Policies\TaskPolicy::class);
            $gate->policy(\KarlixLaravel\Shared\Persistence\Models\Project::class, \KarlixLaravel\Modules\Projects\Policies\ProjectPolicy::class);
        });
        $this->callAfterResolving('auth', static function ($auth): void {
            $auth->viaRequest('karlix', static function () {
                $r = \KarlixLaravel\Shared\Core\Request::capture();
                if (isset($r->params['_api_user'])) {
                    if (!\KarlixLaravel\Shared\Core\Creator::isId((int)$r->params['_api_user'])) return \KarlixLaravel\Shared\Persistence\Models\User::find($r->params['_api_user']);
                    $user = \KarlixLaravel\Shared\Core\Creator::user();
                } else $user = \KarlixLaravel\Shared\Auth\Authentication::user();
                // همان هویت اعتبارسنجی‌شده؛ کوئری دوم و اختلاف اطلاعات Creator با env لازم نیست.
                return $user ? (new \KarlixLaravel\Shared\Persistence\Models\User())->newFromBuilder($user) : null;
            });
        });
        config(['auth.defaults.guard' => 'karlix', 'auth.guards.karlix' => ['driver' => 'karlix']]);
    }
}
