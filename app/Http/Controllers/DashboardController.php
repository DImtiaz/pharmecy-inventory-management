<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Services\AlertService;
use App\Services\Reports\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AlertService $alerts, ReportService $reports): Response
    {
        $owner = $this->isOwner();
        $today = CarbonImmutable::today();

        $todaySales = Sale::query()->where('status', 'completed')->whereBetween('sold_at', [$today, $today->endOfDay()]);

        $props = [
            'today' => [
                'bills' => (clone $todaySales)->count(),
                'my_bills' => (clone $todaySales)->where('user_id', $request->user()->id)->count(),
            ],
            'alerts' => $alerts->summary($owner),
            'recentSales' => Sale::query()->with(['customer:id,name', 'user:id,name'])->where('status', 'completed')
                ->latest('sold_at')->limit(8)->get()
                ->map(fn (Sale $s) => [
                    'id' => $s->id,
                    'invoice_no' => $s->invoice_no,
                    'sold_at' => $s->sold_at->toIso8601String(),
                    'customer' => $s->customer?->name,
                    'user' => $s->user?->name,
                    'total' => $s->total,
                    'due_amount' => $s->due_amount,
                ]),
            'owner' => null,
        ];

        if ($owner) {
            $day = $reports->run('profit', $today, $today);
            $month = $reports->run('profit', $today->startOfMonth(), $today);
            $chart = $reports->run('profit', $today->subDays(29), $today);
            $byDay = collect($chart['rows'])->keyBy('period');

            $props['owner'] = [
                'today_total' => $day['totals']['revenue'] ?? 0,
                'today_profit' => $day['totals']['profit'] ?? 0,
                'month_total' => $month['totals']['revenue'] ?? 0,
                'month_profit' => $month['totals']['profit'] ?? 0,
                'chart' => collect(range(29, 0))->map(function ($i) use ($today, $byDay) {
                    $d = $today->subDays($i)->toDateString();

                    return ['date' => $d, 'sales' => $byDay[$d]['revenue'] ?? 0, 'profit' => $byDay[$d]['profit'] ?? 0];
                })->values(),
            ];
        }

        return Inertia::render('dashboard', $props);
    }
}
