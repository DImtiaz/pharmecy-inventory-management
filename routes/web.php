<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\ShopSettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CatalogImportController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\OpeningStockController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\Stock\AdjustmentController;
use App\Http\Controllers\Stock\ReorderController;
use App\Http\Controllers\Stock\StockController;
use App\Http\Controllers\Stock\StockCountController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\SupplierReturnController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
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
        Route::post('suppliers/{supplier}/payments', [SupplierPaymentController::class, 'store'])->name('suppliers.payments.store');

        Route::post('purchases/check', [PurchaseController::class, 'check'])->name('purchases.check');
        Route::get('purchases/last-values/{medicine}', [PurchaseController::class, 'lastValues'])->name('purchases.last-values');
        Route::put('purchases/draft', [PurchaseController::class, 'saveDraft'])->name('purchases.draft.save');
        Route::delete('purchases/draft', [PurchaseController::class, 'discardDraft'])->name('purchases.draft.discard');
        Route::post('purchases/{purchase}/void', [PurchaseController::class, 'void'])->name('purchases.void');
        Route::get('purchases/{purchase}/photo', [PurchaseController::class, 'photo'])->name('purchases.photo');
        // POST for update too: the form carries an optional photo upload.
        Route::post('purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show', 'edit']);

        Route::get('purchases/{purchase}/pdf', [DocumentController::class, 'purchase'])->name('purchases.pdf');
        Route::get('supplier-payments/{payment}/pdf', [DocumentController::class, 'supplierPayment'])->name('supplier-payments.pdf');
        Route::post('sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');

        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::resource('supplier-returns', SupplierReturnController::class)->only(['index', 'create', 'store', 'show']);

        Route::get('stock/opening', [OpeningStockController::class, 'create'])->name('stock.opening');
        Route::get('stock/opening/template', [OpeningStockController::class, 'template'])->name('stock.opening.template');
        Route::post('stock/opening/preview', [OpeningStockController::class, 'preview'])->name('stock.opening.preview');
        Route::post('stock/opening', [OpeningStockController::class, 'store'])->name('stock.opening.store');

        Route::get('adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
        Route::get('adjustments/create', [AdjustmentController::class, 'create'])->name('adjustments.create');
        Route::get('adjustments/batches/{medicine}', [AdjustmentController::class, 'batches'])->name('adjustments.batches');
        Route::post('adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
        Route::get('adjustments/{adjustment}', [AdjustmentController::class, 'show'])->name('adjustments.show');
        Route::get('stock-counts', [StockCountController::class, 'create'])->name('stock-counts.create');
        Route::post('stock-counts', [StockCountController::class, 'store'])->name('stock-counts.store');
        Route::get('reorder', [ReorderController::class, 'index'])->name('reorder.index');
        Route::get('reorder/csv', [ReorderController::class, 'csv'])->name('reorder.csv');
        Route::get('reorder/pdf', [ReorderController::class, 'pdf'])->name('reorder.pdf');

        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::get('shop-settings', [ShopSettingsController::class, 'edit'])->name('shop-settings.edit');
        Route::post('shop-settings', [ShopSettingsController::class, 'update'])->name('shop-settings.update');
        Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('sms-logs', [ActivityController::class, 'sms'])->name('sms-logs.index');
        Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('backups/{file}', [BackupController::class, 'download'])->name('backups.download');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('reports/{report}/csv', [ReportController::class, 'csv'])->name('reports.csv');
        Route::get('reports/{report}/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    });

    // Shared by owner and salesman.
    Route::get('pos', [PosController::class, 'index'])->name('pos');
    Route::post('pos/sales', [PosController::class, 'store'])->name('pos.store');
    Route::get('pos/batches/{medicine}', [PosController::class, 'batches'])->name('pos.batches');
    Route::post('pos/held', [PosController::class, 'hold'])->name('pos.hold');
    Route::delete('pos/held/{heldBill}', [PosController::class, 'releaseHeld'])->name('pos.held.release');
    Route::get('pos/customers', [PosController::class, 'customers'])->name('pos.customers');
    Route::post('pos/customers', [PosController::class, 'createCustomer'])->name('pos.customers.store');

    Route::resource('customers', CustomerController::class)->except(['destroy']);
    Route::post('customers/{customer}/remind', [CustomerController::class, 'remind'])->name('customers.remind');
    Route::get('shop-settings/logo', [ShopSettingsController::class, 'logo'])->name('shop-settings.logo');
    Route::post('customers/{customer}/payments', [CustomerController::class, 'pay'])->name('customers.payments.store');
    Route::get('customer-payments/{payment}/pdf', [DocumentController::class, 'customerPayment'])->name('customer-payments.pdf');
    Route::get('sales/{sale}/return', [CustomerReturnController::class, 'create'])->name('customer-returns.create');
    Route::post('sales/{sale}/return', [CustomerReturnController::class, 'store'])->name('customer-returns.store');
    Route::get('customer-returns', [CustomerReturnController::class, 'index'])->name('customer-returns.index');
    Route::get('customer-returns/{customerReturn}', [CustomerReturnController::class, 'show'])->name('customer-returns.show');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::get('sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
    Route::get('sales/{sale}/pdf', [SaleController::class, 'pdf'])->name('sales.pdf');

    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('expiry', [StockController::class, 'expiry'])->name('stock.expiry');

    Route::get('medicines', [MedicineController::class, 'index'])->name('medicines.index');
    Route::get('medicines-search', [MedicineController::class, 'search'])->name('medicines.search');
    Route::get('medicines/{medicine}', [MedicineController::class, 'show'])->name('medicines.show');
});

require __DIR__.'/settings.php';
