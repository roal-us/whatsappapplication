<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Defense in depth: Company Admin accounts may only enter their operational workspace. */
class EnsureCompanyAdminRoute
{
    private const ALLOWED = [
        'dashboard', 'logout', 'password.update',
        'administration.companies.switch',
        'profile.*', 'notifications.*',
        'campaigns.*', 'pools.*', 'imports.*',
        'messages.*', 'templates.*', 'reports.*', 'suppressions.*',
        'connectors.*', 'instances.*',
        'settings.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->hasRole('Admin') && ! $user->hasRole('Super Admin')) {
            abort_unless($request->routeIs(...self::ALLOWED), 403, 'Company Administrators cannot access this system area.');
        }

        return $next($request);
    }
}
