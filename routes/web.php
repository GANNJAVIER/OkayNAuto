<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RequirePasswordChange;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Sign-in is open to guests; everything else needs a signed-in, active account.
| Each of the eight modules has its own file in routes/modules/, and every
| module route names the permission it needs: ->middleware('can:<permission>'),
| a key of App\Services\Admin\RoleService::catalog() (CONVENTIONS section 7).
*/

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // At most 10 tries a minute from one computer, on top of the account lock.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

// auth.session: a password change (by the user or the owner) signs out the
// account's other sessions; the session that made the change stays signed in.
Route::middleware(['auth', 'auth.session', EnsureAccountActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('account.password.update');

    Route::middleware(RequirePasswordChange::class)->group(function () {
        require __DIR__.'/modules/dashboard.php';
        require __DIR__.'/modules/inventory.php';
        require __DIR__.'/modules/purchasing.php';
        require __DIR__.'/modules/suppliers.php';
        require __DIR__.'/modules/sales.php';
        require __DIR__.'/modules/billing.php';
        require __DIR__.'/modules/reports.php';
        require __DIR__.'/modules/admin.php';
    });
});
