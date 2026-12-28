<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Connector;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\DataTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->hasRole('Super Admin'), 403);

        if (! $request->expectsJson()) {
            return view('administration.companies.index');
        }

        return DataTable::respond($request, Company::query()->with(['users.roles', 'settings', 'connectors'])->withCount(['users', 'campaigns', 'contactPools']), ['name', 'slug'], ['name' => 'name', 'users_count' => 'users_count', 'campaigns_count' => 'campaigns_count', 'is_active' => 'is_active'], function (Company $company) {
            $admin = $company->users->first(fn (User $user) => $user->hasRole('Admin'));
            $connector = $company->connectors->firstWhere('provider', 'waapi');
            $settings = $company->settings->pluck('value', 'key')->map(fn (?string $value) => $value === null ? null : json_decode($value, true));

            return [
                ...$company->only(['id', 'name', 'slug', 'is_active']), 'route_id' => $company->getRouteKey(),
                'users_count' => (int) $company->users_count,
                'campaigns_count' => (int) $company->campaigns_count,
                'pools_count' => (int) $company->contact_pools_count,
                'admin_name' => $admin?->name,
                'admin_email' => $admin?->email,
                'timezone' => $settings->get('timezone'),
                'default_country_code' => $settings->get('default_country_code'),
                'page_length' => $settings->get('page_length'),
                'send_min_interval' => $settings->get('send_min_interval'),
                'send_batch_size' => $settings->get('send_batch_size'),
                'window_start' => $settings->get('window_start'),
                'window_end' => $settings->get('window_end'),
                'opt_out_keywords' => $settings->get('opt_out_keywords'),
                'monitor_poll_seconds' => $settings->get('monitor_poll_seconds'),
                'worker_stale_minutes' => $settings->get('worker_stale_minutes'),
                'failure_rate_threshold' => $settings->get('failure_rate_threshold'),
                'alert_email' => (bool) $settings->get('alert_email'),
                'alert_types' => $settings->get('alert_types') ?? [],
                'logo_url' => $settings->get('logo_path') ? Storage::url($settings->get('logo_path')) : null,
                'connector_enabled' => (bool) $connector,
                'connector_name' => $connector?->name,
                'connector_base_url' => $connector?->base_url,
            ];
        });
    }

    public function store(Request $request, SettingsService $settings): JsonResponse
    {
        abort_unless($request->user()->hasRole('Super Admin'), 403);
        $this->mergeSettingDefaults($request);
        $data = $request->validate($this->rules());
        $base = Str::slug($data['name']) ?: 'company';
        $slug = $base;
        for ($i = 2; Company::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        $logoPath = $request->hasFile('company_logo') ? $request->file('company_logo')->store('branding', 'public') : null;
        [$company, $admin] = DB::transaction(function () use ($data, $slug, $settings, $logoPath): array {
            $company = Company::create(['name' => $data['name'], 'slug' => $slug, 'is_active' => $data['is_active']]);
            $admin = User::create(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => Hash::make($data['admin_password']), 'is_active' => true]);
            $admin->syncRoles(['Admin']);
            $admin->companies()->attach($company->id, ['is_default' => true]);
            $settings->update([...SettingsService::defaults(), ...$this->settingValues($data), 'company_name' => $company->name, 'logo_path' => $logoPath], $company->id);
            if ($data['connector_enabled']) {
                Connector::create([
                    'company_id' => $company->id, 'name' => $data['connector_name'], 'provider' => 'waapi', 'credential_source' => 'database',
                    'base_url' => $data['connector_base_url'], 'api_key' => $data['connector_api_key'], 'webhook_secret' => $data['connector_webhook_secret'] ?? null,
                    'is_active' => true, 'created_by' => $admin->id,
                ]);
            }

            return [$company, $admin];
        });

        return response()->json(['success' => true, 'message' => "Company and admin {$admin->email} created.", 'data' => ['id' => $company->id, 'route_id' => $company->getRouteKey()]], 201);
    }

    public function update(Request $request, Company $company, SettingsService $settings): JsonResponse
    {
        abort_unless($request->user()->hasRole('Super Admin'), 403);
        $admin = $company->users()->whereHas('roles', fn ($query) => $query->where('name', 'Admin'))->first();
        $this->mergeSettingDefaults($request, $settings, $company->id);
        $data = $request->validate($this->rules($company, $admin));
        abort_if(! $data['is_active'] && $company->id === $request->user()->activeCompanyId(), 422, 'Switch to another company before deactivating this one.');
        DB::transaction(function () use ($request, $company, $admin, $data, $settings): void {
            $company->update(['name' => $data['name'], 'is_active' => $data['is_active']]);
            $admin ??= User::create(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => Hash::make($data['admin_password']), 'is_active' => true]);
            $admin->update(array_filter(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => filled($data['admin_password'] ?? null) ? Hash::make($data['admin_password']) : null]));
            $admin->syncRoles(['Admin']);
            $admin->companies()->syncWithoutDetaching([$company->id => ['is_default' => true]]);

            $currentLogo = $settings->get('logo_path', $company->id);
            $logoPath = $request->hasFile('company_logo') ? $request->file('company_logo')->store('branding', 'public') : $currentLogo;
            $settings->update([...$this->settingValues($data), 'company_name' => $company->name, 'logo_path' => $logoPath], $company->id);

            $connector = Connector::withoutGlobalScope('company')->where('company_id', $company->id)->where('provider', 'waapi')->first();
            if ($data['connector_enabled']) {
                $values = ['company_id' => $company->id, 'name' => $data['connector_name'], 'provider' => 'waapi', 'credential_source' => 'database', 'base_url' => $data['connector_base_url'], 'is_active' => true, 'created_by' => $admin->id];
                if (filled($data['connector_api_key'] ?? null)) {
                    $values['api_key'] = $data['connector_api_key'];
                }
                if (filled($data['connector_webhook_secret'] ?? null)) {
                    $values['webhook_secret'] = $data['connector_webhook_secret'];
                }
                $connector ? $connector->update($values) : Connector::create($values);
            } elseif ($connector) {
                $connector->update(['is_active' => false]);
            }
        });

        return response()->json(['success' => true, 'message' => 'Company updated.']);
    }

    private function rules(?Company $company = null, ?User $admin = null): array
    {
        $creating = ! $company;

        return [
            'name' => ['required', 'string', 'max:150'], 'is_active' => ['required', 'boolean'],
            'company_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin?->id)],
            'admin_password' => [$creating || ! $admin ? 'required' : 'nullable', 'confirmed', Password::defaults()],
            'timezone' => ['required', 'timezone:all'], 'default_country_code' => ['required', 'regex:/^[1-9]\d{0,3}$/'],
            'page_length' => ['required', Rule::in([10, 25, 50, 100])], 'send_min_interval' => ['required', 'integer', 'min:3', 'max:3600'],
            'send_batch_size' => ['required', 'integer', 'min:1', 'max:100'], 'window_start' => ['nullable', 'date_format:H:i', 'required_with:window_end'],
            'window_end' => ['nullable', 'date_format:H:i', 'required_with:window_start'], 'opt_out_keywords' => ['required', 'string', 'max:250'],
            'monitor_poll_seconds' => ['required', 'integer', 'min:2', 'max:60'], 'worker_stale_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'failure_rate_threshold' => ['required', 'integer', 'min:1', 'max:100'], 'alert_email' => ['nullable', 'boolean'], 'alert_types' => ['nullable', 'array'],
            'alert_types.*' => ['string', Rule::in(array_keys(SettingsService::ALERT_TYPES))],
            'connector_enabled' => ['required', 'boolean'], 'connector_name' => ['nullable', 'required_if:connector_enabled,1', 'string', 'max:100'],
            'connector_base_url' => ['nullable', 'required_if:connector_enabled,1', 'url:https', 'max:255'],
            'connector_api_key' => [$creating ? 'required_if:connector_enabled,1' : 'nullable', 'nullable', 'string', 'max:500'],
            'connector_webhook_secret' => ['nullable', 'string', 'min:16', 'max:255'],
        ];
    }

    private function settingValues(array $data): array
    {
        return collect($data)->only(['timezone', 'default_country_code', 'page_length', 'send_min_interval', 'send_batch_size', 'window_start', 'window_end', 'opt_out_keywords', 'monitor_poll_seconds', 'worker_stale_minutes', 'failure_rate_threshold', 'alert_email', 'alert_types'])->all();
    }

    private function mergeSettingDefaults(Request $request, ?SettingsService $settings = null, ?int $companyId = null): void
    {
        $values = $settings?->all($companyId) ?? SettingsService::defaults();
        $request->merge([
            'monitor_poll_seconds' => $request->input('monitor_poll_seconds', $values['monitor_poll_seconds']),
            'worker_stale_minutes' => $request->input('worker_stale_minutes', $values['worker_stale_minutes']),
            'failure_rate_threshold' => $request->input('failure_rate_threshold', $values['failure_rate_threshold']),
            'alert_email' => $request->boolean('alert_email'),
            'alert_types' => $request->input('alert_types', $values['alert_types']),
        ]);
    }

    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer', 'exists:companies,id']]);
        abort_unless($request->user()->hasRole('Super Admin') || $request->user()->companies()->whereKey($data['company_id'])->exists(), 403);
        $request->session()->put('company_id', (int) $data['company_id']);

        return redirect()->route('dashboard');
    }
}
