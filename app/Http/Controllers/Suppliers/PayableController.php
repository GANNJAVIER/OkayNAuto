<?php

namespace App\Http\Controllers\Suppliers;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\Suppliers\SupplierService;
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

        return view('suppliers.payables.index', [
            'payables' => $preview === 'empty' ? collect() : $this->suppliers->payables($filters),
            'summary' => $this->suppliers->payableSummary(),
            'supplierOptions' => $this->suppliers->supplierOptions(),
            'methods' => $this->methodOptions(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    public function show(int $payable): View
    {
        return view('suppliers.payables.show', [
            'payable' => $this->suppliers->findPayable($payable) ?? abort(404, 'Invoice not found.'),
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
