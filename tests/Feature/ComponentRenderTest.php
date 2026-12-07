<?php

namespace Tests\Feature;

use App\Enums\BalanceStatus;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Each reusable Blade component renders with its documented usage.
 */
class ComponentRenderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Form components read $errors, which normally comes from the web middleware.
        view()->share('errors', new ViewErrorBag);
    }

    public function test_page_header(): void
    {
        $this->blade('<x-page-header title="Products" subtitle="All items" :breadcrumbs="[\'Inventory\' => \'/inventory\', \'Products\' => null]"><a href="#">Add</a></x-page-header>')
            ->assertSee('Products')
            ->assertSee('All items')
            ->assertSee('href="/inventory"', false)
            ->assertSee('Add');
    }

    public function test_card_with_actions_and_footer(): void
    {
        $this->blade('<x-card title="Recent" flush>
            <x-slot:actions>View all</x-slot:actions>
            Body
            <x-slot:footer>Foot</x-slot:footer>
        </x-card>')
            ->assertSeeInOrder(['Recent', 'View all', 'Body', 'Foot'])
            ->assertDontSee('@endslot')
            ->assertDontSee('card-body', false);
    }

    public function test_stat_card(): void
    {
        $this->blade('<x-stat-card label="Today\'s sales" value="₱100.00" icon="cash-stack" variant="success" hint="2 transactions" />')
            ->assertSeeInOrder(["Today's sales", '₱100.00', '2 transactions'], false)
            ->assertSee('text-success', false);
    }

    public function test_data_table(): void
    {
        $this->blade('<x-data-table>
            <x-slot:head><th>Name</th></x-slot:head>
            <tr><td>Oil</td></tr>
        </x-data-table>')
            ->assertSee('<th>Name</th>', false)
            ->assertSee('<td>Oil</td>', false)
            ->assertSee('ona-table', false);
    }

    public function test_status_badge_from_enum_and_label(): void
    {
        $this->blade('<x-status-badge :status="$status" />', ['status' => BalanceStatus::Overdue])
            ->assertSee('Overdue')
            ->assertSee('text-bg-danger', false);

        $this->blade('<x-status-badge label="Approved" variant="success" />')
            ->assertSee('Approved')
            ->assertSee('text-bg-success', false);
    }

    public function test_modal(): void
    {
        $this->blade('<x-modal id="add-item" title="Add item">
            Form
            <x-slot:footer>Save</x-slot:footer>
        </x-modal>')
            ->assertSee('id="add-item"', false)
            ->assertSeeInOrder(['Add item', 'Form', 'Save']);
    }

    public function test_chart_outputs_config_for_chart_js(): void
    {
        $this->blade('<x-chart type="line" currency :labels="[\'Mon\']" :datasets="[[\'label\' => \'Sales\', \'data\' => [5]]]" />')
            ->assertSee('data-currency="true"', false)
            ->assertSee('&quot;type&quot;:&quot;line&quot;', false);
    }

    public function test_money_and_empty_state(): void
    {
        $this->blade('<x-money :amount="1234.5" />')->assertSee('₱1,234.50');

        $this->blade('<x-empty-state icon="inbox" title="Nothing yet">Add one</x-empty-state>')
            ->assertSee('Nothing yet')
            ->assertSee('Add one');
    }

    public function test_filter_bar(): void
    {
        $this->blade('<x-filter-bar dates placeholder="Search products" />')
            ->assertSee('Search products')
            ->assertSee('name="from"', false)
            ->assertSee('name="to"', false);
    }

    public function test_form_fields(): void
    {
        $this->blade('<x-form.input name="price" label="Price" type="number" prepend="₱" required />')
            ->assertSee('Price')
            ->assertSee('name="price"', false)
            ->assertSee('type="number"', false);

        $this->blade('<x-form.select name="unit" label="Unit" :options="[\'box\' => \'Box\', \'piece\' => \'Piece\']" selected="piece" />')
            ->assertSee('<option value="piece" selected>', false);

        $this->blade('<x-form.textarea name="notes" label="Notes" value="Hello" />')
            ->assertSee('Hello')
            ->assertSee('rows="3"', false);
    }
}
