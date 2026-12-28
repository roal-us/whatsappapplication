<?php

namespace App\Console\Commands;

use App\Services\LicenseService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('license:issue {--customer=} {--domain=*} {--installation-id=} {--expires=} {--output=license.json}')]
#[Description('Issue a signed product licence (software owner server only)')]
class IssueLicense extends Command
{
    public function handle(LicenseService $licenses): int
    {
        if (! config('license.issuer_enabled')) {
            $this->error('Licence issuing is disabled on this server.');

            return self::FAILURE;
        }
        $privateKeyPath = (string) config('license.private_key_file');
        if (! File::isFile($privateKeyPath)) {
            $this->error('The private signing key file is missing.');

            return self::FAILURE;
        }
        $domains = collect($this->option('domain'))->map(fn ($domain) => strtolower(rtrim(trim($domain), '.')))->filter()->unique()->values()->all();
        if (! filled($this->option('customer')) || ! filled($this->option('installation-id')) || $domains === []) {
            $this->error('Customer, installation ID and at least one domain are required.');

            return self::INVALID;
        }
        $payload = [
            'license_id' => (string) str()->uuid(), 'customer' => $this->option('customer'),
            'product_id' => config('license.product_id'), 'installation_id' => $this->option('installation-id'),
            'domains' => $domains, 'issued_at' => now()->toIso8601String(), 'expires_at' => $this->option('expires') ?: null,
        ];
        $document = $licenses->sign($payload, trim(File::get($privateKeyPath)));
        File::put($this->option('output'), json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->info('Signed licence written to '.$this->option('output'));

        return self::SUCCESS;
    }
}
