<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppProviderInterface;
use App\Enums\ErrorCategory;
use App\Enums\InstanceStatus;
use App\Exceptions\ProviderException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WaAPIProvider implements WhatsAppProviderInterface
{
    /** `qr` is left out on purpose: its payload is a login credential and the QR endpoint covers the need. */
    public const WEBHOOK_EVENTS = ['message', 'message_ack', 'ready', 'authenticated', 'auth_failure', 'disconnected'];

    public function __construct(private WaAPIService $service) {}

    public function listInstances(): array
    {
        return collect($this->service->request('GET', '/instances')['instances'] ?? [])
            ->map(fn (array $instance) => ['id' => (string) $instance['id'], 'name' => (string) ($instance['name'] ?? 'Instance '.$instance['id'])])
            ->values()->all();
    }

    public function createInstance(string $name): array
    {
        $instance = $this->service->request('POST', '/instances', ['name' => $name])['instance'] ?? [];

        if (! isset($instance['id'])) {
            throw new ProviderException(ErrorCategory::PermanentProviderError, 'WaAPI did not return an instance ID.');
        }

        return [
            'id' => (string) $instance['id'],
            'name' => (string) ($instance['name'] ?? $name),
            'metadata' => ['is_trial' => $instance['is_trial'] ?? null, 'send_protection' => $instance['send_protection'] ?? null],
        ];
    }

    public function status(string $instanceId): InstanceStatus
    {
        $json = $this->service->request('GET', "/instances/{$instanceId}/client/status", instanceId: $instanceId);

        return InstanceStatus::tryFrom((string) ($json['clientStatus']['instanceStatus'] ?? '')) ?? InstanceStatus::Unknown;
    }

    public function qrCode(string $instanceId): ?string
    {
        $code = $this->service->request('GET', "/instances/{$instanceId}/client/qr", instanceId: $instanceId)['qrCode']['data']['qr_code'] ?? null;

        return is_string($code) && Str::startsWith($code, 'data:image/') ? $code : null;
    }

    public function accountInformation(string $instanceId): array
    {
        $data = $this->service->request('GET', "/instances/{$instanceId}/client/me", instanceId: $instanceId)['me']['data'] ?? [];
        $phone = preg_replace('/\D/', '', Str::before((string) ($data['contactId'] ?? ''), '@'));

        return ['phone' => $phone !== '' ? $phone : null, 'name' => $data['displayName'] ?? null];
    }

    public function registerWebhook(string $instanceId, string $url): void
    {
        $this->service->request('PUT', "/instances/{$instanceId}", ['webhook' => ['url' => $url, 'events' => self::WEBHOOK_EVENTS]], $instanceId);
    }

    public function logout(string $instanceId): void
    {
        $this->service->action($instanceId, 'logout');
    }

    public function reboot(string $instanceId): void
    {
        $this->service->action($instanceId, 'reboot');
    }

    public function deleteInstance(string $instanceId): void
    {
        $this->service->request('DELETE', "/instances/{$instanceId}", instanceId: $instanceId);
    }

    public function sendMessage(string $instanceId, string $phone, string $text, ?string $mediaUrl = null, ?int $logMessageId = null): ProviderMessage
    {
        $media = $mediaUrl ? $this->mediaPayload($mediaUrl) : null;
        $data = $mediaUrl
            ? $this->service->action($instanceId, 'send-media', ['chatId' => $phone.'@c.us', ...$media, 'mediaCaption' => $text], $logMessageId)
            : $this->service->action($instanceId, 'send-message', ['chatId' => $phone.'@c.us', 'message' => $text], $logMessageId);

        return $this->toMessage($data['_data'] ?? $data, 200, $data);
    }

    /**
     * Uploaded files are sent as base64 so WaAPI does not need to resolve or reach this app's host.
     * External links remain URL-based and must be publicly accessible to WaAPI.
     *
     * @return array{mediaUrl: string}|array{mediaBase64: string, mediaName: string}
     */
    private function mediaPayload(string $mediaUrl): array
    {
        $media = parse_url($mediaUrl);
        $app = parse_url((string) config('app.url'));
        $path = rawurldecode((string) ($media['path'] ?? ''));
        $sameHost = isset($media['host'], $app['host']) && strcasecmp($media['host'], $app['host']) === 0
            && ($media['port'] ?? null) === ($app['port'] ?? null);

        if ($sameHost && Str::startsWith($path, '/storage/')) {
            $storagePath = ltrim(Str::after($path, '/storage/'), '/');

            if (! Str::contains($storagePath, '..') && Storage::disk('public')->exists($storagePath)) {
                return [
                    'mediaBase64' => base64_encode(Storage::disk('public')->get($storagePath)),
                    'mediaName' => basename($storagePath),
                ];
            }
        }

        return ['mediaUrl' => $mediaUrl];
    }

    public function findMessage(string $instanceId, string $messageId): ?ProviderMessage
    {
        $data = $this->service->action($instanceId, 'get-message-by-id', ['messageId' => $messageId, 'includeMedia' => false]);
        $message = $data['message'] ?? null;

        return is_array($message) ? $this->toMessage($message, null, $data) : null;
    }

    public function recentOutgoing(string $instanceId, string $phone): array
    {
        return collect($this->service->action($instanceId, 'fetch-messages', ['chatId' => $phone.'@c.us', 'limit' => 20, 'fromMe' => true, 'includeMedia' => false]))
            ->pluck('message')->filter(fn ($message) => is_array($message) && ($message['id']['fromMe'] ?? true))
            ->map(fn (array $message) => $this->toMessage($message))
            ->values()->all();
    }

    public function resolvePhone(string $instanceId, string $senderId): ?string
    {
        if (Str::endsWith($senderId, '@lid')) {
            $senderId = (string) ($this->service->action($instanceId, 'get-lid', ['contactIds' => [$senderId]])['contacts'][0]['pn'] ?? '');
        }

        return preg_match('/^(\d{7,15})@c\.us$/', $senderId, $match) ? $match[1] : null;
    }

    /** @param array<string, mixed> $message */
    private function toMessage(array $message, ?int $httpStatus = null, array $context = []): ProviderMessage
    {
        $ack = $message['ack'] ?? $context['ack'] ?? null;
        $ack = is_numeric($ack) ? (int) $ack : null;

        return new ProviderMessage(
            id: $message['id']['_serialized'] ?? null,
            key: $message['id']['id'] ?? null,
            ack: $ack,
            failure: ProviderMessage::failureForAck($ack, $message, $context),
            body: $message['body'] ?? null,
            timestamp: isset($message['timestamp']) ? (int) $message['timestamp'] : null,
            httpStatus: $httpStatus,
        );
    }
}
