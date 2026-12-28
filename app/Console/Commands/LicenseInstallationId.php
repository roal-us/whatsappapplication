<?php

namespace App\Console\Commands;

use App\Services\LicenseService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('license:installation-id')]
#[Description('Display the installation ID required to issue a product licence')]
class LicenseInstallationId extends Command
{
    public function handle(LicenseService $licenses): int
    {
        $this->line($licenses->installationId());

        return self::SUCCESS;
    }
}
