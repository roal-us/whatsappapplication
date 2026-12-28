<?php

namespace App\Http\Middleware;

use App\Exceptions\LicenseException;
use App\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidLicense
{
    public function __construct(private LicenseService $licenses) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->licenses->verify($request->getHost());
        } catch (LicenseException $exception) {
            return response()->view('errors.license', ['message' => $exception->getMessage(), 'installationId' => $this->licenses->installationId()], 403);
        }

        return $next($request);
    }
}
