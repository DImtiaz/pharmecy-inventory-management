<?php

namespace App\Http\Controllers;

use App\Services\Documents\PdfRenderer;
use App\Services\Reports\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(): Response
    {
        return Inertia::render('reports/index', [
            'reports' => collect(ReportService::REPORTS)->map(fn ($r, $key) => ['key' => $key, 'title' => $r['title']])->values(),
        ]);
    }

    public function show(Request $request, string $report): Response
    {
        [$params, $result] = $this->resolve($request, $report);

        return Inertia::render('reports/show', [
            'report' => ['key' => $report, 'title' => ReportService::REPORTS[$report]['title'], 'dates' => ReportService::REPORTS[$report]['dates']],
            'params' => $params,
            'result' => $result,
        ]);
    }

    public function csv(Request $request, string $report): HttpResponse
    {
        [$params, $result] = $this->resolve($request, $report);
        $path = tempnam(sys_get_temp_dir(), 'report').'.csv';
        $writer = SimpleExcelWriter::create($path);

        foreach ($result['rows'] as $row) {
            $writer->addRow(collect($result['columns'])->mapWithKeys(fn ($c) => [$c['label'] => $row[$c['key']] ?? ''])->all());
        }
        if ($result['totals']) {
            $writer->addRow(collect($result['columns'])->mapWithKeys(fn ($c, $i) => [$c['label'] => $i === 0 ? 'Total' : ($result['totals'][$c['key']] ?? '')])->all());
        }
        $writer->close();

        return response()->download($path, "{$report}-{$params['from']}-{$params['to']}.csv")->deleteFileAfterSend();
    }

    public function pdf(Request $request, string $report, PdfRenderer $pdf): HttpResponse
    {
        [$params, $result] = $this->resolve($request, $report);
        $meta = ReportService::REPORTS[$report];

        return $pdf->download('pdf.report', [
            'title' => $meta['title'],
            'subtitle' => $meta['dates'] ? "{$params['from']} — {$params['to']}" : 'As of '.now()->format('d M Y'),
            'result' => $result,
        ], "{$report}.pdf", 'A4', count($result['columns']) > 6 ? 'L' : 'P');
    }

    /** @return array{0: array{from: string, to: string, group: string}, 1: array<string, mixed>} */
    private function resolve(Request $request, string $report): array
    {
        abort_unless(isset(ReportService::REPORTS[$report]), 404);

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'group' => ['nullable', 'in:day,month'],
        ]);

        $to = $request->date('to')?->toImmutable() ?? CarbonImmutable::today();
        $from = $request->date('from')?->toImmutable() ?? $to->subDays(29);
        $group = $request->query('group', 'day');
        $params = ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'group' => $group];

        return [$params, $this->reports->run($report, $from, $to, $group)];
    }
}
