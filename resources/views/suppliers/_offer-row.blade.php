{{--
    One supplier's cost for a product (SupplierCostService::costsByProduct() offers),
    on the Inventory product page. Needs $offer.
--}}
@php($inactive = $offer->supplier_status === \App\Enums\SupplierStatus::Inactive)
<tr @class(['text-secondary' => $inactive])>
    <td>
        <a href="{{ route('suppliers.show', $offer->supplier_id) }}" @class(['text-body' => ! $inactive, 'text-secondary' => $inactive])>{{ $offer->supplier }}</a>
        @if ($inactive)<x-status-badge :status="$offer->supplier_status" class="ms-1" />@endif
    </td>
    <td><x-status-badge :status="$offer->payment_term" class="border" /></td>
    <td class="ona-num fw-semibold">@if ($offer->cost === null)<span class="text-secondary fw-normal">No delivery yet</span>@else @money($offer->cost)@endif</td>
    <td class="small">
        @if ($offer->quoted_on)
            <span class="text-secondary">Quote, @date($offer->quoted_on)</span>
        @endif
        @if ($offer->last_purchased)
            <div>@date($offer->last_purchased)</div>
        @endif
    </td>
</tr>
