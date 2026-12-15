<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Support\Procedure;
use Illuminate\Support\Facades\DB;

/**
 * System Administration > Settings, one group per section.
 *
 * Each section's values are one row of the settings table. The starting
 * values come from config/okaynauto.php (defaults()); once saved, the stored
 * values win, and App\Http\Middleware\ApplySettings copies them into the
 * config on every request, so every screen that reads config('okaynauto.…')
 * follows Settings.
 */
class SettingService
{
    /** Markup percentages the owner can offer as choices. */
    public const MARKUP_CHOICES = [5, 10, 15, 20, 25, 30, 35, 40, 45, 50];

    /** Title, icon and description of each section, in screen order. */
    private const SECTIONS = [
        'store' => ['Store information', 'shop', 'Shown on receipts, statements of account and reports.'],
        'receipts' => ['Sales & receipts', 'receipt', 'How receipts are printed and whether VAT is shown.'],
        'pricing' => ['Pricing', 'tags', 'Selling price = cost + markup, rounded to the nearest ₱5.'],
        'billing' => ['Billing & credit', 'people', 'Monthly statements of account and customer credit.'],
        'inventory' => ['Inventory', 'box-seam', 'Defaults for new products and physical counts.'],
        'security' => ['Security', 'shield-lock', 'Passwords, failed sign-ins, automatic sign-out and the backup reminder.'],
    ];

    /** Field labels for the audit trail. */
    private const LABELS = [
        'store_name' => 'Store name', 'branch' => 'Branch', 'address' => 'Address', 'contact' => 'Contact number',
        'email' => 'Email', 'tin' => 'TIN', 'receipt_paper' => 'Receipt paper', 'receipt_copies' => 'Copies',
        'vat_registered' => 'VAT registered', 'vat_rate' => 'VAT rate', 'receipt_footer' => 'Receipt message',
        'markup_rates' => 'Markup choices', 'default_markup' => 'Default markup', 'billing_due_days' => 'Days to pay',
        'auto_credit_hold' => 'Automatic credit hold', 'low_stock_default' => 'Low-stock level',
        'count_reminder_days' => 'Count reminder', 'allow_negative_stock' => 'Allow negative stock',
        'min_password_length' => 'Minimum password length', 'max_failed_attempts' => 'Lock account after failed sign-ins',
        'session_timeout' => 'Session timeout', 'password_expiry_days' => 'Password expiry', 'backup_reminder_days' => 'Backup reminder',
    ];

    /** @var array<string, array<string, mixed>>|null values per section, read once per request */
    private ?array $stored = null;

    /**
     * The starting value of every setting, from config/okaynauto.php.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array
    {
        $store = config('okaynauto.store');

        return [
            'store' => [
                'store_name' => $store['name'], 'branch' => $store['branch'], 'address' => $store['address'],
                'contact' => $store['contact'], 'email' => null, 'tin' => $store['tin'],
            ],
            'receipts' => [
                'receipt_paper' => '80mm', 'receipt_copies' => 1, 'vat_registered' => false, 'vat_rate' => 12,
                'receipt_footer' => 'Thank you! Items may be returned within '.config('okaynauto.return_days').' days with this receipt.',
            ],
            'pricing' => ['markup_rates' => config('okaynauto.markup_rates'), 'default_markup' => config('okaynauto.default_markup')],
            'billing' => ['billing_due_days' => config('okaynauto.billing_due_days'), 'auto_credit_hold' => true],
            'inventory' => ['low_stock_default' => config('okaynauto.low_stock_level'), 'count_reminder_days' => 30, 'allow_negative_stock' => false],
            'security' => [
                'min_password_length' => UserService::MIN_PASSWORD_LENGTH, 'max_failed_attempts' => UserService::MAX_FAILED_ATTEMPTS,
                'session_timeout' => 30, 'password_expiry_days' => 0, 'backup_reminder_days' => 7,
            ],
        ];
    }

    /**
     * @return array<string, object> section key => section (title, icon, description, updated_at, updated_by, values)
     */
    public function sections(): array
    {
        $rows = DB::table('settings')->leftJoin('users', 'users.id', '=', 'settings.updated_by')
            ->get(['settings.section', 'settings.updated_at', 'users.name'])->keyBy('section');
        $sections = [];

        foreach (self::SECTIONS as $key => [$title, $icon, $description]) {
            $row = $rows[$key] ?? null;
            $sections[$key] = (object) [
                'title' => $title, 'icon' => $icon, 'description' => $description,
                'updated_at' => UserService::time($row?->updated_at),
                'updated_by' => $row ? ($row->name ?? 'System setup') : null,
                'values' => (object) $this->values($key), // markup_rates stays a plain array
            ];
        }

        return $sections;
    }

    /**
     * One section's values: the saved ones over the defaults.
     *
     * @return array<string, mixed>
     */
    public function values(string $section): array
    {
        $this->stored ??= DB::table('settings')->pluck('values', 'section')
            ->map(fn (string $json) => json_decode($json, true))->all();

        return ($this->stored[$section] ?? []) + (self::defaults()[$section] ?? []);
    }

    public function value(string $section, string $key, mixed $default = null): mixed
    {
        return $this->values($section)[$key] ?? $default;
    }

    /**
     * Saves one section and records what changed in the audit trail.
     *
     * @param  array<string, mixed>  $values  only the section's own keys are kept
     */
    public function save(string $section, array $values): void
    {
        $old = $this->values($section);
        $new = array_intersect_key($values, $old) + $old;

        DB::transaction(function () use ($section, $old, $new) {
            Procedure::call('setting_save', ['actor' => auth()->id(), 'section' => $section, 'values' => (object) $new]);

            $changes = [];
            foreach ($new as $key => $value) {
                if (self::show($old[$key] ?? null) !== self::show($value)) {
                    $changes[] = ['field' => self::LABELS[$key] ?? $key, 'old' => self::show($old[$key] ?? null), 'new' => self::show($value)];
                }
            }
            if ($changes) {
                app(AuditLogService::class)->record('Settings', AuditEvent::Updated,
                    'Changed '.mb_strtolower(self::SECTIONS[$section][0]).' settings', self::SECTIONS[$section][0], changes: $changes);
            }
        });

        $this->stored = null;
    }

    private static function show(mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }
}
