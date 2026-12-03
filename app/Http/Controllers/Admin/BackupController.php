<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Lists spatie/laravel-backup archives on the local disk for download. */
class BackupController extends Controller
{
    private function folder(): string
    {
        return (string) config('backup.backup.name');
    }

    public function index(): Response
    {
        $disk = Storage::disk('local');
        $files = collect($disk->exists($this->folder()) ? $disk->files($this->folder()) : [])
            ->filter(fn ($f) => str_ends_with($f, '.zip'))
            ->map(fn ($f) => ['name' => basename($f), 'size' => $disk->size($f), 'date' => date('c', $disk->lastModified($f))])
            ->sortByDesc('date')->values();

        return Inertia::render('backups/index', ['backups' => $files]);
    }

    public function store(): RedirectResponse
    {
        try {
            Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]);
            activity()->log('backup.created');
            $this->toast(__('Backup created.'));
        } catch (Throwable $e) {
            report($e);
            $this->toast(__('Backup failed: :m', ['m' => $e->getMessage()]), 'error');
        }

        return back();
    }

    public function download(string $file): StreamedResponse
    {
        abort_unless(preg_match('/^[\w\-.]+\.zip$/', $file) === 1, 404);
        $path = $this->folder().'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }
}
