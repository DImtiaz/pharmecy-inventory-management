<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Services\Documents\PdfRenderer;
use App\Services\Stock\ReorderService;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReorderController extends Controller
{
    public function index(ReorderService $reorder): Response
    {
        return Inertia::render('stock/reorder', ['groups' => $reorder->list()]);
    }

    public function csv(ReorderService $reorder): HttpResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'reorder').'.csv';
        $writer = SimpleExcelWriter::create($path);

        foreach ($reorder->list() as $group) {
            foreach ($group['items'] as $i) {
                $writer->addRow([
                    'Supplier' => $group['supplier'],
                    'Medicine' => $i['medicine'],
                    'Generic' => $i['generic_name'],
                    'In stock' => $i['stock_text'],
                    'Reorder level' => $i['reorder_level'],
                    'Sold last 30 days' => $i['sold_30_days'],
                    'Suggested order' => $i['suggested_text'],
                ]);
            }
        }
        $writer->close();

        return response()->download($path, 'reorder-list-'.now()->format('Y-m-d').'.csv')->deleteFileAfterSend();
    }

    public function pdf(ReorderService $reorder, PdfRenderer $pdf): HttpResponse
    {
        return $pdf->download('pdf.reorder', ['groups' => $reorder->list(), 'title' => 'Reorder list / অর্ডার তালিকা'], 'reorder-list-'.now()->format('Y-m-d').'.pdf');
    }
}
