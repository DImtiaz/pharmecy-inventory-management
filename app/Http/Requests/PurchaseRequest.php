<?php

namespace App\Http\Requests;

use App\Support\Expiry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isOwner();
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (is_string($items)) {
            $this->merge(['items' => json_decode($items, true) ?: []]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'supplier_invoice_no' => ['nullable', 'string', 'max:64'],
            'purchase_date' => ['required', 'date', 'before_or_equal:today'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', Rule::in(['cash', 'bkash', 'nagad', 'card', 'bank'])],
            'note' => ['nullable', 'string', 'max:1000'],
            'invoice_photo' => ['nullable', 'image', 'max:5120'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.batch_no' => ['required', 'string', 'max:64'],
            'items.*.expiry' => ['required', 'string', function (string $attr, mixed $value, Closure $fail) {
                $date = Expiry::parse((string) $value);

                if ($date === null) {
                    $fail(__('Use MM/YY for expiry.'));
                } elseif (Expiry::isPast($date)) {
                    $fail(__('Expiry :date is in the past.', ['date' => $date->format('m/Y')]));
                }
            }],
            'items.*.mfg_date' => ['nullable', 'string', 'max:10'],
            'items.*.pack_unit' => ['required', Rule::in(['box', 'strip', 'piece'])],
            'items.*.pack_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.bonus_qty' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.pack_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items.*.mrp' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'items.*.batch_no' => 'batch no',
            'items.*.expiry' => 'expiry',
            'items.*.pack_qty' => 'quantity',
            'items.*.pack_price' => 'purchase price',
            'items.*.mrp' => 'MRP',
        ];
    }
}
