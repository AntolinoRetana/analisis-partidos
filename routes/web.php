<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\EquivalenciaController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\IngresoManualController;
use App\Http\Controllers\PartidoController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// La portada lleva al panel; si no hay sesión, el panel manda al login
Route::redirect('/', '/dashboard');

// "dashboard" es la lista de próximos partidos (a donde lleva el login)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [PartidoController::class, 'index'])->name('dashboard');
    Route::get('/partidos/{partido}', [PartidoController::class, 'show'])->name('partidos.show')->whereNumber('partido');
    Route::get('/historial', [HistorialController::class, 'index'])->name('historial');
});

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
    Route::get('/admin/partidos/nuevo', [IngresoManualController::class, 'create'])->name('admin.partidos.nuevo');
    Route::post('/admin/partidos', [IngresoManualController::class, 'store'])->name('admin.partidos.store');
    Route::patch('/partidos/{partido}/arbitro', [PartidoController::class, 'arbitro'])->name('partidos.arbitro')->whereNumber('partido');
});

require __DIR__.'/auth.php';
