<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Every screen works with a screen reader and on a phone, and odd or crafted
 * input gets a validation message, never a server error.
 */
class AccessibilityAndInputTest extends TestCase
{
    /** Every screen, as reviewers open it. */
    public const SCREENS = [
        '/login', '/dashboard', '/inventory/products', '/inventory/products/create', '/inventory/products/1', '/inventory/products/1/edit',
        '/inventory/categories', '/inventory/stock-movements', '/inventory/stock-counts', '/inventory/stock-counts/create', '/inventory/stock-counts/12', '/inventory/stock-counts/13',
        '/purchasing/purchase-orders', '/purchasing/purchase-orders/create', '/purchasing/purchase-orders/62', '/purchasing/deliveries',
        '/purchasing/deliveries/create', '/purchasing/deliveries/create?order=62', '/purchasing/deliveries/29', '/purchasing/supplier-returns',
        '/purchasing/supplier-returns/create?delivery=29', '/purchasing/supplier-returns/4',
        '/suppliers', '/suppliers/create', '/suppliers/1', '/suppliers/1/edit', '/suppliers/price-comparison', '/suppliers/payables', '/suppliers/payables/2',
        '/sales', '/sales/create', '/sales/167', '/sales/returns', '/sales/returns/create', '/sales/returns/create?receipt=SR-0167', '/sales/returns/12',
        '/billing/customers', '/billing/customers/create', '/billing/customers/1', '/billing/customers/1/edit', '/billing/statements', '/billing/statements/1',
        '/billing/payments', '/billing/payments/create', '/billing/payments/create?customer=1', '/billing/payments/52',
        '/admin/users', '/admin/users/create', '/admin/users/2', '/admin/users/2/edit', '/admin/roles', '/admin/roles/cashier/edit',
        '/admin/audit-logs', '/admin/audit-logs/1', '/admin/backups', '/admin/settings',
        '/reports', '/reports/sales', '/reports/sales?period=custom&from=2026-08-01&to=2026-12-07', '/reports/inventory', '/reports/purchasing',
        '/reports/suppliers', '/reports/receivables', '/reports/billing',
    ];

