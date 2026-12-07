<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use App\Services\Billing\StatementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StatementController extends Controller
{
    public function __construct(private StatementService $statements) {}

    public function index(CustomerService $customers): View
    {
        return view('billing.statements.index', [
            'statements' => $this->statements->all(),
            'customers' => $customers->all(),
        ]);
    }

    /**
     * Generate a final (month-end) or as-of SOA.
     */
    public function store(): RedirectResponse
    {
        return $this->pending('billing.statements.index');
    }

    public function show(int $statement): View
    {
        return view('billing.statements.show', ['statement' => $this->statements->find($statement)]);
    }
}
