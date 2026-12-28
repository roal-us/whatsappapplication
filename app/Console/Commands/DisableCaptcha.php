<?php

namespace App\Console\Commands;

use App\Services\ActivityLogger;
use App\Services\SettingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('captcha:disable')]
#[Description('Turn off the sign-in CAPTCHA, for recovering from wrong keys')]
class DisableCaptcha extends Command
{
    public function handle(SettingsService $settings, ActivityLogger $activity): int
    {
        $settings->update(['captcha_provider' => 'none']);
        $activity->log('captcha disabled', 'settings', 'CAPTCHA was disabled from the command line.');
        $this->info('CAPTCHA is off. Correct the keys under Settings before turning it on again.');

        return self::SUCCESS;
    }
}
