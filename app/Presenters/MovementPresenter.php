<?php

namespace App\Presenters;

use App\Models\CustomerReturn;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\SupplierReturn;

class MovementPresenter
{
    /** @return array<string, mixed> */
    public function row(StockMovement $m): array
    {
        [$label, $url] = $this->reference($m);

        return [
            'id' => $m->id,
            'created_at' => $m->created_at?->toISOString(),
            'type' => $m->type->value,
            'type_label' => $m->type->label(),
            'quantity' => $m->quantity,
            'balance_after' => $m->balance_after,
            'batch_no' => $m->batch?->batch_no,
            'reference' => $label,
            'reference_url' => $url,
            'user' => $m->user?->name,
            'note' => $m->note,
        ];
    }

    /** @return array{0: string|null, 1: string|null} */
    private function reference(StockMovement $m): array
    {
        $ref = $m->reference;
        $owner = (bool) request()->user()?->isOwner();

        return match (true) {
            $ref instanceof Sale => [$ref->invoice_no, "/sales/{$ref->id}"],
            $ref instanceof Purchase => [$ref->purchase_no, $owner ? "/purchases/{$ref->id}" : null],
            $ref instanceof CustomerReturn => [$ref->return_no, "/customer-returns/{$ref->id}"],
            $ref instanceof SupplierReturn => [$ref->return_no, $owner ? "/supplier-returns/{$ref->id}" : null],
            $ref instanceof StockAdjustment => [$ref->adjustment_no, $owner ? "/adjustments/{$ref->id}" : null],
            default => [null, null],
        };
    }
}
