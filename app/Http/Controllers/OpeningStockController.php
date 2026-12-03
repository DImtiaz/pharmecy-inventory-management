<?php

namespace App\Http\Controllers;

use App\Services\Import\OpeningStockImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OpeningStockController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('stock/opening', ['preview' => null]);
    }

    public function template(): BinaryFileResponse
    {
        return response()->download(resource_path('samples/opening-stock-template.csv'), 'opening-stock-template.csv');
    }

    public function preview(Request $request, OpeningStockImporter $importer): Response
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $token = Str::uuid().'.'.$ext;
        $file->storeAs('imports', $token, 'local');

        $result = $importer->preview(Storage::disk('local')->path('imports/'.$token), $ext);

        return Inertia::render('stock/opening', ['preview' => [
            'token' => $token,
            'file_name' => $file->getClientOriginalName(),
            'valid_count' => count($result['rows']),
            'error_count' => count($result['errors']),
            'total_pieces' => array_sum(array_column($result['rows'], 'quantity')),
            'total_cost' => number_format(array_sum(array_map(fn ($r) => $r['quantity'] * $r['purchase_price'], $result['rows'])), 2, '.', ''),
            'rows' => array_slice($result['rows'], 0, 200),
            'errors' => $result['errors'],
        ]]);
    }

    public function store(Request $request, OpeningStockImporter $importer): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'regex:/^[0-9a-f\-]{36}\.(csv|xlsx)$/']]);
        $path = 'imports/'.$data['token'];
        abort_unless(Storage::disk('local')->exists($path), 404);

        $result = $importer->import(Storage::disk('local')->path($path), pathinfo($path, PATHINFO_EXTENSION), $request->user());
        Storage::disk('local')->delete($path);

        $this->toast(__('Opening stock imported: :n rows, :s skipped.', ['n' => $result['imported'], 's' => $result['skipped']]));

        return redirect('/stock');
    }
}
