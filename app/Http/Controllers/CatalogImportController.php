<?php

namespace App\Http\Controllers;

use App\Services\Import\CatalogImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CatalogImportController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('medicines/import', ['preview' => null]);
    }

    public function template(): BinaryFileResponse
    {
        return response()->download(resource_path('samples/catalog-template.csv'), 'medicine-catalog-template.csv');
    }

    public function preview(Request $request, CatalogImporter $importer): Response
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $token = Str::uuid().'.'.$ext;
        $file->storeAs('imports', $token, 'local');

        $result = $importer->preview(Storage::disk('local')->path('imports/'.$token), $ext);

        return Inertia::render('medicines/import', ['preview' => [
            'token' => $token,
            'file_name' => $file->getClientOriginalName(),
            'valid_count' => count($result['rows']),
            'error_count' => count($result['errors']),
            'create_count' => collect($result['rows'])->where('action', 'create')->count(),
            'update_count' => collect($result['rows'])->where('action', 'update')->count(),
            'rows' => collect($result['rows'])->take(100)->map(fn ($r) => [
                'row' => $r['row'],
                'action' => $r['action'],
                'brand_name' => $r['data']['brand_name'],
                'generic_name' => $r['data']['generic_name'],
                'strength' => $r['data']['strength'],
                'dosage_form' => $r['data']['dosage_form'],
                'manufacturer' => $r['data']['manufacturer'],
                'mrp' => $r['data']['mrp'],
            ])->values(),
            'errors' => $result['errors'],
        ]]);
    }

    public function store(Request $request, CatalogImporter $importer): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'regex:/^[0-9a-f\-]{36}\.(csv|xlsx)$/']]);
        $path = 'imports/'.$data['token'];

        abort_unless(Storage::disk('local')->exists($path), 404);

        $result = $importer->import(Storage::disk('local')->path($path), pathinfo($path, PATHINFO_EXTENSION));
        Storage::disk('local')->delete($path);

        $this->toast(__('Catalog imported: :c new, :u updated, :s skipped.', [
            'c' => $result['created'], 'u' => $result['updated'], 's' => $result['skipped'],
        ]));

        return redirect()->route('medicines.index');
    }
}
