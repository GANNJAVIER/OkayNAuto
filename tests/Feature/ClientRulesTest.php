<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentTerm;
use App\Enums\PermissionLevel;
use App\Services\Admin\RoleService;
use App\Services\Suppliers\SupplierService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Rules from the client interview (Dec 2, 2026) and FEATURES (business rules
 * BR-01 to BR-20) that a screen could quietly break.
 */
class ClientRulesTest extends TestCase
{
    private function sale(array $overrides): array
    {
        // 999 of product 4 (over ₱1.3 million): far beyond any old "credit limit".
        return $overrides + ['items' => [['product_id' => 4, 'quantity' => 999]], 'discount' => 0];
    }

    public function test_trusted_customers_have_no_credit_limit_and_walk_ins_pay_in_full(): void
    {
        // BR-08: a trusted customer not on hold can owe any amount.
        $this->post('/sales', $this->sale(['payment_type' => 'credit', 'customer_id' => 1]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('sales.show', 168));

        // BR-15: an overdue customer (Rizal Trucking) is on hold until the owner allows an exception.
        $this->post('/sales', $this->sale(['payment_type' => 'credit', 'customer_id' => 2]))
            ->assertSessionHasErrors(['customer_id' => 'Rizal Trucking is on credit hold (₱22,350.00 overdue). Take cash, or ask the owner to allow one credit sale.']);

        // BR-07: credit only for a trusted customer; a walk-in pays the full total now.
        $this->post('/sales', $this->sale(['payment_type' => 'credit']))->assertSessionHasErrors('customer_id');
        $this->post('/sales', $this->sale(['payment_type' => 'cash', 'tendered' => 100]))->assertSessionHasErrors('tendered');
        $this->assertStringStartsWith('The amount received is less than the total of ₱', session('errors')->first('tendered'));

        // Nowhere asks for or shows a credit limit.
        foreach (['/billing/customers', '/billing/customers/1', '/billing/customers/create', '/sales/create', '/admin/settings', '/reports/receivables'] as $uri) {
            $this->withoutVite()->get($uri)->assertOk()->assertDontSee('Credit limit')->assertDontSee('Available credit');
        }
        $this->assertNull(config('okaynauto.default_credit_limit'));
    }

    public function test_only_the_owner_corrects_an_issued_statement(): void
    {
        $permissions = app(RoleService::class)->permissions()->keyBy('key');

        // BR-14: locked to the owner, so the owner cannot hand it to another role.
        $this->assertTrue($permissions['billing_correct']->locked);
        $this->assertSame(PermissionLevel::None, $permissions['billing_correct']->levels->inventory_billing);
        // Payment corrections: owner or senior staff, so the owner can allow it.
        $this->assertFalse($permissions['billing_payment_correct']->locked);

        $this->withoutVite()->get('/billing/statements/1?type=final&month=2026-11')->assertOk()
            ->assertSee('Owner only')
            ->assertSee(route('billing.statements.correct', 1), false)
            ->assertSeeInOrder(['Issued', 'Dec 01, 2026', 'Period'])
            ->assertSee('How to pay:')
            ->assertSee('Cash or Check');

        // An as-of statement is a balance check, not an issued bill: nothing to correct.
        $this->withoutVite()->get('/billing/statements/1?type=as_of')->assertOk()
            ->assertDontSee(route('billing.statements.correct', 1), false)
            ->assertSee('Issued');

        $this->post('/billing/statements/1/corrections', ['month' => '2026-11'])
            ->assertSessionHasErrors(['correction', 'reason']);
        $this->post('/billing/statements/1/corrections', ['month' => '2020-01', 'correction' => 'x', 'reason' => 'y'])
            ->assertSessionHasErrors('month');
        $this->post('/billing/statements/1/corrections', ['month' => '2026-11', 'correction' => 'SR-0142 charged twice', 'reason' => 'Duplicate receipt'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('billing.statements.show', ['customer' => 1, 'type' => 'final', 'month' => '2026-11']))
            ->assertSessionHas('success', "Correction to ABC Company's November 2026 statement recorded.");
    }

    public function test_customer_payments_can_be_corrected_voided_and_advances_refunded(): void
    {
        $this->withoutVite()->get('/billing/payments/52')->assertOk()
            ->assertSee(route('billing.payments.void', 52), false)
            ->assertSee('id="correct-payment"', false);

        $this->post('/billing/payments/48/void', [])->assertSessionHasErrors('reason');
        $this->post('/billing/payments/48/void', ['reason' => 'Recorded twice'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment OR-0048 voided.');

        $this->put('/billing/payments/40', ['amount' => 0, 'method' => 'check'])
            ->assertSessionHasErrors(['amount', 'reference_no', 'reason']);
        $this->put('/billing/payments/40', ['amount' => 5000, 'method' => 'cash', 'reason' => 'Amount typed wrong'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment OR-0040 corrected to ₱5,000.00.');

        // "Excess payments may be credited or refunded": Santos Auto Repair paid ₱2,000.00 ahead.
        $this->withoutVite()->get('/billing/customers/4')->assertOk()->assertSee('Refund the advance');
        $this->withoutVite()->get('/billing/customers/1')->assertOk()->assertDontSee('Refund the advance');

        $this->post('/billing/customers/4/refunds', ['amount' => 2500, 'method' => 'cash', 'reason' => 'Asked for it back'])
            ->assertSessionHasErrors(['amount' => 'The refund cannot be more than the advance of ₱2,000.00.']);
        $this->post('/billing/customers/4/refunds', ['amount' => 2000, 'method' => 'cash', 'reason' => 'Asked for it back'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Refund of ₱2,000.00 to Santos Auto Repair recorded.');
        $this->from('/billing/customers/1')->post('/billing/customers/1/refunds', ['amount' => 10, 'method' => 'cash', 'reason' => 'x'])
            ->assertSessionHas('error', 'ABC Company has no advance to refund.');
    }

    public function test_suppliers_are_paid_by_check_or_cash_after_their_set_days(): void
    {
        // Each supplier has 30, 60, 90 or 120 days; there is no paying on delivery.
        $this->assertSame(['net30' => '30 days', 'net60' => '60 days', 'net90' => '90 days', 'net120' => '120 days'], PaymentTerm::options());
        $this->put('/suppliers/1', ['name' => 'Northstar', 'payment_term' => 'immediate', 'phone' => '0917'])
            ->assertSessionHasErrors('payment_term');
        $this->withoutVite()->get('/suppliers/create')->assertOk()->assertDontSee('Immediate')->assertDontSee('upon delivery');
        $this->withoutVite()->get('/purchasing/deliveries/create?order=62')->assertOk()->assertDontSee('Paid in full on delivery');

        // Buying from a supplier sets the due date from its days, counted from the delivery.
        $suppliers = app(SupplierService::class);
        $terms = $suppliers->suppliers()->pluck('payment_term', 'name');
        foreach ($suppliers->payables() as $payable) {
            $this->assertSame($terms[$payable->supplier], $payable->payment_term);
            $this->assertSame(Carbon::parse($payable->invoice_date)->addDays($payable->payment_term->days())->toDateString(), $payable->due_date);
        }

        // FJP pays a supplier by check only, handed to the agent; never cash, never a transfer.
        $this->assertSame([PaymentMethod::Check], PaymentMethod::forSuppliers());
        $this->withoutVite()->get('/suppliers/payables/1')->assertOk()
            ->assertSee('<input type="hidden" name="method" value="check">', false)
            ->assertDontSee('Bank transfer');
        $this->post('/suppliers/payables/1/payments', ['amount' => 100, 'paid_on' => '2026-12-07', 'method' => 'cash'])
            ->assertSessionHasErrors(['method' => 'Suppliers are paid by check only.', 'reference' => 'Enter the check number.']);
        $this->post('/suppliers/payables/1/payments', ['amount' => 100, 'paid_on' => '2026-12-07', 'method' => 'bank_transfer', 'reference' => 'BDO 1'])
            ->assertSessionHasErrors('method');
        $this->post('/suppliers/payables/1/payments', ['amount' => 100, 'paid_on' => '2026-12-07', 'method' => 'check', 'reference' => 'MBTC 0045900'])
            ->assertSessionHasNoErrors();
        $this->assertSame([], $suppliers->payables()->flatMap->payments->reject(fn ($p) => $p->method === PaymentMethod::Check)->all());
    }

    public function test_walk_ins_pay_cash_and_trusted_customers_pay_cash_or_check(): void
    {
        // The store takes only cash and checks: there is no bank transfer anywhere.
        $this->assertSame(['cash', 'check'], array_column(PaymentMethod::cases(), 'value'));

        // A walk-in (no customer) pays the sale in cash; only a trusted customer can buy on credit.
        $this->post('/sales', $this->sale(['payment_type' => 'credit', 'customer_id' => null]))->assertSessionHasErrors('customer_id');

        // A trusted customer pays the balance, or pays ahead, by cash or check (a check needs its number).
        $this->withoutVite()->get('/billing/payments/create')->assertOk()->assertDontSee('Bank transfer')->assertDontSee('transfer');
        $payment = ['customer_id' => 1, 'date' => '2026-12-07', 'amount' => 500];
        $this->post('/billing/payments', $payment + ['method' => 'bank_transfer', 'reference_no' => 'BDO 1'])->assertSessionHasErrors('method');
        $this->post('/billing/payments', $payment + ['method' => 'check'])->assertSessionHasErrors(['reference_no' => 'Enter the check number: it is required for a check.']);
        $this->post('/billing/payments', $payment + ['method' => 'cash', 'reference_no' => 'BPI 0041900'])->assertSessionHasErrors(['reference_no' => 'A cash payment has no check number. Clear it, or choose Check.']);
        $this->post('/billing/payments', $payment + ['method' => 'check', 'reference_no' => 'BPI 0041900'])->assertSessionHasNoErrors();
        $this->post('/billing/payments', $payment + ['method' => 'cash'])->assertSessionHasNoErrors();
    }
}
