<?php

namespace App\Http\Middleware;

use App\Support\OpaqueId;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CanonicalResourceUrls
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only redirect an authorized page. Preserve existing API, download and write requests.
        $response = $next($request);
        if (! $request->isMethod('GET') || ! $response->isOk() || $request->expectsJson()
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $route = $request->route();
        $legacy = false;
        foreach ($route->parameters() as $name => $model) {
            if ($model instanceof Model && ctype_digit((string) $route->originalParameter($name))
                && ! ctype_digit((string) $model->getRouteKey())) {
                $legacy = true;
            }
        }

        $query = $request->query();
        $filters = match ($route->getName()) {
            'reports.index', 'messages.index' => ['campaign_id' => 'campaigns'],
            'activity.index' => ['user_id' => 'users'],
            default => [],
        };
        foreach ($filters as $name => $scope) {
            if (isset($query[$name]) && is_string($query[$name]) && ctype_digit($query[$name])) {
                $query[$name] = OpaqueId::encode($query[$name], $scope);
                $legacy = true;
            }
        }

        if (! $legacy) {
            return $response;
        }

        $url = route($route->getName(), $route->parameters());

        return redirect()->to($url.($query ? '?'.http_build_query($query) : ''));
    }
}
