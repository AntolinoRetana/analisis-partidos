<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AjustesDeApuestasController;
use App\Http\Controllers\ApuestasController;
use App\Http\Controllers\BajasController;
use App\Http\Controllers\CrearApuestaController;
use App\Http\Controllers\EquivalenciaController;
use App\Http\Controllers\EstadisticasController;
use App\Http\Controllers\FoldController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\IngresoManualController;
use App\Http\Controllers\PartidoController;
use App\Http\Controllers\PracticaAutomaticaController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// La portada lleva al panel; si no hay sesión, el panel manda al login
Route::redirect('/', '/dashboard');

// "dashboard" es la lista de próximos partidos (a donde lleva el login)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [PartidoController::class, 'index'])->name('dashboard');
    Route::get('/partidos/{partido}', [PartidoController::class, 'show'])->name('partidos.show')->whereNumber('partido');
    Route::get('/historial', [HistorialController::class, 'index'])->name('historial');
    Route::get('/apuestas/ajustes', [AjustesDeApuestasController::class, 'edit'])->name('apuestas.ajustes');
    Route::put('/apuestas/ajustes', [AjustesDeApuestasController::class, 'update'])->name('apuestas.ajustes.update');
    Route::get('/apuestas', [ApuestasController::class, 'index'])->name('apuestas.index');
    Route::get('/apuestas/practica-automatica', PracticaAutomaticaController::class)->name('apuestas.automatica');
    Route::get('/apuestas/estadisticas', EstadisticasController::class)->name('apuestas.estadisticas');
    Route::patch('/apuestas/selecciones/{seleccion}', [ApuestasController::class, 'marcar'])->name('apuestas.marcar')->whereNumber('seleccion');
    Route::patch('/apuestas/selecciones/{seleccion}/numero', [ApuestasController::class, 'corregir'])->name('apuestas.corregir')->whereNumber('seleccion');
    Route::patch('/apuestas/patas/{pata}', [ApuestasController::class, 'marcarPata'])->name('apuestas.pata')->whereNumber('pata');
    Route::get('/partidos/{partido}/crear-apuesta', [CrearApuestaController::class, 'crear'])->name('apuestas.crear')->whereNumber('partido');
    Route::post('/partidos/{partido}/crear-apuesta', [CrearApuestaController::class, 'guardar'])->name('apuestas.crear.guardar')->whereNumber('partido');
    Route::delete('/apuestas/{apuesta}', [ApuestasController::class, 'borrar'])->name('apuestas.borrar')->whereNumber('apuesta');
    Route::get('/partidos/{partido}/anotar', [ApuestasController::class, 'crear'])->name('apuestas.anotar')->whereNumber('partido');
    Route::post('/partidos/{partido}/anotar', [ApuestasController::class, 'guardar'])->name('apuestas.guardar')->whereNumber('partido');
    Route::get('/partidos/{partido}/fold', [FoldController::class, 'elegir'])->name('apuestas.fold.elegir')->whereNumber('partido');
    Route::post('/partidos/{partido}/fold', [FoldController::class, 'agregar'])->name('apuestas.fold.agregar')->whereNumber('partido');
    Route::get('/apuestas/fold', [FoldController::class, 'index'])->name('apuestas.fold');
    Route::post('/apuestas/fold/sin-pronostico', [FoldController::class, 'agregarSinPronostico'])->name('apuestas.fold.sin_pronostico');
    Route::post('/apuestas/fold/anotar', [FoldController::class, 'anotar'])->name('apuestas.fold.anotar');
    Route::delete('/apuestas/fold/{clave}/{indice}', [FoldController::class, 'quitarCondicion'])->name('apuestas.fold.quitar_condicion')->whereNumber('indice');
    Route::delete('/apuestas/fold/{clave}', [FoldController::class, 'quitar'])->name('apuestas.fold.quitar');
    Route::delete('/apuestas/fold', [FoldController::class, 'vaciar'])->name('apuestas.fold.vaciar');
    Route::get('/apuestas/real/nueva', [ApuestasController::class, 'crearManual'])->name('apuestas.manual');
    Route::post('/apuestas/real', [ApuestasController::class, 'guardarManual'])->name('apuestas.manual.guardar');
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
    Route::post('/partidos/{partido}/bajas', [BajasController::class, 'store'])->name('partidos.bajas.store')->whereNumber('partido');
    Route::delete('/partidos/{partido}/bajas/{baja}', [BajasController::class, 'destroy'])->name('partidos.bajas.destroy')->whereNumber(['partido', 'baja']);
    Route::delete('/partidos/{partido}/dudas/{duda}', [BajasController::class, 'quitarDuda'])->name('partidos.dudas.destroy')->whereNumber(['partido', 'duda']);
    Route::post('/partidos/{partido}/bajas-revisadas', [BajasController::class, 'revisadas'])->name('partidos.bajas.revisadas')->whereNumber('partido');
});

require __DIR__.'/auth.php';
