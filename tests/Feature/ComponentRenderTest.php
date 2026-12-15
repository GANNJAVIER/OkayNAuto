<?php

namespace Tests\Feature;

use App\Enums\BalanceStatus;
use App\Services\Purchasing\PurchaseService;
use App\Services\Sales\SaleService;
use App\Support\DocumentNumber;
use App\Support\Navigation;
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
            ->assertSee('ona-stat__icon--success', false);

        // Every variant the pages use has a solid fill in the stylesheet.
        $cards = file_get_contents(resource_path('scss/components/_cards.scss'));
        foreach (['primary', 'success', 'warning', 'danger', 'info', 'secondary'] as $variant) {
            $this->assertMatchesRegularExpression("/^\s+{$variant}: /m", $cards, "solid fill for {$variant}");
        }
    }

    public function test_gauge_and_car_art(): void
    {
        // The needle turns from -90° (0%) to 90° (100%); values outside 0–100 are held at the ends.
        $this->blade('<x-gauge :percent="50" label="Half way" />')
            ->assertSee('role="img" aria-label="Half way"', false)
            ->assertSee('stroke-dasharray="50 100"', false)
            ->assertSee('rotate(0deg)', false);
        $this->blade('<x-gauge :percent="140" label="Full" />')->assertSee('rotate(90deg)', false);

        // The car is decoration: screen readers skip it.
        $this->blade('<x-car-art class="x" />')->assertSee('aria-hidden="true"', false)->assertSee('class="ona-car-art x"', false);
    }

    public function test_every_sidebar_module_has_a_tile_colour(): void
    {
        $tiles = file_get_contents(resource_path('scss/components/_tiles.scss'));
        foreach (Navigation::modules() as $module) {
            // Keys may be quoted ("blue": #…) or not (blue: #…).
            $this->assertMatchesRegularExpression("/^\s+\"?{$module['tint']}\"?: #/m", $tiles, "{$module['label']} tint");
        }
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
        $this->blade('<x-chart label="Net sales" type="line" currency :labels="[\'Mon\']" :datasets="[[\'label\' => \'Sales\', \'data\' => [5]]]" />')
            ->assertSee('data-currency="true"', false)
            ->assertSee('&quot;type&quot;:&quot;line&quot;', false)
            ->assertSee('role="img" aria-label="Net sales. Sales: total ₱5.00; highest ₱5.00 on Mon; lowest ₱5.00 on Mon."', false);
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

    public function test_one_confirmation_dialog_everywhere(): void
    {
        // The layout has the dialog once; pages no longer bring their own copy.
        foreach (['/dashboard', '/suppliers/1', '/admin/users/2', '/purchasing/deliveries/create?order=62'] as $uri) {
            $html = $this->withoutVite()->get($uri)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'id="ona-confirm"'), "{$uri} must have exactly one confirmation dialog.");
        }
        $this->assertEmpty(glob(resource_path('views/*/_confirm-modal.blade.php')));

        // Important form submits use the dialog, never the browser's own confirm box.
        $this->withoutVite()->get('/purchasing/deliveries/create?order=62')->assertSee('data-confirm-title="Receive this delivery?"', false);
        foreach (glob(resource_path('js/{components,pages}/*.js'), GLOB_BRACE) as $file) {
            $this->assertStringNotContainsString('window.confirm', file_get_contents($file), basename($file));
        }
    }

    public function test_document_numbers_come_from_one_helper(): void
    {
        $this->assertSame('DR-0031', DocumentNumber::make('DR', 31));
        $this->assertSame('SOA-004', DocumentNumber::make('SOA', 4, 3));
        $this->assertSame('SR-12345', DocumentNumber::make('SR', 12345));
        $this->assertSame(31, DocumentNumber::id('DR-0031'));
        $this->assertSame(4, DocumentNumber::id('SRN-0004'));

        $this->assertSame('SR-0154', SaleService::number(154));
        $this->assertSame('PO-0062', PurchaseService::orderNumber(62));

        // No module pads its own numbers any more.
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() === 'php' && $file->getFilename() !== 'DocumentNumber.php') {
                $this->assertStringNotContainsString('STR_PAD_LEFT', file_get_contents($file), $file->getFilename());
            }
        }
    }

    public function test_long_lists_are_split_into_pages(): void
    {
        $perPage = config('okaynauto.per_page');
        $this->assertSame(15, $perPage);

        // 42 sales: three pages. The totals row still counts every page.
        $first = $this->withoutVite()->get('/sales')->assertOk()
            ->assertSee('Showing 1–15 of 42 sales')
            ->assertSeeInOrder(['aria-current="page"', '>1<'], false)
            ->assertSee('/sales?page=2', false)
            ->assertSee('Total (41 sales, cancelled not counted, all pages)')
            ->assertSee('₱122,360.00');
        preg_match_all('#href="'.preg_quote(url('/sales'), '#').'/(\d+)"#', $first->getContent(), $links);
        $this->assertCount($perPage, array_unique($links[1]), 'The first page lists 15 sales.');

        $this->withoutVite()->get('/sales?page=3')->assertOk()->assertSee('Showing 31–42 of 42 sales');

        // A page past the end shows the last page; a bad page number shows the first.
        $this->withoutVite()->get('/sales?page=99')->assertOk()->assertSee('Showing 31–42 of 42 sales');
        $this->withoutVite()->get('/sales?page=abc')->assertOk()->assertSee('Showing 1–15 of 42 sales');

        // Filters stay in the page links; one page needs no links.
        $this->withoutVite()->get('/sales?q=SR-01')->assertOk()->assertSee('q=SR-01&amp;page=2', false);
        $this->withoutVite()->get('/sales?type=credit')->assertOk()
            ->assertSee('Showing all 11 sales')
            ->assertDontSee('aria-label="Pages"', false);

        // Every long list has the page links.
        foreach (['/admin/audit-logs' => 'entries', '/inventory/stock-movements' => 'movements', '/billing/payments' => 'payment', '/suppliers/payables' => 'invoice'] as $uri => $noun) {
            $this->withoutVite()->get($uri)->assertOk()->assertSee('Showing ', false)->assertSee($noun);
        }

        // An empty list shows its empty state and no page footer.
        $this->withoutVite()->get('/sales?q=nothing-matches')->assertOk()->assertDontSee('Showing ');
    }
}
