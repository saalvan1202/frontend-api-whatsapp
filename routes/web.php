<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RolController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/dashboard', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
})->middleware(['auth', 'verified'])->name('welcome');

Route::get('/', [App\Http\Controllers\DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

use App\Http\Controllers\DispositivoController;

Route::get("/dispositivos", [DispositivoController::class, 'index'])->middleware(['auth', 'verified'])->name('dispositivos');
Route::post("/dispositivos", [DispositivoController::class, 'store'])->middleware(['auth', 'verified'])->name('dispositivos.store');

Route::get("/dispositivos/conectar", function () {
    return redirect()->route('dispositivos');
})->middleware(['auth', 'verified']);

Route::get("/dispositivos/conectar/{instanceName}", [DispositivoController::class, 'conectar'])->middleware(['auth', 'verified'])->name('dispositivos.conectar');
Route::get("/dispositivos/qr/{instanceName}", [DispositivoController::class, 'refreshQr'])->middleware(['auth', 'verified'])->name('dispositivos.qr');

Route::patch("/dispositivos/{instanceName}", [DispositivoController::class, 'update'])->middleware(['auth', 'verified'])->name('dispositivos.update');
Route::delete("/dispositivos/{instanceName}", [DispositivoController::class, 'destroy'])->middleware(['auth', 'verified'])->name('dispositivos.destroy');
Route::post("/dispositivos/{instanceName}/desconectar", [DispositivoController::class, 'desconectar'])->middleware(['auth', 'verified'])->name('dispositivos.desconectar');

use App\Http\Controllers\EstadoController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/estados', [EstadoController::class, 'index'])->name('estados');
    Route::post('/estados', [EstadoController::class, 'store'])->name('estados.store');
    Route::get('/estados/{estado}/media', [EstadoController::class, 'media'])->name('estados.media');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/roles', [RolController::class, 'index'])->name('roles');
    Route::get('/api-docs', function () {
        return Inertia::render('ApiDocs', [
            'apiBaseUrl' => config('services.whatsapp.url'),
            // Dispositivos del usuario para el probador (solo se puede probar con los propios).
            'instances' => App\Models\Dispositivos::where('id_usuario', auth()->id())
                ->orderBy('created_at')
                ->get(['instancia'])
                ->map(fn ($d) => ['instancia' => $d->instancia, 'nombre' => $d->instancia]),
        ]);
    })->middleware('verified')->name('api-docs');
    Route::post('/api-docs/probar', App\Http\Controllers\ApiTesterController::class)
        ->middleware(['verified', 'throttle:20,1'])
        ->name('api-docs.probar');
});

// Health check de Railway (railway.json → healthcheckPath): responde 200 si la app arranca.
Route::get('/up', fn () => response('ok', 200))->name('up');

require __DIR__ . '/auth.php';
