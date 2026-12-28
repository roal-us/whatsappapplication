<?php

namespace App\Services\WhatsApp;

class GreenAPIProvider extends UnavailableProvider
{
    protected function name(): string
    {
        return 'Green API';
    }
}
