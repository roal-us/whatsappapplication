@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<x-page-header :title="$companyMode ? 'Company settings' : 'System settings'" :text="$companyMode ? 'Company overrides. Values inherit the global defaults until saved here.' : 'Global defaults used by companies without an override.'" />
@php($settingTabs = $companyMode ? ['general' => 'General', 'sending' => 'Sending'] : ['general' => 'General', 'sending' => 'Sending', 'security' => 'Sign-in security', 'notifications' => 'Alerts and monitoring'])
<ul class="nav nav-tabs" role="tablist">@foreach ($settingTabs as $section => $label)<li><button class="nav-link {{ $loop->first ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#{{ $section }}Settings" type="button">{{ $label }}</button></li>@endforeach</ul>
<div class="tab-content" style="max-width: 820px">
    <div class="tab-pane active" id="generalSettings"><form class="panel" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" data-ajax>@csrf<input type="hidden" name="section" value="general"><div class="panel-body field-grid">
        <x-field label="Application name" for="app_name" required><input class="form-control" id="app_name" name="app_name" value="{{ $settings['app_name'] }}"></x-field>
        <x-field label="Company name" for="company_name" help="Fills the company_name variable in templates."><input class="form-control" id="company_name" name="company_name" value="{{ $settings['company_name'] }}"></x-field>
        <x-field label="Logo" for="logo" class="full" help="PNG, JPG or WebP up to 1 MB. Shown after the page reloads."><input class="form-control" id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"></x-field>
        <x-field label="Time zone" for="timezone"><select class="form-select" id="timezone" name="timezone">@foreach ($timezones as $timezone)<option @selected($settings['timezone'] === $timezone)>{{ $timezone }}</option>@endforeach</select></x-field>
        <x-field label="Default country code" for="default_country_code" help="Used for numbers without a country code."><div class="input-group"><span class="input-group-text">+</span><input class="form-control" id="default_country_code" name="default_country_code" value="{{ $settings['default_country_code'] }}" inputmode="numeric"></div></x-field>
        <x-field label="Rows per page" for="page_length"><select class="form-select" id="page_length" name="page_length">@foreach ([10, 25, 50, 100] as $length)<option @selected((int) $settings['page_length'] === $length)>{{ $length }}</option>@endforeach</select></x-field>
        <x-field label="Default WhatsApp instance" for="default_instance_id" help="Preselected, with its connector, in new campaigns."><select class="form-select" id="default_instance_id" name="default_instance_id"><option value="">None</option>@foreach ($instances as $instance)<option value="{{ $instance->id }}" @selected($settings['default_instance_id'] == $instance->id)>{{ $instance->connector->name }} / {{ $instance->name }}</option>@endforeach</select></x-field>
    </div><div class="wizard-foot"><span></span><button type="submit" class="btn btn-primary">Save general settings</button></div></form></div>

    <div class="tab-pane" id="sendingSettings"><form class="panel" method="POST" action="{{ route('settings.update') }}" data-ajax>@csrf<input type="hidden" name="section" value="sending"><div class="panel-body field-grid">
        <div class="note full"><i class="fa-solid fa-circle-info"></i><div>These are upper limits for every campaign. WaAPI’s own send protection always applies on top, and the system waits whenever WaAPI asks for it.</div></div>
        @foreach ([
            'send_min_interval' => ['Seconds between messages', 'Per WhatsApp number. Not below 3.'], 'send_max_interval' => ['Seconds between messages after throttling', 'Used for an hour after WaAPI slowed a number down.'],
            'send_batch_size' => ['Batch size', 'Messages reserved per round and campaign.'], 'send_max_concurrency' => ['Maximum parallel sends', 'Across all numbers. One number never sends in parallel.'],
            'send_max_attempts' => ['Attempts per message', 'Only for failures where nothing was sent.'], 'send_retry_backoff' => ['First retry after (seconds)', 'Doubles with every attempt.'],
            'send_failure_threshold' => ['Pause after failures in a row', null],
        ] as $name => [$label, $help])<x-field :label="$label" :for="$name" :help="$help"><input class="form-control" type="number" id="{{ $name }}" name="{{ $name }}" value="{{ $settings[$name] }}"></x-field>@endforeach
        <x-field label="Opt-out keywords" for="opt_out_keywords" help="Separated by commas. A reply with exactly one of these unsubscribes the sender."><input class="form-control" id="opt_out_keywords" name="opt_out_keywords" value="{{ $settings['opt_out_keywords'] }}"></x-field>
        <x-field label="Send from (time of day)" for="window_start"><input class="form-control" type="time" id="window_start" name="window_start" value="{{ $settings['window_start'] }}"></x-field>
        <x-field label="Send until" for="window_end" help="Leave both empty to send all day."><input class="form-control" type="time" id="window_end" name="window_end" value="{{ $settings['window_end'] }}"></x-field>
    </div><div class="wizard-foot"><span></span><button type="submit" class="btn btn-primary">Save sending settings</button></div></form></div>

    @if(!$companyMode)<div class="tab-pane" id="securitySettings"><form class="panel" method="POST" action="{{ route('settings.update') }}" data-ajax>@csrf<input type="hidden" name="section" value="security"><div class="panel-body field-grid">
        <x-field label="CAPTCHA on sign-in" for="captcha_provider" class="full"><select class="form-select" id="captcha_provider" name="captcha_provider"><option value="none">Off</option><option value="simple" @selected($settings['captcha_provider'] === 'simple')>Match the displayed code</option></select></x-field>
        <div class="note full"><i class="fa-solid fa-shield-halved"></i><div>This first-party CAPTCHA shows a short code on the login page. It does not use Google or send visitor data to another service.</div></div>
    </div><div class="wizard-foot"><span></span><button type="submit" class="btn btn-primary">Save security settings</button></div></form></div>

    <div class="tab-pane" id="notificationsSettings"><form class="panel" method="POST" action="{{ route('settings.update') }}" data-ajax>@csrf<input type="hidden" name="section" value="notifications"><div class="panel-body field-grid">
        <div class="full"><div class="form-label">Create an alert for</div><div class="check-grid">@foreach ($alertTypes as $type => $label)<label><input class="form-check-input" type="checkbox" name="alert_types[]" value="{{ $type }}" @checked(in_array($type, $settings['alert_types'], true))>{{ $label }}</label>@endforeach</div></div>
        <x-field label="Also send alerts by email" for="alert_email" help="Needs a working mail configuration."><select class="form-select" id="alert_email" name="alert_email"><option value="0">No</option><option value="1" @selected($settings['alert_email'])>Yes</option></select></x-field>
        <x-field label="Failure rate alert (%)" for="failure_rate_threshold"><input class="form-control" type="number" id="failure_rate_threshold" name="failure_rate_threshold" value="{{ $settings['failure_rate_threshold'] }}"></x-field>
        <x-field label="Worker counts as stopped after (minutes)" for="worker_stale_minutes"><input class="form-control" type="number" id="worker_stale_minutes" name="worker_stale_minutes" value="{{ $settings['worker_stale_minutes'] }}"></x-field>
        <x-field label="Refresh campaign monitor every (seconds)" for="monitor_poll_seconds"><input class="form-control" type="number" id="monitor_poll_seconds" name="monitor_poll_seconds" value="{{ $settings['monitor_poll_seconds'] }}"></x-field>
    </div><div class="wizard-foot"><span></span><button type="submit" class="btn btn-primary">Save alert settings</button></div></form></div>@endif
</div>
@endsection