    public function test_every_field_has_a_label(): void
    {
        foreach (self::SCREENS as $uri) {
            $html = $this->withoutVite()->get($uri)->assertOk()->getContent();
            $dom = new \DOMDocument;
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);

            $labelled = [];
            foreach ($xpath->query('//label[@for]') as $label) {
                if ($label instanceof \DOMElement) {
                    $labelled[$label->getAttribute('for')] = true;
                }
            }

            foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //select | //textarea') as $field) {
                if (! $field instanceof \DOMElement) {
                    continue;
                }
                $named = $field->getAttribute('aria-label') !== '' || $field->getAttribute('aria-labelledby') !== ''
                    || isset($labelled[$field->getAttribute('id')]) || $xpath->query('ancestor::label', $field)->length > 0;

                $this->assertTrue($named, "{$uri}: field \"".($field->getAttribute('name') ?: $field->getAttribute('id') ?: $field->getAttribute('placeholder'))
                    .'" needs a <label for> or an aria-label.');
            }
        }
    }

    public function test_every_chart_is_described_in_words(): void
    {
        $charts = 0;
        foreach (self::SCREENS as $uri) {
            $dom = new \DOMDocument;
            @$dom->loadHTML($this->withoutVite()->get($uri)->assertOk()->getContent());

            foreach ((new \DOMXPath($dom))->query('//canvas') as $canvas) {
                $charts++;
                $label = $canvas instanceof \DOMElement ? $canvas->getAttribute('aria-label') : '';
                $this->assertSame('img', $canvas instanceof \DOMElement ? $canvas->getAttribute('role') : '', "{$uri}: a chart needs role=\"img\".");
                $this->assertMatchesRegularExpression('/^[^.]+\. .*(total|Total|No figures)/u', $label,
                    "{$uri}: a chart's aria-label must name it and give its figures in words.");
            }
        }

        $this->assertGreaterThanOrEqual(4, $charts, 'the dashboard and report charts were checked');
    }

    public function test_text_colours_are_readable(): void
    {
        $scss = file_get_contents(resource_path('scss/abstracts/_variables.scss'));
        $colour = function (string $name) use ($scss): string {
            $this->assertMatchesRegularExpression('/^\$'.$name.':\s*(#[0-9a-f]{6})/mi', $scss, "\${$name} must be a #rrggbb colour.");
            preg_match('/^\$'.$name.':\s*(#[0-9a-f]{6})/mi', $scss, $m);

            return $m[1];
        };
        $luminance = function (string $hex): float {
            $channel = function (int $v): float {
                $v /= 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            };
            [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
        };
        $ratio = function (string $a, string $b) use ($luminance): float {
            [$hi, $lo] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

            return ($hi + 0.05) / ($lo + 0.05);
        };

        // Cards, tables and pop-ups are white; the page behind them is the light grey $ona-page.
        $this->assertSame('#fff', trim(explode(';', explode('$body-bg:', $scss)[1])[0]));
        $page = $colour('ona-page');
        $this->assertStringContainsString('background-color: $ona-page;', file_get_contents(resource_path('scss/base/_base.scss')));

        // Every text colour reads at 4.5:1 (WCAG AA) on both backgrounds.
        foreach (['secondary', 'link-color', 'danger', 'ona-muted', 'ona-text'] as $name) {
            foreach (['#ffffff' => 'white', $page => 'the page'] as $background => $where) {
                $this->assertGreaterThanOrEqual(4.5, round($ratio($colour($name), $background), 2), "\${$name} on {$where}");
            }
        }

        // Green, yellow and cyan are fills; their text and outlined buttons use the darker emphasis shade.
        $base = file_get_contents(resource_path('scss/base/_base.scss'));
        foreach (['success', 'warning', 'info'] as $tone) {
            $this->assertStringContainsString(".text-{$tone} { color: var(--bs-{$tone}-text-emphasis) !important; }", $base);
            $this->assertStringContainsString(".btn-outline-{$tone} { --bs-btn-color: var(--bs-{$tone}-text-emphasis); }", $base);
        }
    }

    public function test_paged_lists_print_every_row(): void
    {
        // Print keeps the filters, asks for every row and drops the page number.
        foreach (['/admin/audit-logs?user=4&page=2' => ['user' => '4']] as $uri => $kept) {
            $html = $this->withoutVite()->get($uri)->assertOk()->getContent();
            preg_match('#<a href="([^"]+)"[^>]*Save as PDF[^>]*><i class="bi bi-printer"></i> Print / PDF</a>#', $html, $m);
            $this->assertNotEmpty($m, "{$uri} has a Print link");
            parse_str((string) parse_url(html_entity_decode($m[1]), PHP_URL_QUERY), $query);
            ksort($query);
            $expected = ['print' => '1'] + $kept;
            ksort($expected);
            $this->assertSame($expected, $query, "{$uri}: Print keeps the filters and drops the page");
        }

        $this->withoutVite()->get('/admin/audit-logs?print=1')->assertOk()
            ->assertSee('Showing all 36 entries')
            ->assertDontSee('aria-label="Pages"', false);
        $this->withoutVite()->get('/admin/audit-logs')->assertSee('Showing 1–15 of 36 entries');

        // Suppliers has no Print buttons, but Ctrl+P still prints its pages: their tabs and
        // Actions column stay off paper like everywhere else.
        $payables = $this->withoutVite()->get('/suppliers/payables')->assertOk()->assertDontSee('bi-printer', false);
        $payables->assertSee('nav nav-pills mb-3 d-print-none', false)
            ->assertSee('text-end d-print-none position-relative', false);

        // The page opens the print dialog itself, and paper shows no buttons, page links or filters.
        $this->assertStringContainsString('initPrintOnLoad()', file_get_contents(resource_path('js/app.js')));
        $print = file_get_contents(resource_path('scss/_print.scss'));
        $this->assertStringContainsString('.ona-content .btn,', $print);
        $this->assertStringContainsString('.pagination,', $print);
        $this->assertStringContainsString('.ona-filter-bar,', $print);
    }

    public function test_wide_tables_fit_the_paper_width(): void
    {
        // Paper cannot scroll sideways: in print, tables show in full with smaller type and
        // wrapping headings and words, while amounts, dates and codes stay on one line.
        // (Checked in a browser at A4 width on every page with a table; keep these rules.)
        $print = file_get_contents(resource_path('scss/_print.scss'));
        foreach (['overflow: visible !important;', 'font-size: 8.5pt;', 'white-space: normal;', 'overflow-wrap: break-word;'] as $rule) {
            $this->assertStringContainsString($rule, $print);
        }
        $this->assertStringNotContainsString('white-space: normal !important', $print, 'dates, times and codes (.text-nowrap) must not wrap');

        // Report references and SKUs are "code" columns, so they never split (INV-D-0552).
        $this->withoutVite()->get('/reports/suppliers')->assertOk()
            ->assertSee('<td class="text-nowrap">', false);
    }

    public function test_wide_tables_scroll_inside_their_box(): void
    {
        // A .visually-hidden header label is absolutely positioned; inside a
        // box that is not its containing block it widened phone pages by
        // 400px (Sales History, Purchase Orders, Returns).
        $this->assertMatchesRegularExpression('/\.table-responsive\s*\{\s*position:\s*relative;/',
            file_get_contents(resource_path('scss/components/_tables.scss')));
    }

    public function test_lists_ignore_filters_that_are_not_plain_text(): void
    {
        $junk = 'q[]=x&status[]=x&type[]=x&from[]=x&to[]=x&method[]=x&supplier[]=1&category[]=x&user[]=1&module[]=x&event[]=x&month[]=x&page[]=2&preview[]=empty';

        foreach (self::SCREENS as $uri) {
            $this->withoutVite()->get($uri.(str_contains($uri, '?') ? '&' : '?').$junk)->assertOk();
        }

        // The list shows as if unfiltered: the junk filter is dropped, not applied.
        $this->withoutVite()->get('/sales?q[]=x')->assertOk()->assertSee('Showing 1–15 of 42 sales');

        // ?product[] is a list on purpose (the dashboard's low-stock shortcut); its items must be plain values.
        $this->withoutVite()->get('/purchasing/purchase-orders/create?product[]=4&product[][]=x')
            ->assertOk()->assertSee('Brake Pads (Front)');
    }

    public function test_forms_answer_lists_with_a_message(): void
    {
        $product = ['name' => 'Oil Filter', 'sku' => 'FLT-OIL-01', 'category' => 'Oil Filters', 'unit' => 'piece', 'cost' => 180, 'markup' => 30];

        $this->put('/inventory/products/3', ['sku' => ['x']] + $product)->assertSessionHasErrors('sku');
        $this->put('/inventory/products/3', ['unit' => ['x'], 'conversions' => [['unit' => 'box', 'quantity' => 10]]] + $product)
            ->assertSessionHasErrors('unit')->assertSessionDoesntHaveErrors('conversions.0.unit');
        $this->put('/inventory/products/3', ['conversions' => [['unit' => ['a'], 'quantity' => 2]]] + $product)
            ->assertSessionHasErrors('conversions.0.unit');
        $this->post('/inventory/products', ['stock' => ['1'], 'sku' => 'NEW-1'] + $product)->assertSessionHasErrors('stock');
        $this->post('/inventory/categories', ['name' => ['x']])->assertSessionHasErrors('name');
    }
}
