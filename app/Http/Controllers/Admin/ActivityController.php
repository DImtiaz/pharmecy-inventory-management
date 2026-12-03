<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['user_id', 'action', 'from', 'to']);

        $page = Activity::query()->with(['causer', 'subject'])
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('description', 'like', $a.'%'))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')->paginate(50)->withQueryString()
            ->through(fn (Activity $a) => [
                'id' => $a->id,
                'date' => $a->created_at?->toIso8601String(),
                'user' => $a->causer?->name,
                'action' => $a->description,
                'subject' => $this->subjectLabel($a),
                'subject_url' => $this->subjectUrl($a),
                'properties' => $a->properties?->except(['items'])->map(fn ($v) => is_scalar($v) || $v === null ? $v : json_encode($v))->all() ?: (object) [],
            ]);

        $actions = Activity::query()->distinct()->pluck('description')
            ->map(fn ($d) => explode('.', $d)[0])->unique()->sort()->values();

        return Inertia::render('activity/index', [
            'activities' => $page,
            'filters' => (object) $filters,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'actions' => $actions,
        ]);
    }

    public function sms(): Response
    {
        return Inertia::render('activity/sms', [
            'logs' => SmsLog::query()->latest('id')->paginate(50)->through(fn (SmsLog $s) => [
                'id' => $s->id,
                'date' => $s->created_at?->toIso8601String(),
                'to' => $s->to,
                'message' => $s->message,
                'driver' => $s->driver,
                'status' => $s->status,
            ]),
        ]);
    }

    private function subjectLabel(Activity $a): ?string
    {
        $s = $a->subject;

        if (! $s) {
            return $a->subject_type ? class_basename($a->subject_type).' #'.$a->subject_id : null;
        }

        foreach (['invoice_no', 'purchase_no', 'return_no', 'adjustment_no', 'name'] as $attr) {
            if (! empty($s->{$attr})) {
                return (string) $s->{$attr};
            }
        }

        return class_basename($s).' #'.$s->getKey();
    }

    private function subjectUrl(Activity $a): ?string
    {
        $map = [
            'Sale' => '/sales/', 'Purchase' => '/purchases/', 'StockAdjustment' => '/adjustments/',
            'Customer' => '/customers/', 'Supplier' => '/suppliers/', 'CustomerReturn' => '/customer-returns/',
            'SupplierReturn' => '/supplier-returns/',
        ];
        $base = $a->subject_type ? ($map[class_basename($a->subject_type)] ?? null) : null;

        return $base ? $base.$a->subject_id : null;
    }
}
