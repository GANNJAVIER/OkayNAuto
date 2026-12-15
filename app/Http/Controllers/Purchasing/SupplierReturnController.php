<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\SupplierReturnStatus;
use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Supplier returns: stocked items sent back to the supplier. A return takes
 * the items out of stock; a replacement puts them back (SupplierReturnService).
 */
class SupplierReturnController extends Controller
{
    public function __construct(private SupplierReturnService $returns) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'status']);
        $preview = $request->query('preview');

        return view('purchasing.returns.index', [
            'returns' => Pages::of($preview === 'empty' ? collect() : $this->returns->list($filters)),
            'summary' => $this->returns->summary(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    /**
     * New return. Without ?delivery=, find the delivery first.
     */
    public function create(Request $request, PurchaseService $purchasing): View
    {
        $search = trim((string) $request->query('delivery', ''));
        $delivery = $search !== '' ? $purchasing->findDelivery((int) preg_replace('/\D/', '', $search)) : null;

        return view('purchasing.returns.create', [
            'number' => $this->returns->nextNumber(),
            'search' => $search,
            'delivery' => $delivery,
            'lines' => $delivery ? $this->returns->returnableLines($delivery) : collect(),
            'recent' => $purchasing->recentDeliveries(5),
        ]);
    }

    public function store(Request $request, PurchaseService $purchasing): RedirectResponse
    {
        $delivery = $purchasing->findDelivery($request->integer('delivery_id')) ?? abort(404);
        $lines = $this->returns->returnableLines($delivery)->keyBy('product_id');

        $data = $request->validate([
            'delivery_id' => ['required'],
            'reason' => ['required', 'string', 'max:255'],
            'resolution' => ['required', Rule::in(['replacement', 'credit'])],
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'reason.required' => 'Say what is wrong with the items.',
            'resolution.required' => 'Choose whether the supplier replaces or credits the items.',
        ]);

        $errors = [];
        $total = 0;
        foreach ($data['items'] as $productId => $quantity) {
            $quantity = (int) $quantity;
            $line = $lines[$productId] ?? null;
            if ($quantity > 0 && (! $line || $quantity > $line->returnable)) {
                $errors["items.$productId"] = $line
                    ? "At most {$line->returnable} {$line->unit} of {$line->name} can go back (accepted, not yet returned, and in stock)."
                    : 'This product was not accepted on this delivery.';
            }
            $total += $quantity;
        }
        if ($total === 0) {
            $errors['items'] = 'Enter how many of at least one item go back.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $saved = $this->returns->create($delivery->id, $data['items'], $data['resolution'], $data['reason']);

        return redirect()->route('purchasing.returns.show', [$saved->id])
            ->with('success', "{$saved->number} recorded: {$total} ".str('item')->plural($total)." back to {$delivery->supplier}.");
    }

    public function show(int $return): View
    {
        return view('purchasing.returns.show', [
            'return' => $this->returns->find($return) ?? abort(404),
        ]);
    }

    /**
     * The supplier's replacement arrived: it goes into stock.
     */
    public function replaced(int $return): RedirectResponse
    {
        $found = $this->returns->find($return) ?? abort(404);

        if ($found->status !== SupplierReturnStatus::AwaitingReplacement) {
            return back()->with('error', "{$found->number} is not waiting for a replacement.");
        }

        $this->returns->markReplaced($found->id);

        return redirect()->route('purchasing.returns.show', [$found->id])
            ->with('success', "Replacement for {$found->number} received: {$found->quantity} ".str('item')->plural($found->quantity).' back in stock.');
    }
}
