<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Inventory\CategoryService;
use App\Services\Inventory\StockCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockCountController extends Controller
{
    public function __construct(private StockCountService $counts) {}

    public function index(): View
    {
        return view('inventory.counts.index', [
            'counts' => Pages::of($this->counts->list()),
            'summary' => $this->counts->summary(),
        ]);
    }

    public function create(Request $request, CategoryService $categories): View
    {
        return view('inventory.counts.create', [
            'products' => $this->counts->sheet($request->query('category')),
            'categories' => $categories->names(),
        ]);
    }

    /**
     * Save a count sheet. "In progress" needs at least one product counted;
     * finishing needs every product on the sheet counted.
     */
    public function store(Request $request, CategoryService $categories): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['nullable', Rule::in(array_keys($categories->names()))],
            'counted' => ['array'],
            'counted.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'action' => ['required', Rule::in(['draft', 'complete'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'counted.*.integer' => 'Counted quantities must be whole numbers.',
            'counted.*.min' => 'Counted quantities cannot be negative.',
        ]);

        $sheet = $this->counts->sheet($data['category'] ?? null)->pluck('id');
        $counted = collect($data['counted'] ?? [])->filter(fn ($qty) => $qty !== null)->only($sheet->all());

        if ($counted->isEmpty()) {
            throw ValidationException::withMessages(['counted' => 'Enter the counted quantity of at least one product.']);
        }
        if ($data['action'] === 'complete' && $counted->count() < $sheet->count()) {
            $missing = $sheet->count() - $counted->count();
            throw ValidationException::withMessages(['counted' => "Count every product before finishing: {$missing} still blank. Save as in progress to finish later."]);
        }

        $complete = $data['action'] === 'complete';
        $saved = $this->counts->create($data['category'] ?? null, $counted->map(fn ($qty) => (int) $qty)->all(), $complete, $data['notes'] ?? null);

        return redirect()->route('inventory.counts.show', ['count' => $saved->id])
            ->with('success', $complete ? "{$saved->reference} finished: stock now matches the count." : "{$saved->reference} saved as in progress.");
    }

    public function show(int $count): View
    {
        return view('inventory.counts.show', [
            'count' => $this->counts->find($count),
        ]);
    }
}
