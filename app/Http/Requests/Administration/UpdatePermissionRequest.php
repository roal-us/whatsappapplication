<?php

namespace App\Http\Requests\Administration;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage permissions') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:125', 'regex:/^[a-z0-9]+(?: [a-z0-9]+)*$/', Rule::unique('permissions')->where('guard_name', 'web')->ignore($this->route('permission'))]];
    }

    public function messages(): array
    {
        return ['name.regex' => 'Use lowercase words separated by single spaces.'];
    }
}
