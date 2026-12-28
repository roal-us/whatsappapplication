<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('license:generate-keys {--directory=storage/app/license-issuer}')]
#[Description('Generate Ed25519 licence signing keys (software owner server only)')]
class GenerateLicenseKeys extends Command
{
    public function handle(): int
    {
        if (! config('license.issuer_enabled')) {
            $this->error('Licence issuing is disabled on this server. Set LICENSE_ISSUER_ENABLED=true only on the software owner server.');

            return self::FAILURE;
        }
        if (! extension_loaded('sodium')) {
            $this->error('The Sodium PHP extension is required.');

            return self::FAILURE;
        }
        $directory = base_path($this->option('directory'));
        $privatePath = $directory.DIRECTORY_SEPARATOR.'private.key';
        $publicPath = $directory.DIRECTORY_SEPARATOR.'public.key';
        if (File::exists($privatePath) || File::exists($publicPath)) {
            $this->error('Key files already exist; refusing to overwrite them.');

            return self::FAILURE;
        }
        File::ensureDirectoryExists($directory);
        $pair = sodium_crypto_sign_keypair();
        File::put($privatePath, base64_encode(sodium_crypto_sign_secretkey($pair)));
        File::put($publicPath, base64_encode(sodium_crypto_sign_publickey($pair)));
        @chmod($privatePath, 0600);
        $this->info("Private key: {$privatePath}");
        $this->info("Public key: {$publicPath}");
        $this->warn('Back up the private key securely and never deploy it to a client server.');

        return self::SUCCESS;
    }
}
