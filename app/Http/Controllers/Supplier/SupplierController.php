<?php

namespace App\Http\Controllers\Supplier;

use App\Enums\PaymentTerm;
use App\Http\Controllers\Controller;
use App\Services\Supplier\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function __construct(private SupplierService $suppliers) {}

    public function index(): View
    {
        return view('suppliers.index', [
            'suppliers' => $this->suppliers->all(),
            'comparison' => $this->suppliers->priceComparison(),
        ]);
    }

    public function create(): View
    {
        return view('suppliers.create', ['terms' => PaymentTerm::cases()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('suppliers.index');
    }

    public function show(int $supplier): View
    {
        return view('suppliers.show', ['supplier' => $this->suppliers->find($supplier)]);
    }

    public function edit(int $supplier): View
    {
        return view('suppliers.edit', [
            'supplier' => $this->suppliers->find($supplier),
            'terms' => PaymentTerm::cases(),
        ]);
    }

    public function update(int $supplier): RedirectResponse
    {
        return $this->pending('suppliers.show', [$supplier]);
    }
}
