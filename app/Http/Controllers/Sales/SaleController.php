<?php

namespace App\Http\Controllers\Sales;

use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use App\Support\Format;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sales: history, the new sale (point of sale) screen, receipts and the
 * release of pending items. Write actions validate, then answer with
 * pending() until the backend phase.
 */
class SaleController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'type', 'status', 'from', 'to']);
        $preview = $request->query('preview');

        $sales = $preview === 'empty' ? collect() : $this->sales->list($filters);

        return view('sales.index', [
            'sales' => Pages::of($sales),
            'allSales' => $sales, // the totals row counts every page
            'summary' => $this->sales->summary(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    public function create(): View
    {
        return view('sales.create', [
            'number' => $this->sales->nextNumber(),
            'products' => $this->sales->catalog(),
            'customers' => $this->sales->creditCustomers(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $catalog = $this->sales->catalog()->keyBy('id');
        $customers = $this->sales->creditCustomers()->keyBy('id');

        $data = $request->validate([
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
            'customer_id' => ['nullable', 'required_if:payment_type,credit', Rule::in($customers->keys())],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', Rule::in($catalog->keys())],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:120'],
            'tendered' => ['nullable', 'required_if:payment_type,cash', 'numeric', 'min:0'],
        ], [
            'customer_id.required_if' => 'Choose the trusted customer this credit sale is charged to.',
            'items.required' => 'Add at least one product to the sale.',
            'tendered.required_if' => 'Enter the amount the customer handed over.',
        ], ['customer_id' => 'customer', 'tendered' => 'amount received']);

        $subtotal = collect($data['items'])->sum(fn ($item) => $catalog[$item['product_id']]->price * $item['quantity']);
        $discount = (float) ($data['discount'] ?? 0);
        $total = round($subtotal - $discount, 2);

        if ($discount > 0 && $request->user()->cannot('sales_discount')) {
            throw ValidationException::withMessages(['discount' => 'Your role cannot give discounts. Ask the owner.']);
        }
        if ($discount > 0 && empty($data['discount_reason'])) {
            throw ValidationException::withMessages(['discount_reason' => 'Give a reason for the discount. The owner approves it.']);
        }
        if ($discount >= $subtotal) {
            throw ValidationException::withMessages(['discount' => 'The discount must be less than the subtotal of '.Format::money($subtotal).'.']);
        }

        // Trusted customers may owe any amount (no credit limit, client decision);
        // only an overdue balance stops credit, until the owner allows an exception.
        // Everyone else, including walk-in customers, pays the full total now.
        if ($data['payment_type'] === PaymentType::Credit->value) {
            $customer = $customers[$data['customer_id']];
            if ($customer->credit_hold) {
                throw ValidationException::withMessages(['customer_id' => "{$customer->name} is on credit hold (".Format::money($customer->overdue).' overdue). Take cash, or ask the owner to allow one credit sale.']);
            }
        } elseif ((float) $data['tendered'] < $total) {
            throw ValidationException::withMessages(['tendered' => 'The amount received is less than the total of '.Format::money($total).'.']);
        }

        $pending = collect($data['items'])->sum(fn ($item) => max($item['quantity'] - max($catalog[$item['product_id']]->stock, 0), 0));

        return $this->pending('sales.index')->with('success', 'Sale '.$this->sales->nextNumber().' of '.Format::money($total).' recorded.'
            .($pending ? " {$pending} ".($pending === 1 ? 'item is' : 'items are').' pending until stock arrives.' : ''));
    }

    public function show(int $sale, ReturnService $returns): View
    {
        $record = $this->sales->find($sale) ?? abort(404, 'Sale not found.');

        return view('sales.show', [
            'sale' => $record,
            'returns' => $returns->forSale($record->id),
            'canReturn' => $record->status !== SaleStatus::Cancelled && $returns->returnableLines($record)->sum('returnable') > 0,
        ]);
    }

    /**
     * Hand over pending items now that stock has arrived.
     */
    public function release(Request $request, int $sale): RedirectResponse
    {
        $record = $this->sales->find($sale) ?? abort(404, 'Sale not found.');

        if ($record->status !== SaleStatus::PartiallyReleased) {
            return back()->with('error', "{$record->number} has no pending items.");
        }

        $rules = [];
        foreach ($record->items->where('pending', '>', 0) as $line) {
            $rules["release.{$line->product_id}"] = ['nullable', 'integer', 'min:0', 'max:'.$line->releasable];
        }
        $data = $request->validate($rules, ['release.*.max' => 'Only :max can be released: that is what is pending and in stock.'], ['release.*' => 'quantity']);
        $count = array_sum(array_map('intval', $data['release'] ?? []));

        if ($count === 0) {
            throw ValidationException::withMessages(['release' => 'Enter how many items the customer is taking now.']);
        }

        return $this->pending('sales.show', [$record->id])
            ->with('success', "{$count} pending ".($count === 1 ? 'item' : 'items')." released for {$record->number}.");
    }
}
