<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isOwner();
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('opening_due'))) {
            $this->merge(['opening_due' => 0]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // opening_due defaults to 0 (see prepareForValidation)
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'opening_due' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.regex' => __('Phone must be a Bangladeshi mobile number like 01712345678.')];
    }
}
