<?php

namespace App\Http\Requests\Administration;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage users') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->route('user'))],
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web'), Rule::notIn($this->user()->hasRole('Super Admin') ? [] : ['Super Admin'])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
            'is_active' => ['required', 'boolean'],
            'company_ids' => ['nullable', 'array', 'min:1'],
            'company_ids.*' => ['integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
        ];
    }
}
