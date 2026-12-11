<?php

namespace App\Providers;

use App\Enums\Role;
use App\Support\Format;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Numeric IDs for every resource parameter used by the modules.
        Route::patterns(array_fill_keys(
            ['product', 'count', 'payment', 'order', 'delivery', 'supplier', 'payable', 'sale', 'return', 'customer', 'statement', 'user', 'log', 'backup'],
            '[0-9]+',
        ));

        // Placeholder signed-in user until authentication is implemented.
        View::share('currentUser', (object) [
            'name' => config('okaynauto.demo_user.name'),
            'role' => Role::from(config('okaynauto.demo_user.role')),
        ]);

        // @money($amount) => ₱1,234.00
        Blade::directive('money', fn (string $expression) => '<?php echo e(\\'.Format::class."::money($expression)); ?>");
        // @date($value) => Dec 07, 2026
        Blade::directive('date', fn (string $expression) => '<?php echo e(\\'.Format::class."::date($expression)); ?>");
    }
}
