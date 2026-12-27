<?php

use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:6,1');
});

Route::middleware(['auth', 'can:admin'])->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('admin.logout');
    Route::redirect('/', '/admin/users')->name('admin');

    Route::get('users', [UserController::class, 'index'])->name('admin.users.index');

    Route::get('backups', [DatabaseBackupController::class, 'index'])->name('admin.backups.index');
    Route::post('backups', [DatabaseBackupController::class, 'store'])->name('admin.backups.store');
    Route::get('backups/{backup}/download', [DatabaseBackupController::class, 'download'])->name('admin.backups.download');
    Route::delete('backups/{backup}', [DatabaseBackupController::class, 'destroy'])->name('admin.backups.destroy');
});
