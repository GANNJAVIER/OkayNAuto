{{--
    One supplier's cost for a product (SupplierCostService::priceComparison() offers),
    shared by Price Comparison and the Inventory product page.
    Needs $offer and $single (true when only one supplier sells the product);
    $indent pads the first cell (under a product row in Price Comparison).
--}}
@php($inactive = $offer->supplier_status === \App\Enums\SupplierStatus::Inactive)
<tr @class(['text-secondary' => $inactive])>
    <td @class(['ps-4' => $indent ?? false])>
        <a href="{{ route('suppliers.show', $offer->supplier_id) }}" @class(['text-body' => ! $inactive, 'text-secondary' => $inactive])>{{ $offer->supplier }}</a>
        @if ($inactive)<x-status-badge :status="$offer->supplier_status" class="ms-1" />@endif
    </td>
    <td><x-status-badge :status="$offer->payment_term" class="border" /></td>
    <td class="ona-num fw-semibold">@money($offer->cost)</td>
    <td class="ona-num">
        @if ($single)
            <span class="text-secondary">—</span>
        @elseif ($offer->is_lowest)
            <x-status-badge label="Lowest" variant="success" />
        @elseif ($offer->difference <= 0)
            <span class="small text-secondary">Cannot be ordered</span>
        @else
            <span class="text-danger">+@money($offer->difference)</span>
        @endif
    </td>
    <td class="small">
        @if ($offer->quoted_on)
            <span class="text-secondary">Quote, @date($offer->quoted_on)</span>
        @endif
        @if ($offer->last_purchased)
            <div>@date($offer->last_purchased)</div>
        @endif
    </td>
</tr>
