<?php

namespace App\Services;

use App\Enums\InstanceStatus;
use App\Models\CampaignMessage;
use App\Models\WebhookEvent;
use App\Models\WhatsappInstance;
use App\Services\WhatsApp\ProviderManager;
use App\Services\WhatsApp\ProviderMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class WebhookProcessor
{
    public function __construct(
        private MessageStatusService $statuses,
        private InstanceService $instances,
        private ConsentService $consents,
        private ProviderManager $providers,
        private SettingsService $settings,
    ) {}

    /**
     * Keep only what we act on. Incoming messages are other people's private conversations,
     * so their text is dropped unless it is an opt-out keyword.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function reduce(string $event, array $data, ?int $companyId = null): array
    {
        $message = (array) ($data['message'] ?? []);
        $ack = $data['acknowledged'] ?? $data['ack'] ?? $message['ack'] ?? null;

        return match ($event) {
            'message_ack' => [
                'key' => Arr::get($message, 'id.id'),
                'ack' => $ack,
                'failure' => ProviderMessage::failureForAck(is_numeric($ack) ? (int) $ack : null, $data, $message, (array) ($message['_data'] ?? [])),
            ],
            'message' => ['key' => Arr::get($message, 'id.id'), 'from' => $message['from'] ?? null, 'opt_out' => $this->isOptOut($message, $companyId)],
            'disconnected' => ['reason' => is_string($data['reason'] ?? null) ? Str::limit($data['reason'], 100) : null],
            default => [],
        };
    }

    /** @param array<string, mixed> $payload */
    public function dedupeKey(WhatsappInstance $instance, string $event, array $payload): string
    {
        // Connection events carry no ID. WaAPI repeats unanswered calls after about 3 seconds, so a minute groups them.
        $identity = isset($payload['key']) ? $payload['key'].'|'.($payload['ack'] ?? '') : now()->format('YmdHi');

        return hash('sha256', "{$instance->id}|{$event}|{$identity}");
    }

    /** @return string|null Result for the audit trail, or null when the message is not known (yet). */
    public function process(WebhookEvent $event): ?string
    {
        $instance = $event->instance;

        return match ($event->event) {
            'message_ack' => $this->acknowledge($instance, $event->payload),
            'message' => $this->incoming($instance, $event->payload),
            'ready', 'authenticated', 'auth_failure', 'disconnected' => $this->connection($instance, $event->event),
            default => 'ignored',
        };
    }

    /** @param array<string, mixed> $payload */
    private function acknowledge(WhatsappInstance $instance, array $payload): ?string
    {
        $status = is_numeric($payload['ack'] ?? null) ? ProviderMessage::statusForAck((int) $payload['ack']) : null;

        if (! $status || empty($payload['key'])) {
            return 'ignored';
        }

        $message = CampaignMessage::query()->where('whatsapp_instance_id', $instance->id)->where('provider_message_key', $payload['key'])->first();

        $failure = $payload['failure'] ?? ProviderMessage::failureForAck((int) $payload['ack']);

        return $message ? ($this->statuses->apply($message, $status, $failure) ? "updated to {$status->value}" : 'already up to date') : null;
    }

    /** @param array<string, mixed> $payload */
    private function incoming(WhatsappInstance $instance, array $payload): string
    {
        if (empty($payload['opt_out']) || empty($payload['from'])) {
            return 'ignored';
        }

        $phone = $this->providers->for($instance->connector)->resolvePhone($instance->provider_instance_id, $payload['from']);

        if (! $phone) {
            return 'opt-out sender could not be resolved';
        }

        $this->consents->suppress($phone, 'whatsapp reply', 'Replied with an opt-out keyword', companyId: $instance->company_id);

        return 'recipient unsubscribed';
    }

    private function connection(WhatsappInstance $instance, string $event): string
    {
        $this->instances->sync($instance);

        return $instance->status === InstanceStatus::Unknown ? "{$event} received, status not confirmed" : "status {$instance->status->value}";
    }

    /** @param array<string, mixed> $message */
    private function isOptOut(array $message, ?int $companyId = null): bool
    {
        $isDirect = Str::endsWith((string) ($message['from'] ?? ''), ['@c.us', '@lid']) && ! ($message['fromMe'] ?? false);
        $keywords = collect(explode(',', (string) $this->settings->get('opt_out_keywords', $companyId)))->map(fn (string $keyword) => Str::lower(trim($keyword)))->filter();

        return $isDirect && $keywords->contains(Str::lower(trim((string) ($message['body'] ?? ''), " \t\n\r.!\"'")));
    }
}
