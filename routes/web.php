<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Administration\CompanyController;
use App\Http\Controllers\Administration\PermissionController;
use App\Http\Controllers\Administration\RoleController;
use App\Http\Controllers\Administration\UserController;
use App\Http\Controllers\Administration\UserPasswordController;
use App\Http\Controllers\Administration\UserStatusController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\CampaignActionController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignMonitorController;
use App\Http\Controllers\ConnectorController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactImportController;
use App\Http\Controllers\ContactPoolController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InstanceController;
use App\Http\Controllers\MessageLogController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SuppressionController;
use App\Http\Middleware\EnsureCompanyAdminRoute;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.store');
});

Route::middleware(['auth', 'auth.session', EnsureCompanyAdminRoute::class])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');
    Route::delete('/profile/sessions', [ProfileController::class, 'destroySessions'])->name('profile.sessions.destroy');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifications/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::middleware('can:view')->group(function (): void {
        Route::get('pools/{pool}/export', [ContactController::class, 'export'])->name('pools.export');
        Route::resource('pools', ContactPoolController::class)->except(['create', 'edit']);
        Route::resource('pools.contacts', ContactController::class)->except(['create', 'edit'])->scoped();
        Route::post('pools/{pool}/contacts-bulk', [ContactController::class, 'storeBulk'])->name('pools.contacts.bulk');
        Route::delete('pools/{pool}/contacts-bulk', [ContactController::class, 'destroyBulk'])->name('pools.contacts.bulk-destroy');
        Route::get('pools/{pool}/imports', [ContactImportController::class, 'index'])->name('pools.imports.index');
        Route::get('pools/{pool}/imports/template', [ContactImportController::class, 'template'])->name('pools.imports.template');
        Route::post('pools/{pool}/imports', [ContactImportController::class, 'store'])->name('pools.imports.store');
        Route::get('imports/{import}', [ContactImportController::class, 'show'])->name('imports.show');
        Route::post('imports/{import}/start', [ContactImportController::class, 'start'])->name('imports.start');
        Route::get('imports/{import}/rejected', [ContactImportController::class, 'rejected'])->name('imports.rejected');
        Route::resource('suppressions', SuppressionController::class)->only(['index', 'store', 'destroy']);

        Route::post('templates/preview', [MessageTemplateController::class, 'preview'])->name('templates.preview');
        Route::patch('templates/{template}/status', [MessageTemplateController::class, 'status'])->name('templates.status');
        Route::resource('templates', MessageTemplateController::class)->except(['create', 'edit']);

        Route::post('campaigns/preview', [CampaignController::class, 'preview'])->name('campaigns.preview');
        Route::resource('campaigns', CampaignController::class);
        Route::controller(CampaignActionController::class)->prefix('campaigns/{campaign}')->name('campaigns.')->group(function (): void {
            Route::post('validate', 'validateCampaign')->name('validate');
            Route::get('summary', 'summary')->name('summary');
            Route::post('start', 'start')->name('start');
            Route::post('pause', 'pause')->name('pause');
            Route::post('resume', 'resume')->name('resume');
            Route::post('cancel', 'cancel')->name('cancel');
            Route::post('retry', 'retry')->name('retry');
            Route::post('messages/{message}/recheck', 'recheck')->middleware('throttle:20,1')->name('recheck');
        });
        Route::get('campaigns/{campaign}/live', [CampaignMonitorController::class, 'live'])->name('campaigns.live');
        Route::get('campaigns/{campaign}/messages', [CampaignMonitorController::class, 'messages'])->name('campaigns.messages');
        Route::get('campaigns/{campaign}/excluded', [CampaignMonitorController::class, 'excluded'])->name('campaigns.excluded');

        Route::get('messages', [MessageLogController::class, 'index'])->name('messages.index');
        Route::get('messages/{message}', [MessageLogController::class, 'show'])->name('messages.show');
    });

    Route::middleware('can:view reports')->group(function (): void {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/data', [ReportController::class, 'data'])->name('reports.data');
        Route::get('reports/export', [ReportController::class, 'export'])->middleware('can:export')->name('reports.export');
    });

    Route::middleware('can:manage connectors')->group(function (): void {
        Route::resource('connectors', ConnectorController::class)->except(['create', 'edit', 'index']);
        Route::post('connectors/{connector}/test', [ConnectorController::class, 'test'])->name('connectors.test');
    });
    Route::get('connectors', [ConnectorController::class, 'index'])->name('connectors.index');
    Route::middleware('can:manage instances')->controller(InstanceController::class)->prefix('instances')->name('instances.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{instance}/status', 'status')->name('status');
        Route::get('{instance}/qr', 'qr')->name('qr');
        Route::post('{instance}/disconnect', 'disconnect')->name('disconnect');
        Route::post('{instance}/reboot', 'reboot')->name('reboot');
        Route::post('{instance}/webhook', 'webhook')->name('webhook');
        Route::delete('{instance}', 'destroy')->name('destroy');
    });

    Route::middleware('can:manage queue')->controller(QueueController::class)->prefix('queue')->name('queue.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('status', 'status')->name('status');
        Route::get('failed', 'failed')->name('failed');
        Route::get('history', 'history')->name('history');
        Route::post('failed/retry', 'retry')->name('retry');
        Route::delete('failed', 'clear')->name('clear');
    });
    Route::get('health', HealthController::class)->middleware('can:manage settings')->name('health.index');
    Route::get('activity', [ActivityLogController::class, 'index'])->middleware('can:view activity logs')->name('activity.index');
    Route::get('settings', [SettingsController::class, 'edit'])->middleware('can:manage settings')->name('settings.edit');
    Route::post('settings', [SettingsController::class, 'update'])->middleware('can:manage settings')->name('settings.update');

    Route::prefix('administration')->name('administration.')->group(function (): void {
        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
        Route::post('companies/switch', [CompanyController::class, 'switch'])->name('companies.switch');
        Route::resource('users', UserController::class)->except(['create', 'edit']);
        Route::resource('roles', RoleController::class)->except(['create', 'edit']);
        Route::resource('permissions', PermissionController::class)->except(['create', 'edit']);
        Route::patch('users/{user}/status', UserStatusController::class)->name('users.status');
        Route::put('users/{user}/password', UserPasswordController::class)->name('users.password');
    });
});
