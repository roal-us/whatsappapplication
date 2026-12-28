<?php

namespace App\Http\Requests;

use App\Services\WhatsApp\ProviderManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveConnectorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage connectors');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $connector = $this->route('connector');
        $usesDatabase = $this->input('credential_source') === 'database';

        // A stored key must never be sent to a newly entered address without typing it again.
        $mustEnterKey = $usesDatabase && (! $connector || ! $connector->api_key || $connector->usesEnvironment() || rtrim((string) $this->input('base_url'), '/') !== $connector->resolvedBaseUrl());

        return [
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:100', Rule::unique('connectors')->where('company_id', $this->user()->activeCompanyId())->whereNull('deleted_at')->ignore($connector)],
            'provider' => ['required', Rule::in(array_keys(ProviderManager::PROVIDERS))],
            'credential_source' => ['required', Rule::in(['database'])],
            'base_url' => [Rule::requiredIf($usesDatabase), 'nullable', 'url:https', 'max:255'],
            'api_key' => [Rule::requiredIf($mustEnterKey), 'nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'min:16', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['api_key.required' => 'Enter the API key. It is required for new connectors and whenever the base URL changes.'];
    }

    /** @return array<string, mixed> Blank secrets keep their stored value. */
    public function attributesToSave(): array
    {
        $attributes = array_filter($this->validated(), fn ($value, $key) => $value !== null || ! in_array($key, ['api_key', 'webhook_secret', 'base_url'], true), ARRAY_FILTER_USE_BOTH);
        if ($this->route('connector')) {
            unset($attributes['company_id']);
        } elseif (! $this->user()->hasRole('Super Admin')) {
            $attributes['company_id'] = $this->user()->activeCompanyId();
        }

        return $attributes;
    }
}
