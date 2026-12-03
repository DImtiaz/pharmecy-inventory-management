<?php

namespace App\Http\Requests;

use App\Enums\DosageForm;
use App\Models\MedicineBarcode;
use App\Services\Catalog\MedicineService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isOwner();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $medicineId = $this->route('medicine')?->id;

        return [
            'brand_name' => ['required', 'string', 'max:255'],
            'generic_name' => ['required', 'string', 'max:255'],
            'strength' => ['nullable', 'string', 'max:100'],
            'dosage_form' => ['required', Rule::in(DosageForm::values())],
            'manufacturer_id' => ['nullable', 'integer', 'exists:manufacturers,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'barcodes' => ['nullable', 'string', 'max:1000', function (string $attr, mixed $value, Closure $fail) use ($medicineId) {
                foreach (MedicineService::splitBarcodes($value) as $code) {
                    $owner = MedicineBarcode::query()->where('barcode', $code)->value('medicine_id');

                    if ($owner !== null && $owner !== $medicineId) {
                        $fail(__('Barcode :code already belongs to another medicine.', ['code' => $code]));
                    }
                }
            }],
            'rack_location' => ['nullable', 'string', 'max:50'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:1000000'],
            'units_per_strip' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'strips_per_box' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'latest_mrp' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'prescription_required' => ['boolean'],
            'controlled' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public function medicineData(): array
    {
        return collect($this->validated())->except('barcodes')->all();
    }

    /** @return list<string> */
    public function barcodes(): array
    {
        return MedicineService::splitBarcodes($this->input('barcodes'));
    }
}
