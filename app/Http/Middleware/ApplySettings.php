<?php

namespace App\Http\Middleware;

use App\Services\Admin\SettingService;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Copies the saved Settings into the config at the start of each request, so
 * every screen that reads config('okaynauto.…') follows what the owner saved.
 * Runs before the session starts, so the sign-out time applies too.
 */
class ApplySettings
{
    public function __construct(private SettingService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $store = $this->settings->values('store');
            $pricing = $this->settings->values('pricing');

            config([
                'okaynauto.store.name' => $store['store_name'],
                'okaynauto.store.branch' => $store['branch'],
                'okaynauto.store.address' => $store['address'],
                'okaynauto.store.contact' => $store['contact'],
                'okaynauto.store.tin' => $store['tin'],
                'okaynauto.markup_rates' => array_map('intval', $pricing['markup_rates']),
                'okaynauto.default_markup' => (int) $pricing['default_markup'],
                'okaynauto.billing_due_days' => (int) $this->settings->value('billing', 'billing_due_days'),
                'okaynauto.low_stock_level' => (int) $this->settings->value('inventory', 'low_stock_default'),
                'session.lifetime' => (int) $this->settings->value('security', 'session_timeout'),
            ]);
        } catch (QueryException) {
            // Before the first `php artisan migrate`: keep config/okaynauto.php.
        }

        return $next($request);
    }
}
