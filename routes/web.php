<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Guest routes live here. Each of the eight modules has its own file in
| routes/modules/, loaded inside one group. Add the 'auth' middleware (and
| role middleware) to that group once authentication is implemented.
*/

Route::redirect('/', '/dashboard');

Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

Route::middleware([/* 'auth' */])->group(function () {
    require __DIR__.'/modules/dashboard.php';
    require __DIR__.'/modules/inventory.php';
    require __DIR__.'/modules/purchasing.php';
    require __DIR__.'/modules/suppliers.php';
    require __DIR__.'/modules/sales.php';
    require __DIR__.'/modules/billing.php';
    require __DIR__.'/modules/reports.php';
    require __DIR__.'/modules/admin.php';
});
