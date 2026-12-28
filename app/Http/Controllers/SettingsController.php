<?php

namespace App\Http\Controllers;

use App\Models\WhatsappInstance;
use App\Services\ActivityLogger;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    public function edit(Request $request): View
    {
        $values = $this->settings->all();
        $companyMode = $request->user()->hasRole('Admin') && ! $request->user()->hasRole('Super Admin');

        return view('settings.edit', [
            'settings' => collect($values)->except('captcha_secret_key')->all(),
            'hasCaptchaSecret' => filled($values['captcha_secret_key']),
            'alertTypes' => SettingsService::ALERT_TYPES,
            'timezones' => timezone_identifiers_list(),
            'instances' => WhatsappInstance::query()->with('connector:id,name')->orderBy('name')->get(),
            'companyMode' => $companyMode,
        ]);
    }

    public function update(Request $request, ActivityLogger $activity): JsonResponse
    {
        $companyMode = $request->user()->hasRole('Admin') && ! $request->user()->hasRole('Super Admin');
        abort_if($companyMode && in_array($request->input('section'), ['security', 'notifications'], true), 403);
        $data = $request->validate($this->rules($request, (string) $request->input('section')));

        if ($request->hasFile('logo')) {
            $previous = $this->settings->get('logo_path');
            $data['logo_path'] = $request->file('logo')->store('branding', 'public');
            if ($previous && ! $companyMode) {
                Storage::disk('public')->delete($previous);
            }
        }
        if (($data['captcha_secret_key'] ?? null) === null) {
            unset($data['captcha_secret_key']);
        }
        unset($data['section'], $data['logo']);

        $before = $this->settings->all();
        $this->settings->update($data, $companyMode ? $request->user()->activeCompanyId() : null);
        $changed = array_filter($data, fn ($value, $key) => $before[$key] != $value, ARRAY_FILTER_USE_BOTH);
        if ($changed !== []) {
            $activity->log('settings updated', 'settings', 'Updated '.str($request->input('section'))->headline().' settings.', null, $changed);
        }

        return $this->success('Settings saved.');
    }

    /** @return array<string, mixed> */
    private function rules(Request $request, string $section): array
    {
        return ['section' => ['required', Rule::in(['general', 'sending', 'security', 'notifications'])], ...match ($section) {
            'general' => [
                'app_name' => ['required', 'string', 'max:60'], 'company_name' => ['nullable', 'string', 'max:120'],
                // SVG is excluded because it can carry scripts.
                'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
                'timezone' => ['required', 'timezone:all'], 'default_country_code' => ['required', 'regex:/^[1-9]\d{0,3}$/'], 'page_length' => ['required', Rule::in([10, 25, 50, 100])],
                'default_instance_id' => ['nullable', Rule::exists('whatsapp_instances', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->when($request->user()->hasRole('Admin') && ! $request->user()->hasRole('Super Admin'), fn ($query) => $query->where('company_id', $request->user()->activeCompanyId())))],
            ],
            'sending' => [
                'send_min_interval' => ['required', 'integer', 'min:3', 'max:3600'], 'send_max_interval' => ['required', 'integer', 'gte:send_min_interval', 'max:3600'],
                'send_batch_size' => ['required', 'integer', 'min:1', 'max:100'], 'send_max_concurrency' => ['required', 'integer', 'min:1', 'max:10'],
                'send_max_attempts' => ['required', 'integer', 'min:1', 'max:10'], 'send_retry_backoff' => ['required', 'integer', 'min:10', 'max:3600'], 'send_failure_threshold' => ['required', 'integer', 'min:1', 'max:50'],
                'window_start' => ['nullable', 'date_format:H:i', 'required_with:window_end'], 'window_end' => ['nullable', 'date_format:H:i', 'required_with:window_start'],
                'opt_out_keywords' => ['required', 'string', 'max:250'],
            ],
            'security' => [
                'captcha_provider' => ['required', Rule::in(['none', 'simple'])],
            ],
            'notifications' => [
                'alert_types' => ['nullable', 'array'], 'alert_types.*' => [Rule::in(array_keys(SettingsService::ALERT_TYPES))], 'alert_email' => ['required', 'boolean'],
                'failure_rate_threshold' => ['required', 'integer', 'min:1', 'max:100'], 'worker_stale_minutes' => ['required', 'integer', 'min:1', 'max:60'], 'monitor_poll_seconds' => ['required', 'integer', 'min:2', 'max:60'],
            ],
            default => [],
        }];
    }
}
