<?php
namespace KarlixLaravel\Shared\Providers;
final class PanelProvider extends \Illuminate\Support\ServiceProvider
{
    public function boot(): void
    {
        $this->app->make('log')->extend('karlix', fn($app, $config) => new \KarlixLaravel\Shared\Logging\KarlixLogger());
        $this->app->bind(\KarlixLaravel\Shared\Core\Request::class, static fn() => \KarlixLaravel\Shared\Core\Request::capture());
        \Illuminate\Support\Facades\Gate::define('admin.permission', static fn($actor, string $permission) => app(\KarlixLaravel\Modules\Admin\Policies\AdminPolicy::class)->allows($actor instanceof \Illuminate\Database\Eloquent\Model ? $actor->getAttributes() : null, $permission));
        $this->app->singleton('session', \KarlixLaravel\Shared\Session\SessionManager::class);
        config(['session.driver' => 'karlix-shared']);
        \Illuminate\Support\Facades\Gate::policy(\KarlixLaravel\Shared\Persistence\Models\Task::class, \KarlixLaravel\Modules\Tasks\Policies\TaskPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\KarlixLaravel\Shared\Persistence\Models\Project::class, \KarlixLaravel\Modules\Projects\Policies\ProjectPolicy::class);
        \Illuminate\Support\Facades\Auth::viaRequest('karlix', static function () {
            $r = \KarlixLaravel\Shared\Core\Request::capture();
            if (isset($r->params['_api_user'])) {
                if (!\KarlixLaravel\Shared\Core\Creator::isId((int)$r->params['_api_user'])) return \KarlixLaravel\Shared\Persistence\Models\User::find($r->params['_api_user']);
                $user = \KarlixLaravel\Shared\Core\Creator::user();
            } else $user = \KarlixLaravel\Shared\Auth\Authentication::user();
            // همان هویت اعتبارسنجی‌شده؛ کوئری دوم و اختلاف اطلاعات Creator با env لازم نیست.
            return $user ? (new \KarlixLaravel\Shared\Persistence\Models\User())->newFromBuilder($user) : null;
        });
        config(['auth.defaults.guard' => 'karlix', 'auth.guards.karlix' => ['driver' => 'karlix']]);
    }
}
