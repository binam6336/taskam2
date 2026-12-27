<?php
namespace KarlixLaravel\Shared\Providers;
final class PanelProvider extends \Illuminate\Support\ServiceProvider
{
    public function boot(): void
    {
        $this->app->make('log')->extend('karlix', fn($app, $config) => new \KarlixLaravel\Shared\Logging\KarlixLogger());
        $this->app->bind(\KarlixLaravel\Shared\Core\Request::class, static fn() => \KarlixLaravel\Shared\Core\Request::capture());
        \Illuminate\Support\Facades\Gate::define('admin.permission', static fn($actor, string $permission) => app(\KarlixLaravel\Modules\Admin\Policies\AdminPolicy::class)->allows(\KarlixLaravel\Shared\Auth\Authentication::user(), $permission));
        $this->app->singleton('session', \KarlixLaravel\Shared\Session\SessionManager::class);
        config(['session.driver' => 'karlix-shared']);
        \Illuminate\Support\Facades\Gate::policy(\KarlixLaravel\Shared\Persistence\Models\Task::class, \KarlixLaravel\Modules\Tasks\Policies\TaskPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\KarlixLaravel\Shared\Persistence\Models\Project::class, \KarlixLaravel\Modules\Projects\Policies\ProjectPolicy::class);
        \Illuminate\Support\Facades\Auth::viaRequest('karlix', static function () {
            $r = \KarlixLaravel\Shared\Core\Request::capture();
            $id = $r->params['_api_user'] ?? (\KarlixLaravel\Shared\Auth\Authentication::user()['id'] ?? null);
            return $id ? \KarlixLaravel\Shared\Persistence\Models\User::find($id) : null;
        });
        config(['auth.defaults.guard' => 'karlix', 'auth.guards.karlix' => ['driver' => 'karlix']]);
    }
}
