<?php

namespace App\Http\Controllers;

use App\Models\CustomerPayment;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Accounts\SupplierAccounts;
use App\Services\Documents\PdfRenderer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable PDFs for purchases and payment receipts.
 */
class DocumentController extends Controller
{
    public function __construct(private PdfRenderer $pdf) {}

    public function purchase(Purchase $purchase): Response
    {
        $purchase->load(['supplier', 'user:id,name', 'items.medicine']);

        return $this->pdf->download('pdf.purchase', [
            'purchase' => $purchase,
            'title' => 'Purchase summary / ক্রয় সারাংশ',
            'subtitle' => $purchase->purchase_no,
        ], $purchase->purchase_no.'.pdf');
    }

    public function supplierPayment(SupplierPayment $payment, SupplierAccounts $accounts): Response
    {
        $payment->load(['supplier', 'user:id,name']);

        return $this->pdf->download('pdf.payment-receipt', [
            'title' => 'Supplier payment / সরবরাহকারী পেমেন্ট',
            'subtitle' => 'SP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
            'partyLabel' => 'Paid to / প্রাপক',
            'party' => $payment->supplier->name.($payment->supplier->company ? ' ('.$payment->supplier->company.')' : ''),
            'payment' => $payment,
            'balance' => $accounts->due($payment->supplier),
        ], 'supplier-payment-'.$payment->id.'.pdf', 'A5');
    }

    public function customerPayment(CustomerPayment $payment, CustomerAccounts $accounts): Response
    {
        $payment->load(['customer', 'user:id,name']);

        return $this->pdf->download('pdf.payment-receipt', [
            'title' => 'Baki receipt / বাকি পরিশোধ রসিদ',
            'subtitle' => 'CP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
            'partyLabel' => 'Received from / প্রদানকারী',
            'party' => $payment->customer->name.' ('.$payment->customer->phone.')',
            'payment' => $payment,
            'balance' => $accounts->due($payment->customer),
        ], 'baki-receipt-'.$payment->id.'.pdf', 'A5');
    }
}
