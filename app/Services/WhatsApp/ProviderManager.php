<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppProviderInterface;
use App\Models\Connector;
use InvalidArgumentException;

class ProviderManager
{
    /** Providers that are implemented and may be selected. Add a class here to support another one. */
    public const PROVIDERS = ['waapi' => 'WaAPI'];

    public function for(Connector $connector): WhatsAppProviderInterface
    {
        return match ($connector->provider) {
            'waapi' => new WaAPIProvider(new WaAPIService($connector)),
            default => throw new InvalidArgumentException("Provider [{$connector->provider}] is not implemented."),
        };
    }
}
