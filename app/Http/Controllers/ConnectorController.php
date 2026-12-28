<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Http\Requests\SaveConnectorRequest;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Connector;
use App\Services\ActivityLogger;
use App\Services\InstanceService;
use App\Services\WhatsApp\ProviderManager;
use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConnectorController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->canAny(['manage connectors', 'manage instances']), 403);

        if (! $request->expectsJson()) {
            return view('connectors.index', [
                'providers' => ProviderManager::PROVIDERS,
                'connectors' => Connector::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'environmentReady' => filled(config('services.waapi.key')),
                'companies' => $request->user()->hasRole('Super Admin') ? Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : $request->user()->companies()->where('is_active', true)->get(['companies.id', 'name']),
            ]);
        }

        abort_unless($request->user()->can('manage connectors'), 403);

        return DataTable::respond($request, Connector::query()->withCount('instances'), ['name'], ['name' => 'name', 'last_tested' => 'last_tested_at'], fn (Connector $connector) => [
            'id' => $connector->id, 'route_id' => $connector->getRouteKey(),
            'name' => $connector->name,
            'provider' => ProviderManager::PROVIDERS[$connector->provider] ?? $connector->provider,
            'source' => $connector->usesEnvironment() ? 'Environment file' : 'Encrypted database',
            'instances_count' => $connector->instances_count,
            'is_active' => $connector->is_active,
            'test_status' => $connector->last_test_status,
            'test_message' => $connector->last_test_message,
            'last_tested' => Format::dateTime($connector->last_tested_at),
        ]);
    }

    public function store(SaveConnectorRequest $request): JsonResponse
    {
        $connector = Connector::create([...$request->attributesToSave(), 'created_by' => $request->user()->id]);
        $this->activity->log('connector created', 'connectors', "Created connector {$connector->name}.", $connector);

        return $this->success('Connector created. Test the connection next.', ['id' => $connector->id, 'route_id' => $connector->getRouteKey()], 201);
    }

    /** Secrets are never returned, only whether they are set. */
    public function show(Connector $connector): JsonResponse
    {
        return response()->json(['data' => [
            ...$connector->only(['id', 'company_id', 'name', 'provider', 'credential_source', 'base_url', 'is_active']), 'route_id' => $connector->getRouteKey(),
            'has_api_key' => filled($connector->resolvedApiKey()),
            'has_webhook_secret' => filled($connector->webhook_secret),
        ]]);
    }

    public function update(SaveConnectorRequest $request, Connector $connector): JsonResponse
    {
        $connector->update($request->attributesToSave());
        $this->activity->logChanges('connector updated', 'connectors', "Updated connector {$connector->name}.", $connector);

        return $this->success('Connector updated.');
    }

    public function destroy(Connector $connector): JsonResponse
    {
        abort_if($connector->instances()->exists(), 422, 'Remove the instances of this connector first.');
        abort_if(Campaign::query()->where('connector_id', $connector->id)->whereIn('status', CampaignStatus::inUse())->exists(), 422, 'This connector is used by an unfinished campaign.');
        $connector->delete();
        $this->activity->log('connector deleted', 'connectors', "Deleted connector {$connector->name}.", $connector);

        return $this->success('Connector deleted.');
    }

    public function test(Connector $connector, InstanceService $instances): JsonResponse
    {
        $found = $instances->testConnector($connector);

        return $this->success('The API key is valid. '.count($found).' instance(s) found.', ['instances' => $found]);
    }
}
