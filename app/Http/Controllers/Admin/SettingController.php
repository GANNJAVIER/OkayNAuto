<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SettingService;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Store settings. Each section is its own form; a hidden _section field
 * reopens the right tab when its form fails validation.
 * Saved through SettingService, which writes the changes to the audit trail.
 */
class SettingController extends Controller
{
    public const SECTIONS = ['store', 'receipts', 'pricing', 'billing', 'inventory', 'security'];

    public function __construct(private SettingService $settings) {}

    public function index(): View
    {
        $sections = $this->settings->sections();

        return view('admin.settings.index', [
            'sections' => $sections,
            'active' => in_array(old('_section'), self::SECTIONS, true) ? old('_section') : array_key_first($sections),
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        if ($section === 'store') {
            Input::prepare($request, phones: ['contact'], tins: ['tin'], emails: ['email']);
        }
        [$rules, $messages, $attributes] = $this->rules($request, $section);
        $data = $request->validate($rules, $messages, $attributes);

        // Unticked checkboxes are not sent: save them as off.
        foreach (['vat_registered', 'auto_credit_hold', 'allow_negative_stock'] as $box) {
            if (array_key_exists($box, $rules)) {
                $data[$box] = $request->boolean($box);
            }
        }
        foreach (['receipt_copies', 'default_markup', 'billing_due_days', 'low_stock_default', 'count_reminder_days',
            'min_password_length', 'max_failed_attempts', 'session_timeout', 'password_expiry_days', 'backup_reminder_days'] as $number) {
            if (isset($data[$number])) {
                $data[$number] = (int) $data[$number];
            }
        }
        if (isset($data['markup_rates'])) {
            $data['markup_rates'] = array_values(array_map('intval', $data['markup_rates']));
            sort($data['markup_rates']);
        }
        if (isset($data['vat_rate'])) {
            $data['vat_rate'] = (float) $data['vat_rate'];
        }
        unset($data['logo']);
        $this->settings->save($section, $data);

        $title = $this->settings->sections()[$section]->title;

        return redirect()->to(route('admin.settings.index').'#'.$section)
            ->with('success', "{$title} settings saved.");
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    private function rules(Request $request, string $section): array
    {
        return match ($section) {
            'store' => [[
                'store_name' => Input::businessName(),
                'branch' => ['nullable', 'string', 'max:80'],
                'address' => ['required', 'string', 'max:255'],
                'contact' => Input::phone(required: true),
                'email' => Input::email(),
                'tin' => Input::tin(),
                'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            ], Input::messages(phones: ['contact'], names: ['store_name']), ['store_name' => 'store name', 'contact' => 'contact number', 'tin' => 'TIN']],

            'receipts' => [[
                'receipt_paper' => ['required', Rule::in(['58mm', '80mm'])],
                'receipt_copies' => ['required', 'integer', 'between:1,3'],
                'vat_registered' => ['boolean'],
                'vat_rate' => ['required_if:vat_registered,1', 'nullable', 'numeric', 'between:0,30'],
                'receipt_footer' => ['nullable', 'string', 'max:200'],
            ], ['vat_rate.required_if' => 'Enter the VAT rate, or turn off VAT.'], ['receipt_copies' => 'copies', 'vat_rate' => 'VAT rate']],

            'pricing' => [[
                'markup_rates' => ['required', 'array', 'min:1'],
                'markup_rates.*' => ['integer', Rule::in(SettingService::MARKUP_CHOICES)],
                'default_markup' => ['required', 'integer', Rule::in((array) $request->input('markup_rates', []))],
            ], [
                'markup_rates.required' => 'Choose at least one markup.',
                'default_markup.in' => 'The default markup must be one of the markups you chose.',
            ], ['default_markup' => 'default markup']],

            'billing' => [[
                'billing_due_days' => ['required', 'integer', 'between:1,30'],
                'auto_credit_hold' => ['boolean'],
            ], [], ['billing_due_days' => 'days to pay']],

            'inventory' => [[
                'low_stock_default' => ['required', 'integer', 'between:0,1000'],
                'count_reminder_days' => ['required', 'integer', 'between:7,365'],
                'allow_negative_stock' => ['boolean'],
            ], [], ['low_stock_default' => 'low-stock level', 'count_reminder_days' => 'count reminder']],

            'security' => [[
                'min_password_length' => ['required', 'integer', 'between:8,32'],
                'max_failed_attempts' => ['required', 'integer', 'between:3,10'],
                'session_timeout' => ['required', 'integer', 'between:5,240'],
                'password_expiry_days' => ['required', 'integer', 'between:0,365'],
                'backup_reminder_days' => ['required', 'integer', 'between:1,90'],
            ], [], [
                'min_password_length' => 'minimum password length', 'max_failed_attempts' => 'failed sign-ins',
                'session_timeout' => 'sign-out time', 'password_expiry_days' => 'password expiry', 'backup_reminder_days' => 'backup reminder',
            ]],
        };
    }
}
