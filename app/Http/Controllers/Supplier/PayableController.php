<?php

namespace App\Http\Controllers\Supplier;

use App\Http\Controllers\Controller;
use App\Services\Supplier\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Supplier accounts payable and payment recording.
 */
class PayableController extends Controller
{
    public function index(SupplierService $suppliers): View
    {
        return view('suppliers.payables.index', ['payables' => $suppliers->payables()]);
    }

    public function pay(int $payable): RedirectResponse
    {
        return $this->pending('suppliers.payables.index');
    }
}
