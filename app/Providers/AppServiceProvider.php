<?php

namespace App\Providers;

use App\Enums\PermissionLevel;
use App\Models\User;
use App\Services\Admin\RoleService;
use App\Services\Admin\SettingService;
use App\Services\Billing\Ledger;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseRecords;
use App\Services\Sales\SaleRecords;
use App\Services\Suppliers\SupplierService;
use App\Support\Access;
use App\Support\Format;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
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
        // Settings and role levels are read once per request, then kept until saved.
        $this->app->scoped(SettingService::class);
        $this->app->scoped(RoleService::class);
        // Products and suppliers too: many services read them on one page.
        $this->app->scoped(ProductService::class);
        $this->app->scoped(SupplierService::class);
        $this->app->scoped(PurchaseRecords::class);
        // Sales and customers: Sales, Billing, the dashboard and Reports all read them.
        $this->app->scoped(SaleRecords::class);
        $this->app->scoped(Ledger::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Migrations and seeders run as the owner of the tables (pgsql_owner);
        // the website itself signs in with limited privileges.
        $command = $_SERVER['argv'][1] ?? '';
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()
            && (str_starts_with($command, 'migrate') || in_array($command, ['db:seed', 'db:wipe', 'schema:dump'], true))) {
            config(['database.default' => 'pgsql_owner']);
        }

        // Numeric IDs for every resource parameter used by the modules.
        Route::patterns(array_fill_keys(
            ['product', 'count', 'payment', 'order', 'delivery', 'supplier', 'payable', 'sale', 'return', 'customer', 'statement', 'user', 'log', 'backup'],
            '[0-9]+',
        ));

        // Roles & Permissions, enforced (CONVENTIONS section 7). Each permission in
        // RoleService::catalog() is a gate: allowed at "Allowed" or "Owner approval"
        // (the role may start the action; the module then asks for the owner's
        // approval, see User::needsApproval()). The owner passes every gate.
        Gate::before(fn (User $user) => $user->isOwner() ? true : null);
        foreach (array_keys(RoleService::catalog()) as $permission) {
            Gate::define($permission, fn (User $user) => $user->permission($permission) !== PermissionLevel::None);
        }
        // Purchase orders are read by whoever orders and by whoever receives the deliveries.
        Gate::define('purchasing_view', fn (User $user) => $user->can('purchasing_orders') || $user->can('inventory_stock'));
        // Customers and their payments are read by whoever records payments and by whoever corrects them.
        Gate::define('billing_view', fn (User $user) => $user->can('billing_payments') || $user->can('billing_payment_correct'));
        // Approving or rejecting a request (a sale cancellation, …) is the owner's.
        Gate::define('approve', fn (User $user) => false);
        // @canopen('route.name') … @endcanopen: the link or button only for those who may open it.
        Blade::if('canopen', fn (string $route) => Access::route($route));

        // The signed-in account, for the top bar, the sidebar and the New Sale screen.
        View::composer('*', fn (\Illuminate\View\View $view) => $view->with('currentUser', auth()->user()));

        // @money($amount) => ₱1,234.00
        Blade::directive('money', fn (string $expression) => '<?php echo e(\\'.Format::class."::money($expression)); ?>");
        // @date($value) => Dec 07, 2026
        Blade::directive('date', fn (string $expression) => '<?php echo e(\\'.Format::class."::date($expression)); ?>");
    }
}
