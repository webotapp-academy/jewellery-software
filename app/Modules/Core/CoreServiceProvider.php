<?php

namespace App\Modules\Core;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Counter;
use App\Modules\Core\Models\LoginHistory;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BusinessIdentityComposer;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;

/**
 * What every module relies on: users, branches, settings, audit log and approvals; the layout and the
 * anonymous form components (<x-input>, <x-select>, ...); the module/manage gates; @inr; and the sign-in routes.
 */
class CoreServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'core';

    protected array $morphMap = [
        'activity_log' => ActivityLog::class,
        'approval_request' => ApprovalRequest::class,
        'branch' => Branch::class,
        'counter' => Counter::class,
        'login_history' => LoginHistory::class,
        'role_permission' => RolePermission::class,
        'setting' => Setting::class,
        'user' => User::class,
    ];

    /** Sign-in pages must be reachable while signed out. */
    protected array $routeMiddleware = ['web'];

    public function boot(): void
    {
        // Every model must have an alias: approval_requests and activity_logs store it in subject_type.
        Relation::requireMorphMap();

        parent::boot();

        Blade::anonymousComponentPath(__DIR__.'/resources/views/components');

        // can:module,'pos' (any listed key passes) and can:manage,'pos'; see Authorization\Permissions.
        Gate::define('module', fn (User $user, string ...$modules): bool => collect($modules)->contains(fn (string $module): bool => $user->canUseModule($module)));
        Gate::define('manage', fn (User $user, string $module): bool => $user->canManage($module));

        // @inr($amount, $decimals): rupees with Indian grouping, e.g. ₹12,34,567.
        Blade::directive('inr', fn (string $expression): string => "<?php echo e(\\App\\Modules\\Core\\Support\\CurrencyFormatter::inr({$expression})); ?>");

        View::composer(['core::layouts.app', 'core::auth.login'], BusinessIdentityComposer::class);
    }
}
