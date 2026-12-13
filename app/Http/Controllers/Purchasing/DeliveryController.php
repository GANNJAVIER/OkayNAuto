<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\RejectReason;
use App\Http\Controllers\Controller;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Suppliers\SupplierService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Deliveries (purchase history) and receiving a delivery against an open
 * purchase order. Receiving saves the delivery, its stock and its invoice.
 */
class DeliveryController extends Controller
{
    public function __construct(private PurchaseService $purchasing) {}

    public function index(Request $request, SupplierService $suppliers): View
    {
        $filters = $request->only(['q', 'supplier', 'from', 'to', 'rejects']);
        $preview = $request->query('preview');
        $deliveries = $preview === 'empty' ? collect() : $this->purchasing->deliveries($filters);

        return view('purchasing.deliveries.index', [
            'deliveries' => $deliveries,
            'summary' => $this->purchasing->orderSummary(),
            'suppliers' => $suppliers->supplierOptions(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    /**
     * Receive a delivery. Without ?order=, pick one of the open orders first.
     */
    public function create(Request $request): View
    {
        $order = $request->filled('order') ? $this->purchasing->findOrder($request->integer('order')) : null;

        return view('purchasing.deliveries.create', [
            'number' => $this->purchasing->nextDeliveryNumber(),
            'order' => $order && $order->status->isOpen() ? $order : null,
            'notOpen' => $order && ! $order->status->isOpen() ? $order : null,
            'openOrders' => $this->purchasing->orders()->filter(fn ($o) => $o->status->isOpen())->values(),
        ]);
    }

    public function store(Request $request, SupplierService $suppliers): RedirectResponse
    {
        $order = $this->purchasing->findOrder($request->integer('order_id'));

        if (! $order || ! $order->status->isOpen()) {
            return redirect()->route('purchasing.deliveries.create')->with('error', 'Choose an order that is still waiting for delivery.');
        }

        $lines = $order->lines->keyBy('product_id');

        $data = $request->validate([
            'order_id' => ['required'],
            'date' => ['required', 'date', 'after_or_equal:'.$order->date, 'before_or_equal:today'],
            // An invoice number is unique per supplier (two suppliers may both use INV-0001).
            'invoice' => ['required', 'string', 'max:40', function ($attribute, $value, $fail) use ($suppliers, $order) {
                $used = $suppliers->payables(['supplier' => $order->supplier_id])->pluck('invoice')->map(fn ($i) => mb_strtolower($i));
                if ($used->contains(mb_strtolower(trim((string) $value)))) {
                    $fail('This invoice is already recorded in Accounts Payable.');
                }
            }],
            'invoice_total' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'adjustment_note' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array'],
            'lines.*.accepted' => ['nullable', 'integer', 'min:0'],
            'lines.*.rejected' => ['nullable', 'integer', 'min:0'],
            'lines.*.reject_reason' => ['nullable', Rule::enum(RejectReason::class)],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
        ], [
            'invoice.required' => "Enter the number on the supplier's invoice.",
            'invoice.not_in' => 'This invoice is already recorded in Accounts Payable.',
            'date.after_or_equal' => 'The delivery cannot be before the order date.',
            'date.before_or_equal' => 'The delivery date cannot be in the future.',
        ], [
            'invoice' => 'invoice number', 'invoice_total' => 'invoice total', 'lines.*.unit_cost' => 'unit cost',
        ]);

        $errors = [];
        $goods = 0.0;
        $accepted = $rejected = 0;

        foreach ($data['lines'] as $productId => $line) {
            if (! $lines->has($productId)) {
                $errors["lines.$productId.accepted"] = 'This product is not on the order.';

                continue;
            }
            $ok = (int) ($line['accepted'] ?? 0);
            $bad = (int) ($line['rejected'] ?? 0);
            $left = $lines[$productId]->outstanding;

            if ($ok + $bad > $left) {
                $errors["lines.$productId.accepted"] = "Only {$left} {$lines[$productId]->unit} still to come for {$lines[$productId]->name}.";
            }
            if ($bad > 0 && empty($line['reject_reason'])) {
                $errors["lines.$productId.reject_reason"] = 'Say why items were rejected.';
            }
            $goods += $ok * (float) $line['unit_cost'];
            $accepted += $ok;
            $rejected += $bad;
        }

        if ($accepted + $rejected === 0) {
            $errors['lines'] = 'Enter what arrived: at least one item accepted or rejected.';
        }
        if (abs($data['invoice_total'] - $goods) >= 0.01 && blank($data['adjustment_note'] ?? null)) {
            $errors['adjustment_note'] = 'The invoice differs from the accepted goods ('.Format::money($goods).'). Say why, for example a delivery charge or a discount.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $saved = $this->purchasing->receiveDelivery($order->id, $data);

        return redirect()->route('purchasing.orders.show', [$order->id])
            ->with('success', "{$saved->number} received: {$accepted} accepted".($rejected ? ", {$rejected} rejected" : '').'. Stock, costs and Accounts Payable are updated.');
    }

    public function show(int $delivery, SupplierReturnService $returns): View
    {
        $found = $this->purchasing->findDelivery($delivery) ?? abort(404);

        return view('purchasing.deliveries.show', [
            'delivery' => $found,
            'returns' => $returns->forDelivery($found->id),
            'canReturn' => $returns->returnableLines($found)->sum('returnable') > 0,
        ]);
    }
}
