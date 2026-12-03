<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.unit' => ['required', Rule::in(['box', 'strip', 'piece'])],
            'items.*.unit_qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'items.*.discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'bill_discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'bill_discount_value' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['required', 'array', 'min:1', 'max:6'],
            'payments.*.method' => ['required', Rule::in(PaymentMethod::saleMethods())],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'payments.*.reference' => ['nullable', 'string', 'max:64'],
        ];
    }
}
