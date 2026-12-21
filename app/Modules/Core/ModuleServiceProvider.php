<?php

namespace App\Modules\Core;

use App\Modules\Core\Http\Middleware\EnsureUserIsActive;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Wires one module into the app from its own folder (app/Modules/<Area>):
 *
 *   routes.php           loaded behind sign-in (web, auth, EnsureUserIsActive)
 *   resources/views      as view('<viewNamespace>::name')
 *   database/migrations  run with the app's migrations, ordered by file name
 *   Models               registered in the morph map under the aliases listed in $morphMap
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Prefix for this module's views, e.g. 'billing' for view('billing::pos'). */
    protected string $viewNamespace;

    /** @var array<string, class-string<Model>> alias stored in subject_type => model */
    protected array $morphMap = [];

    /** @var list<string|class-string> */
    protected array $routeMiddleware = ['web', 'auth', EnsureUserIsActive::class];

    public function boot(): void
    {
        $directory = dirname((string) (new ReflectionClass($this))->getFileName());

        Relation::morphMap($this->morphMap);

        if (is_dir($directory.'/resources/views')) {
            $this->loadViewsFrom($directory.'/resources/views', $this->viewNamespace);
        }

        if (is_dir($directory.'/database/migrations')) {
            $this->loadMigrationsFrom($directory.'/database/migrations');
        }

        if (is_file($directory.'/routes.php') && ! $this->app->routesAreCached()) {
            Route::middleware($this->routeMiddleware)->group($directory.'/routes.php');
        }
    }
}
