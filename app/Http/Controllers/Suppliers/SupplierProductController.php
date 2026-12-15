<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Services\Suppliers\SupplierCostService;
use App\Services\Suppliers\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Products a supplier sells (the product/supplier link). No cost is typed
 * here: a product has many suppliers, and the owner compares what each one
 * charged on the product page (Supplier costs, from deliveries).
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
        ], [], ['product_id' => 'product']);

        if ($this->costs->supplierProducts($supplier)->contains('product_id', (int) $data['product_id'])) {
            return back()->withInput()->withErrors(['product_id' => 'This supplier already has that product.']);
        }

        $this->costs->addProduct($supplier, (int) $data['product_id']);

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', $options[$data['product_id']].' added to '.$record->name.'.');
    }

    public function destroy(int $supplier, int $product): RedirectResponse
    {
        $this->suppliers->find($supplier) ?? abort(404);
        $link = $this->costs->supplierProducts($supplier)->firstWhere('product_id', $product) ?? abort(404);

        $this->costs->removeProduct($supplier, $product);

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', "{$link->product} removed from this supplier.");
    }
}
