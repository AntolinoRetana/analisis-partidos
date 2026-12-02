<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\EquivalenciaController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// La portada lleva al panel; si no hay sesión, el panel manda al login
Route::redirect('/', '/dashboard');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/admin', [AdminController::class, 'index'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.index');

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/admin/equipos', [EquivalenciaController::class, 'index'])->name('admin.equipos');
    Route::patch('/admin/equipos/{alias}', [EquivalenciaController::class, 'update'])->name('admin.equipos.update');
});

require __DIR__.'/auth.php';
