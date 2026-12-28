<?php

namespace App\Contracts;

use App\Enums\InstanceStatus;
use App\Exceptions\ProviderException;
use App\Services\WhatsApp\ProviderMessage;

/**
 * Everything the application needs from a WhatsApp provider.
 * Every method throws a classified ProviderException when the provider refuses or cannot be reached.
 *
 * @throws ProviderException
 */
interface WhatsAppProviderInterface
{
    /** @return list<array{id: string, name: string}> */
    public function listInstances(): array;

    /** @return array{id: string, name: string, metadata: array<string, mixed>} */
    public function createInstance(string $name): array;

    public function status(string $instanceId): InstanceStatus;

    /** @return string|null Data URI of the QR image, or null when none is available yet. */
    public function qrCode(string $instanceId): ?string;

    /** @return array{phone: string|null, name: string|null} */
    public function accountInformation(string $instanceId): array;

    public function registerWebhook(string $instanceId, string $url): void;

    public function logout(string $instanceId): void;

    public function reboot(string $instanceId): void;

    public function deleteInstance(string $instanceId): void;

    public function sendMessage(string $instanceId, string $phone, string $text, ?string $mediaUrl = null, ?int $logMessageId = null): ProviderMessage;

    /** Look up a message by the provider's ID to read its current acknowledgement. */
    public function findMessage(string $instanceId, string $messageId): ?ProviderMessage;

    /**
     * Search the recipient's chat for something we sent, used when the outcome of a send is unknown.
     *
     * @return list<ProviderMessage>
     */
    public function recentOutgoing(string $instanceId, string $phone): array;

    /** Resolve a privacy-preserving sender ID to a phone number. */
    public function resolvePhone(string $instanceId, string $senderId): ?string;
}
