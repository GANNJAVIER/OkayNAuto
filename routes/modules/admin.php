<?php

use Illuminate\Support\Facades\Route;

// 08 / System Administration
// PLACEHOLDER routes: the Administration team replaces each Route::view() with
// its controller route, keeping the same URL and route name.
Route::prefix('admin')->name('admin.')->group(function () {
    $module = ['module' => 'Administration'];

    Route::view('/users', 'coming-soon', $module + ['page' => 'Users'])->name('users.index');
    Route::view('/roles', 'coming-soon', $module + ['page' => 'Roles & permissions'])->name('roles.index');
    Route::view('/audit-logs', 'coming-soon', $module + ['page' => 'Audit trail'])->name('audit-logs.index');
    Route::view('/backups', 'coming-soon', $module + ['page' => 'Backup & restore'])->name('backups.index');
    Route::view('/settings', 'coming-soon', $module + ['page' => 'Settings'])->name('settings.index');
});
