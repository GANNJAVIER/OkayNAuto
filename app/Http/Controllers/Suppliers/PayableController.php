<?php

namespace App\Http\Controllers\Suppliers;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\Purchasing\PurchaseService;
use App\Services\Suppliers\SupplierService;
use App\Support\DocumentNumber;
use App\Support\Pages;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Accounts payable: supplier invoices, due dates and balances.
 */
class PayableController extends Controller
{
    public function __construct(private SupplierService $suppliers) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'status', 'supplier', 'from', 'to']);
        $preview = $request->query('preview');

        $payables = $preview === 'empty' ? collect() : $this->suppliers->payables($filters);

        return view('suppliers.payables.index', [
            'payables' => Pages::of($payables),
            'allPayables' => $payables, // the totals row counts every page
            'summary' => $this->suppliers->payableSummary(),
            'supplierOptions' => $this->suppliers->supplierOptions(),
            'methods' => $this->methodOptions(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    public function show(int $payable, PurchaseService $purchasing): View
    {
        $record = $this->suppliers->findPayable($payable) ?? abort(404, 'Invoice not found.');
        // The order and delivery behind this invoice, from Purchasing.
        $record->purchase = $purchasing->supplierHistory()->firstWhere('delivery_id', DocumentNumber::id($record->delivery_ref));

        return view('suppliers.payables.show', [
            'payable' => $record,
            'methods' => $this->methodOptions(),
        ]);
    }

    /**
     * @return array<string, string> value => label, for <x-form.select>
     */
    private function methodOptions(): array
    {
        return collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $method) => [$method->value => $method->label()])->all();
    }
}
