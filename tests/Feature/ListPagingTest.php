<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Client request (Dec 2026): long lists are shown a page at a time (15 rows;
 * 25 on reports), never all at once. On a page with several lists, each keeps
 * its own page in the URL and its links go back to that list.
 */
class ListPagingTest extends TestCase
{
    public function test_a_customer_profile_pages_each_history_on_its_own(): void
    {
        // 30 more small cash payments: 32 in all for ABC Company.
        $this->asFixtures(fn () => DB::table('customer_payments')->insert(collect(range(1, 30))->map(fn ($i) => [
            'customer_id' => 1, 'paid_on' => '2026-06-01', 'amount' => 10, 'method' => 'cash',
            'received_by' => 4, 'recorded_at' => '2026-06-01 08:00:00', 'status' => 'posted',
        ])->all()));

        $this->withoutVite();
        $page1 = $this->get('/billing/customers/1')->assertOk()->assertSee('Showing 1–15 of 32 payments');
        $this->assertStringContainsString('payments=2#payments', html_entity_decode($page1->getContent()));

        // Page 3 of the payments; the other lists stay on their first page.
        $this->get('/billing/customers/1?payments=3')->assertOk()
            ->assertSee('Showing 31–32 of 32 payments')
            ->assertDontSee('Showing 31–32 of 32 paid');
    }

    public function test_lists_show_at_most_fifteen_rows(): void
    {
        $this->withoutVite();
        $html = $this->get('/inventory/categories')->assertOk()->getContent();
        preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $body);
        $this->assertSame(15, substr_count($body[1], '<tr'));
        $this->get('/inventory/categories?page=2')->assertOk()->assertSee('Showing 16–');
        // A page past the end shows the last page.
        $this->get('/inventory/categories?page=99')->assertOk()->assertSee('Showing 16–');
    }

    public function test_the_current_price_is_marked_on_the_first_page_only(): void
    {
        // 12 older price changes: 15 in all, 10 a page.
        $this->asFixtures(fn () => DB::table('product_prices')->insert(collect(range(1, 12))->map(fn ($i) => [
            'product_id' => 1, 'at' => "2026-01-{$i} 08:00:00", 'change' => 'Cost changed', 'cost' => 200, 'markup' => 20, 'price' => 240, 'user_id' => 1,
        ])->all()));

        $this->withoutVite();
        $this->get('/inventory/products/1')->assertOk()->assertSee('Showing 1–10 of 15 price changes')->assertSee('>Current<', false);
        $this->get('/inventory/products/1?prices=2')->assertOk()->assertSee('Showing 11–15 of 15 price changes')->assertDontSee('>Current<', false);
    }
}
