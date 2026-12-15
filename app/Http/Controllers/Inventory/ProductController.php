<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Inventory\CategoryService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
use App\Services\Suppliers\SupplierCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private ProductService $products,
        private CategoryService $categories,
        private StockMovementService $movements,
    ) {}

    public function index(Request $request): View
    {
        return view('inventory.products.index', [
            'products' => Pages::of($this->products->list($request->only('q', 'category', 'status'))),
            'summary' => $this->products->summary(),
            'categories' => $this->categories->names(),
        ]);
    }

    /**
     * Add product: the same form as edit, starting at the default markup,
     * plus the stock on hand when the product is first entered.
     */
    public function create(): View
    {
        return view('inventory.products.create', [
            'product' => null,
            'categories' => $this->categories->names(),
            'markupRates' => $this->products->markupRates(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null, [
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $added = $this->products->create($data);

        return redirect()->route('inventory.products.show', ['product' => $added->id])
            ->with('success', "{$added->name} added.");
    }

    /**
     * Product page. Supplier costs come from Suppliers (SupplierCostService).
     */
    public function show(int $product, SupplierCostService $supplierCosts): View
    {
        return view('inventory.products.show', [
            'product' => $this->products->find($product),
            'movements' => $this->movements->forProduct($product),
            'priceHistory' => Pages::of($this->products->priceHistory($product), 10, 'prices', 'price-history'),
            'supplierCosts' => $supplierCosts->costsByProduct()->firstWhere('id', $product),
        ]);
    }

    public function edit(int $product): View
    {
        return view('inventory.products.edit', [
            'product' => $this->products->find($product),
            'categories' => $this->categories->names(),
            'markupRates' => $this->products->markupRates(),
        ]);
    }

    public function update(Request $request, int $product): RedirectResponse
    {
        $this->products->find($product); // 404 if unknown
        $data = $this->validated($request, $product);

        $this->products->update($product, $data);

        return redirect()->route('inventory.products.show', ['product' => $product])
            ->with('success', "{$data['name']} updated.");
    }

    /**
     * Rules shared by add and edit. The SKU must be unique (other than the
     * product being edited). Unit conversion rows left blank are ignored; a
     * filled row needs a pack unit other than the product's unit, used once,
     * and how many of the product's unit it holds.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $productId, array $extra = []): array
    {
        $otherSkus = $this->products->list()->where('id', '!=', $productId)->pluck('sku')->map(fn ($sku) => mb_strtolower($sku))->all();

        $request->merge(['conversions' => array_filter(
            (array) $request->input('conversions', []),
            fn ($row) => filled($row['unit'] ?? null) || filled($row['quantity'] ?? null),
        )]);

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['bail', 'required', 'string', 'max:40', function ($attribute, $value, $fail) use ($otherSkus) {
                if (in_array(mb_strtolower(trim($value)), $otherSkus, true)) {
                    $fail('Another product already uses this SKU.');
                }
            }],
            'category' => ['required', Rule::in(array_keys($this->categories->names()))],
            'brand' => ['nullable', 'string', 'max:60'],
            'unit' => ['required', 'string', 'max:20', 'regex:/^\pL[\pL .-]*$/u'],
            'cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'],
            'markup' => ['required', Rule::in(array_keys($this->products->markupRates()))],
            'low_stock_level' => ['required', 'integer', 'min:0', 'max:100000'],
            'conversions' => ['array', 'max:3'],
            'conversions.*.unit' => ['bail', 'required', 'string', 'max:20', 'regex:/^\pL[\pL .-]*$/u', 'distinct:ignore_case', function ($attribute, $value, $fail) use ($request) {
                $unit = $request->input('unit');
                if (is_string($unit) && mb_strtolower(trim($value)) === mb_strtolower(trim($unit))) {
                    $fail('A pack needs a different unit from the product.');
                }
            }],
            'conversions.*.quantity' => ['required', 'integer', 'min:2', 'max:10000'],
        ] + $extra, [
            'unit.regex' => 'The unit must be a word such as piece, set or liter (letters only).',
            'conversions.*.unit.regex' => 'The pack unit must be a word such as box or case (letters only).',
            'conversions.max' => 'Add at most 3 unit conversions.',
            'conversions.*.unit.required' => 'Enter the pack unit, e.g. box.',
            'conversions.*.unit.distinct' => 'This pack unit is already listed.',
            'conversions.*.quantity.required' => 'Enter how many are in one pack.',
            'conversions.*.quantity.min' => 'A pack holds at least 2.',
        ], ['sku' => 'SKU', 'stock' => 'stock on hand', 'low_stock_level' => 'low-stock level', 'conversions.*.quantity' => 'quantity']);
    }
}
