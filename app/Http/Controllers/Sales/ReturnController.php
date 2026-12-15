<?php

namespace App\Http\Controllers\Sales;

use App\Enums\ItemCondition;
use App\Enums\PaymentType;
use App\Enums\ReturnResolution;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Returns and exchanges, always against a receipt.
 */
class ReturnController extends Controller
{
    public function __construct(private ReturnService $returns, private SaleService $sales) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'resolution', 'from', 'to']);
        $preview = $request->query('preview');

        return view('sales.returns.index', [
            'returns' => Pages::of($preview === 'empty' ? collect() : $this->returns->list($filters)),
            'summary' => $this->returns->summary(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    /**
     * Step 1: find the receipt (?receipt=SR-0159). Step 2: pick what comes back.
     */
    public function create(Request $request): View
    {
        $receipt = trim((string) $request->query('receipt'));
        $sale = $receipt !== '' ? $this->sales->findByNumber($receipt) : null;

        return view('sales.returns.create', [
            'receipt' => $receipt,
            'sale' => $sale,
            'lines' => $sale ? $this->returns->returnableLines($sale) : collect(),
            'withinPeriod' => $sale ? $this->returns->withinPeriod($sale) : true,
            'number' => $this->returns->nextNumber(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sale = $this->sales->find($request->integer('sale_id')) ?? abort(404, 'Sale not found.');

        if ($sale->status === SaleStatus::Cancelled) {
            return back()->with('error', "{$sale->number} was cancelled. Nothing can be returned.");
        }

        $lines = $this->returns->returnableLines($sale)->keyBy('product_id');
        $rules = [
            'reason' => ['required', 'string', 'max:255'],
            'owner_approved' => [$this->returns->withinPeriod($sale) ? 'nullable' : 'accepted'],
        ];
        foreach ($lines as $id => $line) {
            $rules["items.{$id}.quantity"] = ['nullable', 'integer', 'min:0', 'max:'.$line->returnable];
            $rules["items.{$id}.condition"] = ["required_unless:items.{$id}.quantity,0,null", 'nullable', Rule::enum(ItemCondition::class)];
            $rules["items.{$id}.resolution"] = ["required_unless:items.{$id}.quantity,0,null", 'nullable', Rule::enum(ReturnResolution::class)];
        }

        $data = $request->validate($rules, [
            'items.*.quantity.max' => 'Only :max can be returned from this line.',
            'owner_approved.accepted' => 'This receipt is past the '.config('okaynauto.return_days').'-day return period. The owner must approve the return.',
        ], ['reason' => 'reason for the return', 'items.*.condition' => 'condition', 'items.*.resolution' => 'refund or exchange']);

        $picked = collect($data['items'] ?? [])->filter(fn ($item) => (int) ($item['quantity'] ?? 0) > 0);
        if ($picked->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Enter how many of each item the customer is returning.']);
        }

        foreach ($picked as $id => $item) {
            $line = $lines[$id];
            if ($item['resolution'] === ReturnResolution::Exchange->value && $item['quantity'] > $line->stock) {
                throw ValidationException::withMessages(["items.{$id}.quantity" => "Only {$line->stock} {$line->name} in stock to exchange. Refund the rest."]);
            }
        }

        $return = $this->returns->create($sale->id, $picked->all(), $data['reason'], $request->boolean('owner_approved'));
        $refund = $return->refund_total;

        return redirect()->route('sales.returns.show', $return->id)->with('success', "Return {$return->number} recorded for {$sale->number}."
            .($refund > 0 ? ' Refund '.Format::money($refund).($return->payment_type === PaymentType::Credit ? " (credited to {$sale->customer}'s account)." : ' in cash.') : '')
            .($return->exchanged ? " {$return->exchanged} ".($return->exchanged === 1 ? 'item' : 'items').' exchanged from stock.' : ''));
    }

    public function show(int $return): View
    {
        $record = $this->returns->find($return) ?? abort(404, 'Return not found.');

        return view('sales.returns.show', [
            'return' => $record,
            'sale' => $this->sales->find($record->sale_id),
        ]);
    }
}
