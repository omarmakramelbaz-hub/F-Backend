<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    public function __construct(\Illuminate\Contracts\Foundation\Application $app,\Illuminate\Routing\Router $router)
    {
        parent::__construct($app,$router);
        $index=array_search(\Illuminate\Routing\Middleware\SubstituteBindings::class,$this->middlewarePriority,true);
        if($index!==false){array_splice($this->middlewarePriority,$index,0,[\App\Http\Middleware\DesktopDashboardWorkspaceConnectedContext::class,\App\Http\Middleware\DesktopDashboardWorkspaceContext::class,\App\Http\Middleware\DesktopDashboardWorkspaceReadGate::class,\App\Http\Middleware\DesktopDashboardJournal::class]);$this->syncMiddlewareToRouter();}
    }
    /** Laravel's own steps, with one more: which restaurant this request works for, before any service starts. */
    protected $bootstrappers = [
        \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables::class,
        \Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
        \Illuminate\Foundation\Bootstrap\HandleExceptions::class,
        \App\Http\Bootstrap\SelectRestaurant::class,
        \Illuminate\Foundation\Bootstrap\RegisterFacades::class,
        \Illuminate\Foundation\Bootstrap\RegisterProviders::class,
        \Illuminate\Foundation\Bootstrap\BootProviders::class,
    ];

    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Fruitcake\Cors\HandleCors::class,
        \App\Http\Middleware\ClientGate::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\RememberRequestFacts::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \App\Http\Middleware\DashboardSessionCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \App\Http\Middleware\DesktopDashboardWorkspaceConnectedContext::class,
            \App\Http\Middleware\DesktopDashboardWorkspaceContext::class,
            \App\Http\Middleware\DesktopDashboardWorkspaceReadGate::class,
            \App\Http\Middleware\DesktopDashboardJournal::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'api' => [
            \App\Http\Middleware\DesktopDashboardWorkspaceReadGate::class,
            \App\Http\Middleware\DesktopDashboardJournal::class,
            \App\Http\Middleware\EnsureGoSchema::class,
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'IsAdmin' => \App\Http\Middleware\IsAdmin::class,
        'adminGuest' => \App\Http\Middleware\GuestAdmin::class,
        'role' => \Spatie\Permission\Middlewares\RoleMiddleware::class,
        'permission' => \Spatie\Permission\Middlewares\PermissionMiddleware::class,
        'role_or_permission' => \Spatie\Permission\Middlewares\RoleOrPermissionMiddleware::class,
        "lang"=>\App\Http\Middleware\lang::class,
        "CheckLang" => \App\Http\Middleware\CheckLang::class,
        'IsVendor' => \App\Http\Middleware\IsVendor::class,
        'vendorGuest' => \App\Http\Middleware\GuestVendor::class,
    'custom.jwt' => \App\Http\Middleware\CustomJwtAuth::class,
        'app.scope' => \App\Http\Middleware\AppScopeGuard::class,
    ];
}
