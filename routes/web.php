<?php

use App\Http\Controllers\CatalogImportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::patch('locale', [LocaleController::class, 'update'])->name('locale.update');

    /*
    | Owner-only routes. Registered before the shared ones so that fixed paths
    | like /medicines/create win over /medicines/{medicine}.
    */
    Route::middleware('can:owner')->group(function () {
        Route::get('medicines/create', [MedicineController::class, 'create'])->name('medicines.create');
        Route::post('medicines', [MedicineController::class, 'store'])->name('medicines.store');
        Route::get('medicines/import', [CatalogImportController::class, 'create'])->name('medicines.import');
        Route::get('medicines/import/template', [CatalogImportController::class, 'template'])->name('medicines.import.template');
        Route::post('medicines/import/preview', [CatalogImportController::class, 'preview'])->name('medicines.import.preview');
        Route::post('medicines/import', [CatalogImportController::class, 'store'])->name('medicines.import.store');
        Route::get('medicines/{medicine}/edit', [MedicineController::class, 'edit'])->name('medicines.edit');
        Route::put('medicines/{medicine}', [MedicineController::class, 'update'])->name('medicines.update');
        Route::delete('medicines/{medicine}', [MedicineController::class, 'destroy'])->name('medicines.destroy');

        Route::get('lookups/{type}', [LookupController::class, 'index'])->name('lookups.index');
        Route::post('lookups/{type}', [LookupController::class, 'store'])->name('lookups.store');
        Route::put('lookups/{type}/{id}', [LookupController::class, 'update'])->name('lookups.update');
        Route::delete('lookups/{type}/{id}', [LookupController::class, 'destroy'])->name('lookups.destroy');

        Route::resource('suppliers', SupplierController::class);
    });

    // Shared by owner and salesman.
    Route::get('medicines', [MedicineController::class, 'index'])->name('medicines.index');
    Route::get('medicines-search', [MedicineController::class, 'search'])->name('medicines.search');
    Route::get('medicines/{medicine}', [MedicineController::class, 'show'])->name('medicines.show');
});

require __DIR__.'/settings.php';
