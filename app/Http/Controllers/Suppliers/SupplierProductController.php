<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Services\Suppliers\SupplierCostService;
use App\Services\Suppliers\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Products a supplier sells and their purchase cost (product/supplier link).
 */
class SupplierProductController extends Controller
{
    public function __construct(private SupplierService $suppliers, private SupplierCostService $costs) {}

    public function store(Request $request, int $supplier): RedirectResponse
    {
        $record = $this->suppliers->find($supplier) ?? abort(404);
        $options = $this->suppliers->productOptions();

        $data = $request->validate([
            'product_id' => ['required', Rule::in(array_keys($options))],
            'cost' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
        ], [], ['product_id' => 'product', 'cost' => 'purchase cost']);

        if ($this->costs->supplierProducts($supplier)->contains('product_id', (int) $data['product_id'])) {
            return back()->withInput()
                ->withErrors(['product_id' => 'This supplier already has that product. Edit its cost instead.']);
        }

        $this->costs->addProduct($supplier, (int) $data['product_id'], (float) $data['cost']);

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', $options[$data['product_id']].' added to '.$record->name.'.');
    }

    /**
     * The edit-cost dialog uses "new_cost" so its errors never show in the
     * add-product dialog on the same page.
     */
    public function update(Request $request, int $supplier, int $product): RedirectResponse
    {
        $link = $this->findOrFail($supplier, $product);

        $data = $request->validate(
            ['new_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99']],
            [], ['new_cost' => 'purchase cost'],
        );

        $this->costs->updateCost($supplier, $product, (float) $data['new_cost'], (float) $link->cost);

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', "Purchase cost of {$link->product} updated.");
    }

    public function destroy(int $supplier, int $product): RedirectResponse
    {
        $link = $this->findOrFail($supplier, $product);

        $this->costs->removeProduct($supplier, $product);

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', "{$link->product} removed from this supplier.");
    }

    private function findOrFail(int $supplier, int $product): object
    {
        $this->suppliers->find($supplier) ?? abort(404);

        return $this->costs->supplierProducts($supplier)->firstWhere('product_id', $product) ?? abort(404);
    }
}
