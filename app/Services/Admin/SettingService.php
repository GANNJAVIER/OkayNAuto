<?php

namespace App\Services\Admin;

use App\Support\SampleData;

/**
 * System Administration > Settings, one group per section.
 *
 * Frontend-first: values come from config/okaynauto.php (and the account
 * rules in UserService) so the screen shows what the app really uses; the
 * rest are sample values. Phase 2: a settings table (section, key, value)
 * that overrides the config.
 */
class SettingService
{
    /** Markup percentages the owner can offer as choices. */
    public const MARKUP_CHOICES = [5, 10, 15, 20, 25, 30, 35, 40, 45, 50];

    /**
     * @return array<string, object> section key => section
     */
    public function sections(): array
    {
        $store = config('okaynauto.store');
        $rates = config('okaynauto.markup_rates');

        $sections = [
            'store' => [
                'title' => 'Store information', 'icon' => 'shop',
                'description' => 'Shown on receipts, statements of account and reports.',
                'updated_at' => '2026-06-01 09:00', 'updated_by' => 'System setup',
                'values' => [
                    'store_name' => $store['name'], 'branch' => $store['branch'], 'address' => $store['address'],
                    'contact' => $store['contact'], 'email' => null, 'tin' => $store['tin'],
                ],
            ],
            'receipts' => [
                'title' => 'Sales & receipts', 'icon' => 'receipt',
                'description' => 'How receipts are printed and whether VAT is shown.',
                'updated_at' => '2026-09-01 08:10', 'updated_by' => 'Store Owner',
                'values' => [
                    'receipt_paper' => '80mm', 'receipt_copies' => 1, 'vat_registered' => false, 'vat_rate' => 12,
                    'receipt_footer' => 'Thank you! Items may be returned within '.config('okaynauto.return_days').' days with this receipt.',
                ],
            ],
            'pricing' => [
                'title' => 'Pricing', 'icon' => 'tags',
                'description' => 'Selling price = cost + markup, rounded to the nearest ₱5.',
                'updated_at' => '2026-07-15 17:40', 'updated_by' => 'Store Owner',
                'values' => ['markup_rates' => $rates, 'default_markup' => config('okaynauto.default_markup')],
            ],
            'billing' => [
                'title' => 'Billing & credit', 'icon' => 'people',
                'description' => 'Monthly statements of account and customer credit.',
                'updated_at' => '2026-06-01 09:00', 'updated_by' => 'System setup',
                'values' => ['billing_due_days' => config('okaynauto.billing_due_days'), 'default_credit_limit' => config('okaynauto.default_credit_limit'), 'auto_credit_hold' => true],
            ],
            'inventory' => [
                'title' => 'Inventory', 'icon' => 'box-seam',
                'description' => 'Defaults for new products and physical counts.',
                'updated_at' => '2026-08-03 10:25', 'updated_by' => 'Store Owner',
                'values' => ['low_stock_default' => config('okaynauto.low_stock_level'), 'count_reminder_days' => 30, 'allow_negative_stock' => false],
            ],
            'security' => [
                'title' => 'Security', 'icon' => 'shield-lock',
                'description' => 'Passwords, failed sign-ins and automatic sign-out.',
                'updated_at' => '2026-11-30 18:30', 'updated_by' => 'Store Owner',
                'values' => [
                    'min_password_length' => UserService::MIN_PASSWORD_LENGTH, 'max_failed_attempts' => UserService::MAX_FAILED_ATTEMPTS,
                    'session_timeout' => 30, 'password_expiry_days' => 0,
                ],
            ],
        ];

        return array_map(function (array $section) {
            $values = $section['values'];
            unset($section['values']);
            $object = SampleData::object($section);
            $object->values = (object) $values; // keep markup_rates a plain array

            return $object;
        }, $sections);
    }
}
