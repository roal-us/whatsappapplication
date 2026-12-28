<?php

namespace App\Services;

use Illuminate\Support\Str;

/** A first-party match-the-code challenge. No Google or third-party tracking. */
class CaptchaVerifier
{
    private const SESSION_KEY = 'login_captcha';

    public function __construct(private SettingsService $settings) {}

    public function enabled(): bool
    {
        return $this->settings->get('captcha_provider', companyId: 0) === 'simple';
    }

    /** @return array{code: string}|null */
    public function widget(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $code = Str::upper(Str::random(5));
        session()->put(self::SESSION_KEY, hash('sha256', $code));

        return ['code' => $code];
    }

    public function field(): string
    {
        return 'captcha';
    }

    public function passes(?string $response, ?string $ip = null): bool
    {
        $expected = session()->get(self::SESSION_KEY);
        $passes = filled($response) && is_string($expected) && hash_equals($expected, hash('sha256', Str::upper(trim($response))));
        if ($passes) {
            session()->forget(self::SESSION_KEY);
        }

        return $passes;
    }
}
