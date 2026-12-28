<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Models\Connector;
use App\Models\WhatsappInstance;
use App\Services\ActivityLogger;
use App\Services\InstanceService;
use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InstanceController extends Controller
{
    public function __construct(private InstanceService $instances, private ActivityLogger $activity) {}

    public function index(Request $request): JsonResponse
    {
        return DataTable::respond($request, WhatsappInstance::query()->with('connector:id,name'), ['name', 'provider_instance_id'], ['name' => 'name', 'status' => 'status', 'checked' => 'last_status_at'], fn (WhatsappInstance $instance) => $this->present($instance));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'connector_id' => ['required', Rule::exists('connectors', 'id')->where(fn ($query) => $query->where('company_id', $request->user()->activeCompanyId())->where('is_active', true)->whereNull('deleted_at'))],
            'name' => ['required', 'string', 'max:100'],
            'mode' => ['required', Rule::in(['create', 'link'])],
            'provider_instance_id' => ['required_if:mode,link', 'nullable', 'regex:/^\d{1,20}$/'],
        ]);
        $connector = Connector::findOrFail($data['connector_id']);
        $instance = $data['mode'] === 'create'
            ? $this->instances->create($connector, $data['name'])
            : $this->instances->link($connector, $data['provider_instance_id'], $data['name']);
        $this->activity->log('instance added', 'connectors', "Added WhatsApp instance {$instance->name}.", $instance);

        return $this->success('Instance added. Connect it by scanning the QR code.', $this->present($instance), 201);
    }

    public function status(WhatsappInstance $instance): JsonResponse
    {
        return response()->json(['data' => $this->present($this->instances->sync($instance))]);
    }

    public function qr(WhatsappInstance $instance): JsonResponse
    {
        return response()->json(['data' => ['qr' => $this->instances->qrCode($instance)]])->header('Cache-Control', 'no-store');
    }

    public function disconnect(WhatsappInstance $instance): JsonResponse
    {
        $this->instances->disconnect($instance);
        $this->activity->log('instance disconnected', 'connectors', "Disconnected WhatsApp instance {$instance->name}.", $instance);

        return $this->success('The WhatsApp account was logged out.');
    }

    public function reboot(WhatsappInstance $instance): JsonResponse
    {
        $this->instances->reboot($instance);
        $this->activity->log('instance rebooted', 'connectors', "Rebooted WhatsApp instance {$instance->name}.", $instance);

        return $this->success('The instance is restarting. It may need a new QR scan.');
    }

    public function webhook(WhatsappInstance $instance): JsonResponse
    {
        abort_unless($this->instances->registerWebhook($instance), 422, $instance->last_error ?? 'The webhook could not be registered.');

        return $this->success('Webhook registered with the provider.');
    }

    public function destroy(Request $request, WhatsappInstance $instance): JsonResponse
    {
        abort_if($instance->campaigns()->whereIn('status', CampaignStatus::inUse())->exists(), 422, 'This instance is used by an unfinished campaign.');
        $atProvider = $request->boolean('at_provider');
        $this->instances->delete($instance, $atProvider);
        $this->activity->log('instance deleted', 'connectors', "Removed WhatsApp instance {$instance->name}".($atProvider ? ' here and at the provider.' : ' from this system.'), $instance);

        return $this->success('Instance removed.');
    }

    /** @return array<string, mixed> */
    private function present(WhatsappInstance $instance): array
    {
        return [
            'id' => $instance->id, 'route_id' => $instance->getRouteKey(),
            'name' => $instance->name,
            'connector' => $instance->connector->name,
            'provider_instance_id' => $instance->provider_instance_id,
            'status' => $instance->status->value,
            'is_connected' => $instance->status->isConnected(),
            'phone' => $instance->phone_number ? Format::phone($instance->phone_number) : null,
            'display_name' => $instance->display_name,
            'webhook' => $instance->webhook_registered_at !== null,
            'throttled_until' => $instance->throttled_until?->isFuture() ? Format::dateTime($instance->throttled_until) : null,
            'last_error' => $instance->last_error,
            'checked' => Format::dateTime($instance->last_status_at),
        ];
    }
}
