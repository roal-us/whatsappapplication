<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppProviderInterface;
use App\Enums\InstanceStatus;
use LogicException;

/** Base for providers that are planned but not implemented. They fail loudly and cannot be selected. */
abstract class UnavailableProvider implements WhatsAppProviderInterface
{
    abstract protected function name(): string;

    public function listInstances(): array
    {
        $this->fail();
    }

    public function createInstance(string $name): array
    {
        $this->fail();
    }

    public function status(string $instanceId): InstanceStatus
    {
        $this->fail();
    }

    public function qrCode(string $instanceId): ?string
    {
        $this->fail();
    }

    public function accountInformation(string $instanceId): array
    {
        $this->fail();
    }

    public function registerWebhook(string $instanceId, string $url): void
    {
        $this->fail();
    }

    public function logout(string $instanceId): void
    {
        $this->fail();
    }

    public function reboot(string $instanceId): void
    {
        $this->fail();
    }

    public function deleteInstance(string $instanceId): void
    {
        $this->fail();
    }

    public function sendMessage(string $instanceId, string $phone, string $text, ?string $mediaUrl = null, ?int $logMessageId = null): ProviderMessage
    {
        $this->fail();
    }

    public function findMessage(string $instanceId, string $messageId): ?ProviderMessage
    {
        $this->fail();
    }

    public function recentOutgoing(string $instanceId, string $phone): array
    {
        $this->fail();
    }

    public function resolvePhone(string $instanceId, string $senderId): ?string
    {
        $this->fail();
    }

    private function fail(): never
    {
        throw new LogicException("{$this->name()} is not implemented yet.");
    }
}
