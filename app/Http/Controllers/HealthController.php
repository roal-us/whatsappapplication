<?php

namespace App\Http\Controllers;

use App\Models\ApiRequestLog;
use App\Services\HealthService;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HealthController extends Controller
{
    public function __invoke(Request $request, HealthService $health): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('health.index');
        }

        if ($request->boolean('summary')) {
            return response()->json(['data' => ['overall' => $health->overall()]]);
        }

        $checks = $health->checks();

        return response()->json(['data' => [
            'checks' => $checks,
            'overall' => $health->overall($checks),
            'requests' => ApiRequestLog::query()->latest('id')->limit(25)->get()->map(fn (ApiRequestLog $log) => ['at' => Format::dateTime($log->created_at), 'method' => $log->method, 'endpoint' => $log->endpoint, 'http_status' => $log->http_status, 'outcome' => $log->outcome, 'duration_ms' => $log->duration_ms]),
        ]]);
    }
}
