<?php

namespace App\Services;

use App\Exceptions\LicenseException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use JsonException;

class LicenseService
{
    public function enforced(): bool
    {
        return (bool) config('license.enforce');
    }

    public function installationId(): string
    {
        $path = (string) config('license.installation_file');
        if (! File::exists($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, (string) Str::uuid());
        }

        return trim(File::get($path));
    }

    /** @return array<string, mixed> */
    public function verify(?string $host = null): array
    {
        if (! $this->enforced()) {
            return ['valid' => true, 'customer' => 'Development'];
        }
        if (! extension_loaded('sodium')) {
            throw new LicenseException('The Sodium PHP extension required for licence verification is unavailable.');
        }

        $path = (string) config('license.file');
        $publicKey = $this->decodeKey((string) config('license.public_key'), SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, 'public');
        if (! File::isFile($path)) {
            throw new LicenseException('No product licence is installed.');
        }

        try {
            $document = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LicenseException('The installed product licence is not valid JSON.');
        }
        $payload = $document['payload'] ?? null;
        $signature = isset($document['signature']) ? base64_decode($document['signature'], true) : false;
        if (! is_array($payload) || $signature === false || ! sodium_crypto_sign_verify_detached($signature, $this->canonical($payload), $publicKey)) {
            throw new LicenseException('The product licence signature is invalid.');
        }
        if (! hash_equals((string) config('license.product_id'), (string) ($payload['product_id'] ?? ''))) {
            throw new LicenseException('This licence belongs to a different product.');
        }
        if (! hash_equals($this->installationId(), (string) ($payload['installation_id'] ?? ''))) {
            throw new LicenseException('This licence belongs to a different installation. Contact the software provider.');
        }
        if (filled($payload['expires_at'] ?? null) && CarbonImmutable::parse($payload['expires_at'])->isPast()) {
            throw new LicenseException('The product licence has expired.');
        }

        $expectedHost = $this->normaliseHost($host ?: parse_url((string) config('app.url'), PHP_URL_HOST));
        $domains = array_map($this->normaliseHost(...), (array) ($payload['domains'] ?? []));
        if ($expectedHost === '' || ! in_array($expectedHost, $domains, true)) {
            throw new LicenseException("This licence is not approved for {$expectedHost}.");
        }

        return $payload;
    }

    /** @param array<string, mixed> $payload */
    public function sign(array $payload, string $secretKey): array
    {
        $key = $this->decodeKey($secretKey, SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, 'private');

        return ['payload' => $payload, 'signature' => base64_encode(sodium_crypto_sign_detached($this->canonical($payload), $key))];
    }

    /** @param array<string, mixed> $payload */
    private function canonical(array $payload): string
    {
        ksort($payload);

        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function decodeKey(string $key, int $length, string $type): string
    {
        $decoded = base64_decode(trim($key), true);
        if ($decoded === false || strlen($decoded) !== $length) {
            throw new LicenseException("The configured {$type} licence key is invalid.");
        }

        return $decoded;
    }

    private function normaliseHost(?string $host): string
    {
        return strtolower(rtrim(trim((string) $host), '.'));
    }
}
