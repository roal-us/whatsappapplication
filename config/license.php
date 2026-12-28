<?php

return [
    'enforce' => (bool) env('LICENSE_ENFORCE', false),
    'product_id' => env('LICENSE_PRODUCT_ID', 'whatsapp-campaign-manager'),
    'file' => env('LICENSE_FILE', storage_path('app/license/license.json')),
    'installation_file' => env('LICENSE_INSTALLATION_FILE', storage_path('app/license/installation.id')),
    'public_key' => env('LICENSE_PUBLIC_KEY'),
    'issuer_enabled' => (bool) env('LICENSE_ISSUER_ENABLED', false),
    'private_key_file' => env('LICENSE_PRIVATE_KEY_FILE'),
];
