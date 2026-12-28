<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SettingsService
{
    private const CACHE_KEY = 'system-settings';

    public const ALERT_TYPES = [
        'instance_disconnected' => 'WhatsApp instance disconnected',
        'authentication_failure' => 'API authentication failure',
        'api_unavailable' => 'API unavailable',
        'rate_limit' => 'API rate limit',
        'campaign_failed' => 'Campaign processing failure',
        'high_failure_rate' => 'High message failure rate',
        'worker_stopped' => 'Queue worker stopped',
        'webhook_failure' => 'Webhook failure',
        'campaign_paused' => 'Campaign paused',
        'campaign_completed' => 'Campaign completed',
        'campaign_cancelled' => 'Campaign cancelled',
    ];

    private const SECRETS = ['captcha_secret_key'];

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** @var array<int, array<string, mixed>> */
    private array $companyValues = [];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'app_name' => config('app.name'),
            'company_name' => null,
            'logo_path' => null,
            'timezone' => config('app.timezone'),
            'default_country_code' => '92',
            'page_length' => 25,
            'default_instance_id' => null,
            'captcha_provider' => 'none',
            'captcha_site_key' => null,
            'captcha_secret_key' => null,
            'send_min_interval' => 8,
            'send_max_interval' => 60,
            'send_batch_size' => 20,
            'send_max_concurrency' => 2,
            'send_max_attempts' => 3,
            'send_retry_backoff' => 60,
            'send_failure_threshold' => 5,
            'window_start' => null,
            'window_end' => null,
            'opt_out_keywords' => 'STOP, UNSUBSCRIBE',
            'monitor_poll_seconds' => 5,
            'worker_stale_minutes' => 3,
            'failure_rate_threshold' => 20,
            'alert_types' => array_keys(self::ALERT_TYPES),
            'alert_email' => false,
        ];
    }

    public function get(string $key, ?int $companyId = null): mixed
    {
        $value = $this->all($companyId)[$key] ?? null;

        return $value !== null && in_array($key, self::SECRETS, true) ? Crypt::decryptString($value) : $value;
    }

    /** @return array<string, mixed> Secrets stay encrypted here. */
    public function all(?int $companyId = null): array
    {
        $global = $this->values ??= [...self::defaults(), ...Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::query()
            ->pluck('value', 'key')
            ->map(fn (?string $value) => $value === null ? null : json_decode($value, true))
            ->all())];
        $companyId ??= auth()->user()?->activeCompanyId();
        if (! $companyId) {
            return $global;
        }

        return [...$global, ...($this->companyValues[$companyId] ??= Cache::rememberForever("company-settings:{$companyId}", fn () => CompanySetting::query()->where('company_id', $companyId)
            ->pluck('value', 'key')->map(fn (?string $value) => $value === null ? null : json_decode($value, true))->all()))];
    }

    /** @param array<string, mixed> $values */
    public function update(array $values, ?int $companyId = null): void
    {
        $companyId ??= auth()->user()?->hasRole('Admin') && ! auth()->user()?->hasRole('Super Admin') ? auth()->user()->activeCompanyId() : null;
        foreach (array_intersect_key($values, self::defaults()) as $key => $value) {
            if ($value !== null && in_array($key, self::SECRETS, true)) {
                $value = Crypt::encryptString($value);
            }
            $companyId
                ? CompanySetting::updateOrCreate(['company_id' => $companyId, 'key' => $key], ['value' => json_encode($value)])
                : SystemSetting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        }

        Cache::forget($companyId ? "company-settings:{$companyId}" : self::CACHE_KEY);
        if ($companyId) {
            unset($this->companyValues[$companyId]);
        } else {
            $this->values = null;
        }
    }

    /** Add a complete company settings profile without overwriting later administrator changes. */
    public function initializeCompany(int $companyId, array $overrides = []): void
    {
        foreach ([...self::defaults(), ...$overrides] as $key => $value) {
            CompanySetting::firstOrCreate(
                ['company_id' => $companyId, 'key' => $key],
                ['value' => json_encode($value)],
            );
        }
        Cache::forget("company-settings:{$companyId}");
        unset($this->companyValues[$companyId]);
    }

    public function logoUrl(): ?string
    {
        return $this->get('logo_path') ? asset('storage/'.$this->get('logo_path')) : null;
    }
}
