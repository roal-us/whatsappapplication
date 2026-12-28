<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\InstanceStatus;
use App\Exceptions\ProviderException;
use App\Models\Connector;
use App\Models\ProviderStatusCheck;
use App\Models\WhatsappInstance;
use App\Services\WhatsApp\ProviderManager;
use Illuminate\Support\Str;

class InstanceService
{
    public function __construct(private ProviderManager $providers, private AlertService $alerts, private CampaignService $campaigns) {}

    public function testConnector(Connector $connector): array
    {
        try {
            $instances = $this->providers->for($connector)->listInstances();
            $connector->update(['last_tested_at' => now(), 'last_test_status' => 'success', 'last_test_message' => count($instances).' instance(s) visible to this API key.']);
            $this->alerts->resolve("connector-auth:{$connector->id}");

            return $instances;
        } catch (ProviderException $exception) {
            $connector->update(['last_tested_at' => now(), 'last_test_status' => $exception->category->value, 'last_test_message' => Str::limit($exception->getMessage(), 240)]);

            throw $exception;
        }
    }

    public function create(Connector $connector, string $name): WhatsappInstance
    {
        $remote = $this->providers->for($connector)->createInstance($name);
        $instance = $connector->instances()->create(['company_id' => $connector->company_id, 'provider_instance_id' => $remote['id'], 'name' => $remote['name'], 'status' => InstanceStatus::Unknown, 'provider_metadata' => $remote['metadata']]);
        $this->registerWebhook($instance);

        return $instance;
    }

    /** Attach an instance that already exists at the provider. */
    public function link(Connector $connector, string $providerInstanceId, string $name): WhatsappInstance
    {
        $status = $this->providers->for($connector)->status($providerInstanceId);
        $instance = WhatsappInstance::withTrashed()->firstOrNew(['connector_id' => $connector->id, 'provider_instance_id' => $providerInstanceId]);
        $instance->fill(['company_id' => $connector->company_id, 'name' => $name, 'status' => $status, 'last_status_at' => now()]);
        $instance->deleted_at = null;
        $instance->save();
        $this->sync($instance);

        return $instance;
    }

    /** Not fatal when refused: WaAPI rejects localhost URLs, and status polling covers that case. */
    public function registerWebhook(WhatsappInstance $instance): bool
    {
        try {
            $this->providers->for($instance->connector)->registerWebhook($instance->provider_instance_id, $instance->webhookUrl());
            $instance->update(['webhook_registered_at' => now(), 'last_error' => null]);

            return true;
        } catch (ProviderException $exception) {
            $instance->update(['webhook_registered_at' => null, 'last_error' => Str::limit('Webhook not registered: '.$exception->getMessage(), 450)]);

            return false;
        }
    }

    /** Ask the provider for the real state. Only its answer can mark an instance as connected. */
    public function sync(WhatsappInstance $instance): WhatsappInstance
    {
        $provider = $this->providers->for($instance->connector);
        $wasConnected = $instance->status?->isConnected() ?? false;

        try {
            $status = $provider->status($instance->provider_instance_id);
            $instance->fill(['status' => $status, 'last_status_at' => now(), 'last_error' => null]);

            if ($status->isConnected() && (! $wasConnected || ! $instance->phone_number)) {
                $account = $provider->accountInformation($instance->provider_instance_id);
                $instance->fill(['phone_number' => $account['phone'], 'display_name' => $account['name']]);
            }
            $this->alerts->resolve("connector-auth:{$instance->connector_id}");
        } catch (ProviderException $exception) {
            $instance->fill(['last_error' => Str::limit($exception->getMessage(), 450)]);

            // The provider answered that this instance is unusable; an unreachable API proves nothing.
            if ($exception->category->stopsCampaign()) {
                $instance->fill(['status' => InstanceStatus::Unknown, 'last_status_at' => now()]);
            }
        }

        $instance->save();
        ProviderStatusCheck::create(['whatsapp_instance_id' => $instance->id, 'kind' => 'instance', 'result' => $instance->status->value, 'detail' => $instance->last_error]);

        if ($instance->status->isConnected()) {
            $this->alerts->resolve("instance:{$instance->id}");
        } elseif ($wasConnected) {
            $this->handleDisconnect($instance);
        }

        return $instance;
    }

    public function disconnect(WhatsappInstance $instance): void
    {
        $this->providers->for($instance->connector)->logout($instance->provider_instance_id);
        $instance->update(['phone_number' => null, 'display_name' => null]);
        $this->pauseCampaigns($instance, 'The WhatsApp instance was disconnected.');
        $instance->update(['status' => InstanceStatus::Disconnected, 'last_status_at' => now()]);
    }

    public function reboot(WhatsappInstance $instance): void
    {
        $this->providers->for($instance->connector)->reboot($instance->provider_instance_id);
        $instance->update(['status' => InstanceStatus::Booting, 'last_status_at' => now()]);
    }

    public function qrCode(WhatsappInstance $instance): ?string
    {
        return $this->providers->for($instance->connector)->qrCode($instance->provider_instance_id);
    }

    public function delete(WhatsappInstance $instance, bool $alsoAtProvider): void
    {
        if ($alsoAtProvider) {
            $this->providers->for($instance->connector)->deleteInstance($instance->provider_instance_id);
        }
        $instance->update(['status' => InstanceStatus::Unknown, 'phone_number' => null]);
        $instance->delete();
    }

    private function handleDisconnect(WhatsappInstance $instance): void
    {
        $this->pauseCampaigns($instance, 'The WhatsApp instance lost its connection.');
        $this->alerts->raise('instance_disconnected', "instance:{$instance->id}", 'WhatsApp instance disconnected', "{$instance->name} is no longer connected. Running campaigns on it were paused.", 'critical', route('connectors.index'));
    }

    private function pauseCampaigns(WhatsappInstance $instance, string $reason): void
    {
        $instance->campaigns()->where('status', CampaignStatus::Processing)->get()->each(fn ($campaign) => $this->campaigns->pause($campaign, $reason));
    }
}
