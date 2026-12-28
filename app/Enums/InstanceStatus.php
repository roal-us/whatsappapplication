<?php

namespace App\Enums;

/** Mirrors WaAPI's documented `instanceStatus` values, plus Unknown for "not confirmed by the provider". */
enum InstanceStatus: string
{
    case Unknown = 'unknown';
    case Booting = 'booting';
    case LoadingScreen = 'loading_screen';
    case Qr = 'qr';
    case Authenticated = 'authenticated';
    case AuthFailure = 'auth_failure';
    case Ready = 'ready';
    case Disconnected = 'disconnected';

    public function isConnected(): bool
    {
        return $this === self::Ready;
    }
}
