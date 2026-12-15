<?php

namespace Tests\Feature\Billing;

use App\Enums\AuditEvent;
use App\Enums\BalanceStatus;
use App\Services\Billing\CustomerService;
use App\Services\Billing\Ledger;
use App\Services\Billing\StatementService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Backend phase 4: customer payments, corrections, voids, advance refunds and
 * statement corrections are saved in PostgreSQL. Each form: it saves, it
 * refuses bad input, the wrong role is refused, and the audit entry is written.
 *
 * Seeded: Rizal Trucking owes SR-0071, SR-0098 and SR-0118 (₱22,350.00, all
 * overdue); ABC Company's OR-0048 (₱4,000.00) paid part of SR-0121; Santos
 * Auto Repair's OR-0052 (₱5,000.00) paid SR-0110 and left a ₱2,000.00 advance.
 * The owner records payments; maricel (cashier) corrects and voids them and
 * refunds advances; ana.reyes (inventory) has no access to customers and
 * billing (client decision, Dec 2026); only the owner corrects a statement.
 */
class BillingSavingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function audit(string $action, string $reference): object
    {
        $row = DB::table('audit_logs')->where('action', $action)->where('reference', $reference)->orderByDesc('id')->first();
        $this->assertNotNull($row, "No audit entry \"$action\" for $reference.");

        return $row;
    }

    private function customer(int $id): object
    {
        return app(CustomerService::class)->find($id);
    }

    private function receipt(string $reference): object
    {
        return app(Ledger::class)->receipts()->firstWhere('reference', $reference);
    }

    public function test_a_payment_clears_the_oldest_receipt_first(): void
    {
        $this->actingAs($this->user('owner'));
        $before = $this->customer(2)->balance;

        $this->post('/billing/payments', ['customer_id' => 2, 'date' => today()->toDateString(), 'amount' => 2000, 'method' => 'check', 'reference_no' => 'MBTC 0099', 'notes' => 'Part of the backlog'])
            ->assertSessionHasNoErrors()->assertRedirect(route('billing.payments.show', 53))
            ->assertSessionHas('success', 'OR-0053: payment of ₱2,000.00 from Rizal Trucking recorded. Applied to SR-0071, SR-0098.');

        $this->assertDatabaseHas('customer_payments', ['id' => 53, 'customer_id' => 2, 'amount' => 2000, 'method' => 'check', 'reference_no' => 'MBTC 0099', 'received_by' => 1, 'status' => 'posted']);
        // SR-0071 (₱1,650.00, the oldest open) is paid in full; the ₱350.00 left goes to SR-0098.
        $this->assertSame(BalanceStatus::Paid, $this->receipt('SR-0071')->status);
        $this->assertSame(350.0, $this->receipt('SR-0098')->paid);
        $this->assertSame($before - 2000, $this->customer(2)->balance);

        $audit = $this->audit('Recorded customer payment', 'OR-0053');
        $this->assertSame(AuditEvent::Created->value, $audit->event);
        $this->assertSame('₱2,000.00 check (MBTC 0099) from Rizal Trucking.', $audit->description);
        $this->assertSame('Part of the backlog', $audit->reason);

        $this->get('/billing/payments/53')->assertOk()->assertSeeInOrder(['Payment OR-0053', 'SR-0071', '₱1,650.00', 'SR-0098', '₱350.00']);
        $this->get('/billing/payments')->assertSee('OR-0053');
        $this->get('/billing/customers/2')->assertSee('OR-0053');
        $this->get('/billing/payments/create')->assertOk();
    }

    public function test_payment_form_refuses_bad_input_and_roles_without_billing(): void
    {
        $payment = ['customer_id' => 2, 'date' => today()->toDateString(), 'amount' => 100, 'method' => 'cash'];
        $this->post('/billing/payments', ['date' => today()->addDay()->toDateString()] + $payment)->assertSessionHasErrors('date');
        $this->post('/billing/payments', ['method' => 'check'] + $payment)->assertSessionHasErrors('reference_no');
        $this->post('/billing/payments', ['amount' => -5] + $payment)->assertSessionHasErrors('amount');
        $this->post('/billing/payments', ['customer_id' => 999] + $payment)->assertSessionHasErrors('customer_id');
        $this->assertDatabaseMissing('customer_payments', ['id' => 53]);

        $this->actingAs($this->user('maricel'));
        $this->post('/billing/payments', $payment)->assertForbidden();
        $this->get('/billing/payments/create')->assertForbidden();
        $this->assertDatabaseMissing('customer_payments', ['id' => 53]);
        $this->assertDatabaseHas('customer_payments', ['id' => 48, 'status' => 'posted', 'amount' => 4000]);
    }

    public function test_the_cashier_corrects_a_payment_without_the_owners_approval(): void
    {
        // Client decision: only sale cancellations wait for the owner.
        $this->actingAs($this->user('maricel'));
        $this->withoutVite()->get('/billing/payments/48')->assertOk()
            ->assertSee(route('billing.payments.update', 48), false)->assertDontSee('name="owner_approved"', false);
        $this->withoutVite()->get('/billing/customers/1')->assertOk()
            ->assertDontSee(route('billing.payments.create', ['customer' => 1]), false)->assertDontSee(route('billing.customers.edit', 1), false);

        $this->put('/billing/payments/48', ['amount' => 3500, 'method' => 'cash', 'reason' => 'Miscounted at the counter'])
            ->assertSessionHasNoErrors()->assertRedirect(route('billing.payments.show', 48));
        $this->assertDatabaseHas('customer_payments', ['id' => 48, 'amount' => 3500]);
        $this->assertDatabaseHas('customer_payment_corrections', ['customer_payment_id' => 48, 'old_amount' => 4000, 'new_amount' => 3500, 'corrected_by' => 2]);
    }

    public function test_november_statements_match_the_sales_and_payments_entered(): void
    {
        // A payment for November that is entered late still goes on November's statement.
        $this->post('/billing/payments', ['customer_id' => 1, 'date' => '2026-11-25', 'amount' => 1000, 'method' => 'cash'])->assertSessionHasNoErrors();

        $statements = app(StatementService::class);
        $period = $statements->period(StatementService::FINAL, '2026-11', null);
        foreach (DB::table('customers')->pluck('id') as $customerId) {
            $sales = DB::table('sales')->where('customer_id', $customerId)->where('payment_type', 'credit')
                ->where(fn ($q) => $q->whereNull('cancel_approved')->orWhere('cancel_approved', false))
                ->whereBetween('sold_at', ['2026-11-01', '2026-11-30 23:59:59'])->pluck('id');
            $charges = round((float) DB::table('sale_items')->whereIn('sale_id', $sales)->sum(DB::raw('quantity * unit_price'))
                - (float) DB::table('sales')->whereIn('id', $sales)->sum('discount'), 2);
            $paid = (float) DB::table('customer_payments')->where('customer_id', $customerId)->where('status', 'posted')
                ->whereBetween('paid_on', ['2026-11-01', '2026-11-30'])->sum('amount');

            $statement = $statements->forCustomer($customerId, $period);
            $november = $statement->lines->filter(fn ($l) => $l->date >= '2026-11-01');
            $this->assertEqualsWithDelta($charges, $november->sum('charge'), 0.001, "Customer $customerId: November charges");
            $this->assertEqualsWithDelta($paid, $november->sum('payment'), 0.001, "Customer $customerId: November payments");
            $this->assertEqualsWithDelta($statement->previous_balance + $statement->charges - $statement->payments, $statement->ending_balance, 0.001);
        }

        // ABC Company: SR-0121 and SR-0130 charged, OR-0040 and the new OR-0053 paid.
        $this->get('/billing/statements/1?type=final&month=2026-11')->assertOk()
            ->assertSeeInOrder(['SR-0121', 'SR-0130'])->assertSee('OR-0040')->assertSee('OR-0053');
    }

    public function test_an_advance_pays_the_next_credit_sale(): void
    {
        $this->assertSame(2000.0, $this->customer(4)->advance);

        $this->actingAs($this->user('maricel'));
        $this->post('/sales', ['payment_type' => 'credit', 'customer_id' => 4, 'items' => [['product_id' => 1, 'quantity' => 2]]])->assertSessionHasNoErrors();

        $santos = $this->customer(4);
        $this->assertEquals(0, $santos->balance);
        $this->assertSame(1400.0, $santos->advance);
        $this->assertSame(BalanceStatus::Paid, $this->receipt('SR-0168')->status);
        $this->assertSame(['SR-0110', 'SR-0168'], app(Ledger::class)->payments()->firstWhere('id', 52)->allocations->pluck('reference')->all());
    }

    public function test_a_voided_payment_stays_listed_and_its_receipts_are_unpaid_again(): void
    {
        $this->actingAs($this->user('maricel'));
        $before = $this->customer(1)->balance;

        // Payment corrections need no owner approval (client decision).
        $this->post('/billing/payments/48/void', ['reason' => 'Check bounced'])
            ->assertRedirect(route('billing.payments.show', 48))->assertSessionHas('success', 'Payment OR-0048 voided.');

        $this->assertDatabaseHas('customer_payments', ['id' => 48, 'status' => 'voided', 'voided_by' => 2, 'void_reason' => 'Check bounced']);
        $this->assertSame($before + 4000, $this->customer(1)->balance);
        $this->assertSame(0.0, $this->receipt('SR-0121')->paid); // OR-0048 was all it had
        $audit = $this->audit('Voided customer payment', 'OR-0048');
        $this->assertSame(AuditEvent::Voided->value, $audit->event);
        $this->assertSame('Check bounced', $audit->reason);
        $this->assertEquals(['field' => 'Status', 'old' => 'Posted', 'new' => 'Voided'], json_decode($audit->changes, true)[0]);

        $this->get('/billing/payments/48')->assertOk()->assertSee('Voided')->assertSee('Check bounced')->assertDontSee('id="correct-payment"', false);
        $this->get('/billing/payments')->assertSeeInOrder(['OR-0048', 'Voided']);

        // Voided is final.
        $this->post('/billing/payments/48/void', ['reason' => 'Again', 'owner_approved' => '1'])->assertSessionHasErrors('reason');
        $this->put('/billing/payments/48', ['amount' => 1, 'method' => 'cash', 'reason' => 'x', 'owner_approved' => '1'])->assertSessionHasErrors('reason');
    }

    public function test_a_corrected_payment_keeps_what_it_said_before(): void
    {
        $before = $this->customer(1)->balance;

        $this->put('/billing/payments/40', ['amount' => 5200, 'method' => 'check', 'reference_no' => 'BPI 0041823', 'reason' => 'x'])
            ->assertSessionHasErrors(['amount' => 'Nothing was changed: enter what the payment should say.']);
        $this->put('/billing/payments/40', ['amount' => 5000, 'method' => 'check', 'reference_no' => 'BPI 0041823', 'reason' => 'Check is for ₱5,000'])
            ->assertRedirect(route('billing.payments.show', 40))->assertSessionHas('success', 'Payment OR-0040 corrected to ₱5,000.00.');

        $this->assertDatabaseHas('customer_payments', ['id' => 40, 'amount' => 5000]);
        $this->assertDatabaseHas('customer_payment_corrections', ['customer_payment_id' => 40, 'old_amount' => 5200, 'new_amount' => 5000, 'reason' => 'Check is for ₱5,000', 'corrected_by' => 1]);
        $this->assertSame($before + 200, $this->customer(1)->balance);
        $audit = $this->audit('Corrected customer payment', 'OR-0040');
        $this->assertEquals([['field' => 'Amount', 'old' => '₱5,200.00', 'new' => '₱5,000.00']], json_decode($audit->changes, true));
        $this->get('/billing/payments/40')->assertOk()->assertSeeInOrder(['Corrections', '₱5,200.00', '₱5,000.00', 'Check is for ₱5,000']);
    }

    public function test_advance_refunds_save_and_cannot_be_taken_back_by_a_void(): void
    {
        $this->post('/billing/customers/4/refunds', ['amount' => 500, 'method' => 'check', 'reason' => 'Asked for part of it'])
            ->assertSessionHasErrors('reference_no');
        $this->post('/billing/customers/4/refunds', ['amount' => 500, 'method' => 'cash', 'reason' => 'Asked for part of it'])
            ->assertRedirect(route('billing.customers.show', 4))->assertSessionHas('success', 'Refund of ₱500.00 to Santos Auto Repair recorded.');

        $this->assertDatabaseHas('customer_refunds', ['customer_id' => 4, 'amount' => 500, 'method' => 'cash', 'refunded_by' => 1]);
        $this->assertSame(1500.0, $this->customer(4)->advance);
        $audit = $this->audit('Refunded advance', 'Santos Auto Repair');
        $this->assertEquals([['field' => 'Advance', 'old' => '₱2,000.00', 'new' => '₱1,500.00']], json_decode($audit->changes, true));
        $this->get('/billing/payments/52')->assertSee('₱500.00 of its advance refunded');

        // The payment that gave the advance can no longer be cut below what was refunded.
        $this->put('/billing/payments/52', ['amount' => 3200, 'method' => 'cash', 'reason' => 'Typo'])->assertSessionHasErrors('amount');
        $this->post('/billing/payments/52/void', ['reason' => 'Mistake'])->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('customer_payments', ['id' => 52, 'status' => 'posted', 'amount' => 5000]);
        $this->assertDatabaseMissing('customer_payment_corrections', ['customer_payment_id' => 52]);

        // The cashier refunds without the owner's approval (client decision).
        $this->signOut()->flushSession();
        $this->actingAs($this->user('maricel'));
        $this->post('/billing/customers/4/refunds', ['amount' => 100, 'method' => 'cash', 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame(1400.0, $this->customer(4)->advance);
    }

    public function test_only_the_owner_corrects_an_issued_statement(): void
    {
        foreach (['ana.reyes', 'maricel'] as $user) {
            $this->actingAs($this->user($user));
            $this->post('/billing/statements/1/corrections', ['month' => '2026-11', 'correction' => 'x', 'reason' => 'y'])->assertForbidden();
        }
        $this->assertSame(0, DB::table('statement_corrections')->count());

        $this->actingAs($this->user('owner'));
        $this->post('/billing/statements/1/corrections', ['month' => '2026-11', 'correction' => 'SR-0130 is listed twice; it counts once.', 'reason' => 'Printing error'])
            ->assertRedirect(route('billing.statements.show', ['customer' => 1, 'type' => 'final', 'month' => '2026-11']));

        $this->assertDatabaseHas('statement_corrections', ['customer_id' => 1, 'month' => '2026-11', 'statement_number' => 'SOA-001-20261130', 'corrected_by' => 1]);
        $audit = $this->audit('Corrected statement of account', 'SOA-001-20261130');
        $this->assertSame(AuditEvent::Updated->value, $audit->event);
        $this->assertSame('Printing error', $audit->reason);
        $this->get('/billing/statements/1?type=final&month=2026-11')->assertOk()
            ->assertSeeInOrder(['Corrections to this statement', 'SR-0130 is listed twice; it counts once.', 'Printing error']);
        // Only on that month's statement.
        $this->get('/billing/statements/1?type=final&month=2026-10')->assertDontSee('Corrections to this statement');
    }
}
