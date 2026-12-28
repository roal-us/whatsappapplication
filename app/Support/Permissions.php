<?php

namespace App\Support;

/** Permissions the code checks by name. They cannot be renamed or deleted in the interface. */
final class Permissions
{
    public const BUILT_IN = [
        'view', 'create', 'edit', 'delete', 'import', 'export',
        'start campaign', 'pause campaign', 'resume campaign', 'cancel campaign',
        'retry failed messages', 'view reports', 'manage connectors', 'manage instances',
        'manage users', 'manage roles', 'manage permissions', 'manage settings',
        'view all campaigns', 'view full phone numbers', 'view activity logs', 'manage queue',
    ];
}
