<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\HealthService;
use App\Services\LicenseService;
use App\Services\QueueMonitor;
use App\Services\SettingsService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped, so queue workers read changed settings with the next job.
        $this->app->scoped(SettingsService::class);
        $this->app->singleton(QueueMonitor::class);
    }

    public function boot(): void
    {
        Gate::before(fn (User $user) => $user->hasRole('Super Admin') ? true : null);
        Password::defaults(fn () => Password::min(10)->letters());
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(1200)->by($request->route('instance').'|'.$request->ip()));

        Event::listen(Login::class, fn (Login $event) => app(ActivityLogger::class)->log('login', 'authentication', 'Signed in.', $event->user, user: $event->user));
        Event::listen(Logout::class, fn (Logout $event) => $event->user ? app(ActivityLogger::class)->log('logout', 'authentication', 'Signed out.', $event->user, user: $event->user) : null);
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, ['license:installation-id', 'package:discover'], true)) {
                app(LicenseService::class)->verify();
            }
        });
        $this->app->make(QueueMonitor::class)->subscribe($this->app['events']);

        View::composer(['layouts.app', 'layouts.guest'], function ($view): void {
            $settings = app(SettingsService::class);
            $user = auth()->user();
            $view->with([
                'brandName' => $settings->get('app_name'),
                'brandLogo' => $settings->logoUrl(),
                'pageLength' => (int) $settings->get('page_length'),
                'systemHealth' => $user?->hasRole('Super Admin') ? app(HealthService::class)->overall() : null,
                'unreadNotifications' => $user?->unreadNotifications()->count() ?? 0,
            ]);
        });
    }
}
