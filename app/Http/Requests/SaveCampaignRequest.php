<?php

namespace App\Http\Requests;

use App\Models\WhatsappInstance;
use App\Services\SettingsService;
use App\Support\Format;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Only the name is required: an unfinished campaign may be saved as a draft. */
class SaveCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('campaign') ? 'edit' : 'create');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $minimum = (int) app(SettingsService::class)->get('send_min_interval');

        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in(['marketing', 'service'])],
            'whatsapp_instance_id' => ['nullable', Rule::exists('whatsapp_instances', 'id')->whereNull('deleted_at')],
            'contact_pool_id' => ['nullable', Rule::exists('contact_pools', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->where('company_id', $this->user()->activeCompanyId()))],
            'audience_mode' => ['nullable', Rule::in(['pool', 'selected'])],
            'contact_ids' => ['nullable', 'array', 'required_if:audience_mode,selected', 'min:1'],
            'contact_ids.*' => ['integer', Rule::exists('contacts', 'id')->where(fn ($query) => $query->where('contact_pool_id', $this->input('contact_pool_id')))],
            'message_template_id' => ['nullable', Rule::exists('message_templates', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->where('company_id', $this->user()->activeCompanyId()))],
            'variables' => ['nullable', 'array', 'max:50'],
            'variables.*' => ['nullable', 'string', 'max:500'],
            'exclude_missing' => ['nullable', 'boolean'],
            'scheduled_at' => ['nullable', 'date'],
            'min_interval' => ['nullable', 'integer', "min:{$minimum}", 'max:3600'],
            'window_start' => ['nullable', 'date_format:H:i', 'required_with:window_end'],
            'window_end' => ['nullable', 'date_format:H:i', 'required_with:window_start'],
            'priority' => ['nullable', Rule::in(['normal', 'high'])],
            'assignees' => ['nullable', 'array'],
            'assignees.*' => [Rule::exists('users', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->whereExists(function ($membership): void {
                $membership->selectRaw('1')->from('company_user')->whereColumn('company_user.user_id', 'users.id')->where('company_user.company_id', $this->user()->activeCompanyId());
            }))],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('scheduled_at') && Format::parseInput($this->input('scheduled_at'))?->isPast()) {
                $validator->errors()->add('scheduled_at', 'Choose a time in the future.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function campaignAttributes(): array
    {
        $data = $this->validated();

        return [
            ...collect($data)->only(['name', 'description', 'type', 'whatsapp_instance_id', 'contact_pool_id', 'message_template_id'])->all(),
            'audience_mode' => $data['audience_mode'] ?? 'pool',
            'connector_id' => isset($data['whatsapp_instance_id']) ? WhatsappInstance::find($data['whatsapp_instance_id'])?->connector_id : null,
            'variables' => array_filter($data['variables'] ?? [], filled(...)) ?: null,
            'exclude_missing' => $this->boolean('exclude_missing'),
            'scheduled_at' => Format::parseInput($data['scheduled_at'] ?? null),
            'sending_options' => array_filter(collect($data)->only(['min_interval', 'window_start', 'window_end', 'priority'])->all(), filled(...)) ?: null,
        ];
    }
}
