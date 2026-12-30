<?php

use App\Http\Controllers\Admin\BlockController;
use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Http\Controllers\Admin\GameController;
use App\Http\Controllers\Admin\ReportController;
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
    Route::post('users/{user}/ban', [UserController::class, 'ban'])->name('admin.users.ban');
    Route::delete('users/{user}/ban', [UserController::class, 'unban'])->name('admin.users.unban');

    Route::get('games', [GameController::class, 'index'])->name('admin.games.index');
    Route::get('games/{game}', [GameController::class, 'show'])->name('admin.games.show');
    Route::post('games/{game}/end', [GameController::class, 'end'])->name('admin.games.end');
    Route::delete('games/{game}', [GameController::class, 'destroy'])->name('admin.games.destroy');

    Route::get('reports', [ReportController::class, 'index'])->name('admin.reports.index');
    Route::patch('reports/{report}', [ReportController::class, 'update'])->name('admin.reports.update');
    Route::delete('reports/{report}', [ReportController::class, 'destroy'])->name('admin.reports.destroy');

    Route::get('blocks', [BlockController::class, 'index'])->name('admin.blocks.index');
    Route::delete('blocks/{block}', [BlockController::class, 'destroy'])->whereNumber('block')->name('admin.blocks.destroy');

    Route::get('backups', [DatabaseBackupController::class, 'index'])->name('admin.backups.index');
    Route::post('backups', [DatabaseBackupController::class, 'store'])->name('admin.backups.store');
    Route::get('backups/{backup}/download', [DatabaseBackupController::class, 'download'])->name('admin.backups.download');
    Route::delete('backups/{backup}', [DatabaseBackupController::class, 'destroy'])->name('admin.backups.destroy');
});
