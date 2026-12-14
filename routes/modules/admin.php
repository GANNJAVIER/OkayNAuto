<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserPasswordController;
use Illuminate\Support\Facades\Route;

// 08 / System Administration: owner only (admin_manage is an owner-only permission).
// Users, roles, settings, the audit trail and backups (pg_dump / pg_restore) are on the database.
Route::prefix('admin')->name('admin.')->middleware('can:admin_manage')->group(function () {
    // Users
    Route::resource('users', UserController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
    Route::post('/users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
    Route::put('/users/{user}/password', [UserPasswordController::class, 'update'])->name('users.password');

    // Roles & permissions: the Owner role always has full access and is not editable.
    $editableRoles = ['cashier', 'inventory_billing'];
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->whereIn('role', $editableRoles)->name('roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->whereIn('role', $editableRoles)->name('roles.update');
    Route::post('/roles/{role}/reset', [RoleController::class, 'reset'])->whereIn('role', $editableRoles)->name('roles.reset');

    // Audit trail: read-only, no edit or delete routes.
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
    Route::get('/audit-logs/{log}', [AuditLogController::class, 'show'])->name('audit-logs.show');

    // Backup & restore (fixed paths before the {backup} wildcard)
    Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
    Route::put('/backups/schedule', [BackupController::class, 'updateSchedule'])->name('backups.schedule');
    Route::post('/backups/upload', [BackupController::class, 'upload'])->name('backups.upload');
    Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
    Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore');
    Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');

    // Settings: one form per section.
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('/settings/{section}', [SettingController::class, 'update'])
        ->whereIn('section', SettingController::SECTIONS)->name('settings.update');
});
