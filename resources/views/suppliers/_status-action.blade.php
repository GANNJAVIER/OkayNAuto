{{-- Deactivate / reactivate button that opens the confirmation dialog. Needs $supplier and $class. --}}
@if ($supplier->status === \App\Enums\SupplierStatus::Active)
    <button type="button" class="{{ $class }} text-danger"
        data-confirm-action="{{ route('suppliers.status', $supplier->id) }}" data-confirm-method="PATCH"
        data-confirm-title="Deactivate supplier?"
        data-confirm-message="{{ $supplier->name }} will no longer appear when creating purchase orders. Its products, invoices and payment history are kept{{ $supplier->balance > 0 ? ', and its unpaid balance of '.\App\Support\Format::money($supplier->balance).' still has to be paid' : '' }}."
        data-confirm-button="Deactivate" data-confirm-variant="danger">
        <i class="bi bi-slash-circle me-2"></i>Deactivate
    </button>
@else
    <button type="button" class="{{ $class }}"
        data-confirm-action="{{ route('suppliers.status', $supplier->id) }}" data-confirm-method="PATCH"
        data-confirm-title="Reactivate supplier?"
        data-confirm-message="{{ $supplier->name }} will be available again for new purchase orders."
        data-confirm-button="Reactivate" data-confirm-variant="success">
        <i class="bi bi-arrow-counterclockwise me-2"></i>Reactivate
    </button>
@endif
