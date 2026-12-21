<?php

use App\Http\Controllers\AgenteController;
use App\Http\Controllers\AgenteEventoController;
use App\Http\Controllers\Auth\InvitacionController;
use App\Http\Controllers\Auth\VerificacionSesionController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ContactoController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispositivoController;
use App\Http\Controllers\EmbudoController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\IntegracionController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReunionController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\SuperAdmin\AgenteController as SuperAgenteController;
use App\Http\Controllers\SuperAdmin\CanalController;
use App\Http\Controllers\SuperAdmin\PanelController;
use App\Http\Controllers\SuperAdmin\UsuarioController as SuperUsuarioController;
use App\Http\Controllers\SuperAdmin\WabaController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Todas pasan por el middleware SesionVerificada (grupo web): con sesión iniciada exige usuario activo y
| sesión validada con el código OTP. `admin` = solo el administrador de la cuenta (a un colaborador lo manda al chat).
|
*/

// ───── Validación de la sesión (OTP por correo) e invitaciones ─────

Route::middleware('auth')->group(function () {
    Route::get('/verificar-sesion', [VerificacionSesionController::class, 'mostrar'])->name('verificacion.mostrar');
    Route::post('/verificar-sesion', [VerificacionSesionController::class, 'verificar'])->middleware('throttle:10,1')->name('verificacion.verificar');
    Route::post('/verificar-sesion/reenviar', [VerificacionSesionController::class, 'reenviar'])->middleware('throttle:5,1')->name('verificacion.reenviar');
    Route::post('/verificar-sesion/correo', [VerificacionSesionController::class, 'registrarCorreo'])->middleware('throttle:5,1')->name('verificacion.correo');
});

Route::get('/invitacion/{token}', [InvitacionController::class, 'mostrar'])->name('invitacion.mostrar');
Route::post('/invitacion/{token}', [InvitacionController::class, 'aceptar'])->middleware('throttle:10,1')->name('invitacion.aceptar');

// ───── Solo el administrador de la cuenta ─────

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/dashboard', function () {
        return Inertia::render('Welcome', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'laravelVersion' => Application::VERSION,
            'phpVersion' => PHP_VERSION,
        ]);
    })->name('welcome');

    Route::get('/dispositivos', [DispositivoController::class, 'index'])->name('dispositivos');
    Route::post('/dispositivos', [DispositivoController::class, 'store'])->name('dispositivos.store');
    Route::get('/dispositivos/conectar', fn () => redirect()->route('dispositivos'));
    Route::get('/dispositivos/conectar/{instanceName}', [DispositivoController::class, 'conectar'])->name('dispositivos.conectar');
    Route::get('/dispositivos/qr/{instanceName}', [DispositivoController::class, 'refreshQr'])->name('dispositivos.qr');
    Route::get('/dispositivos/estado/{instanceName}', [DispositivoController::class, 'estado'])->name('dispositivos.estado');
    Route::patch('/dispositivos/{instanceName}', [DispositivoController::class, 'update'])->name('dispositivos.update');
    Route::delete('/dispositivos/{instanceName}', [DispositivoController::class, 'destroy'])->name('dispositivos.destroy');
    Route::post('/dispositivos/{instanceName}/desconectar', [DispositivoController::class, 'desconectar'])->name('dispositivos.desconectar');

    Route::get('/estados', [EstadoController::class, 'index'])->name('estados');
    Route::post('/estados', [EstadoController::class, 'store'])->name('estados.store');
    Route::get('/estados/{estado}/media', [EstadoController::class, 'media'])->name('estados.media');

    // Equipo: áreas (roles) y colaboradores.
    Route::get('/roles', [RolController::class, 'index'])->name('roles');
    Route::post('/roles', [RolController::class, 'store'])->name('roles.store');
    Route::patch('/roles/{rol}', [RolController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{rol}', [RolController::class, 'destroy'])->name('roles.destroy');

    Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios');
    Route::post('/usuarios', [UsuarioController::class, 'store'])->middleware('throttle:20,1')->name('usuarios.store');
    Route::patch('/usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
    Route::post('/usuarios/{usuario}/reenviar', [UsuarioController::class, 'reenviar'])->middleware('throttle:10,1')->name('usuarios.reenviar');
    Route::delete('/usuarios/{usuario}', [UsuarioController::class, 'destroy'])->name('usuarios.destroy');

    // Integraciones de la cuenta: Google (Calendar + Meet) para crear reuniones desde el chat.
    Route::get('/integraciones', [IntegracionController::class, 'index'])->name('integraciones');
    Route::get('/integraciones/google/conectar', [IntegracionController::class, 'conectarGoogle'])->middleware('throttle:10,1')->name('integraciones.google.conectar');
    Route::get('/integraciones/google/callback', [IntegracionController::class, 'callbackGoogle'])->middleware('throttle:10,1')->name('integraciones.google.callback');
    Route::delete('/integraciones/google', [IntegracionController::class, 'desconectarGoogle'])->name('integraciones.google.desconectar');
    Route::get('/integraciones/instagram/conectar', [IntegracionController::class, 'conectarInstagram'])->middleware('throttle:10,1')->name('integraciones.instagram.conectar');
    Route::get('/integraciones/instagram/callback', [IntegracionController::class, 'callbackInstagram'])->middleware('throttle:10,1')->name('integraciones.instagram.callback');
    Route::delete('/integraciones/instagram/{instancia}', [IntegracionController::class, 'desconectarInstagram'])->name('integraciones.instagram.desconectar');

    // Agentes de IA que la plataforma le asignó a la cuenta: los personaliza la empresa.
    Route::get('/agentes', [AgenteController::class, 'index'])->name('agentes');
    Route::get('/agentes/{agente}', [AgenteController::class, 'show'])->name('agentes.show');
    Route::patch('/agentes/{agente}', [AgenteController::class, 'update'])->name('agentes.update');
    Route::patch('/agentes/{agente}/activo', [AgenteController::class, 'activar'])->name('agentes.activar');
    Route::post('/agentes/{agente}/documentos', [AgenteController::class, 'subirDocumento'])->middleware('throttle:20,1')->name('agentes.documentos.store');
    Route::delete('/agentes/{agente}/documentos/{documento}', [AgenteController::class, 'eliminarDocumento'])->name('agentes.documentos.destroy');
    Route::get('/agentes/{agente}/estadisticas', [AgenteController::class, 'estadisticas'])->name('agentes.estadisticas');
    Route::get('/agentes/{agente}/registros', [AgenteController::class, 'registros'])->name('agentes.registros');
    Route::post('/agentes/{agente}/probar', [AgenteController::class, 'probar'])->middleware('throttle:20,1')->name('agentes.probar');
    // Eventos del agente (capacidad "eventos"): inscritos, Excel y recordatorios.
    Route::post('/agentes/{agente}/eventos', [AgenteEventoController::class, 'store'])->name('agentes.eventos.store');
    Route::patch('/agentes/{agente}/eventos/{evento}', [AgenteEventoController::class, 'update'])->name('agentes.eventos.update');
    Route::delete('/agentes/{agente}/eventos/{evento}', [AgenteEventoController::class, 'destroy'])->name('agentes.eventos.destroy');
    Route::get('/agentes/{agente}/eventos/{evento}/inscritos', [AgenteEventoController::class, 'inscritos'])->name('agentes.eventos.inscritos');
    Route::post('/agentes/{agente}/eventos/{evento}/inscritos', [AgenteEventoController::class, 'inscribir'])->name('agentes.eventos.inscribir');
    Route::delete('/agentes/{agente}/inscripciones/{inscripcion}', [AgenteEventoController::class, 'quitarInscripcion'])->name('agentes.inscripciones.destroy');
    Route::get('/agentes/{agente}/inscripciones/excel', [AgenteEventoController::class, 'excel'])->name('agentes.inscripciones.excel');
    Route::post('/agentes/{agente}/recordatorios', [AgenteEventoController::class, 'programar'])->name('agentes.recordatorios.store');
    Route::delete('/agentes/{agente}/recordatorios/{recordatorio}', [AgenteEventoController::class, 'cancelarRecordatorio'])->name('agentes.recordatorios.destroy');

    Route::get('/api-docs', function () {
        return Inertia::render('ApiDocs', [
            'apiBaseUrl' => config('services.whatsapp.url'),
            // Dispositivos del usuario para el probador (solo se puede probar con los propios).
            'instances' => App\Models\Dispositivos::where('id_usuario', auth()->id())
                ->orderBy('created_at')
                ->get(['instancia'])
                ->map(fn ($d) => ['instancia' => $d->instancia, 'nombre' => $d->instancia]),
        ]);
    })->name('api-docs');
    Route::post('/api-docs/probar', App\Http\Controllers\ApiTesterController::class)
        ->middleware('throttle:20,1')
        ->name('api-docs.probar');
});

// ───── Super admin de la plataforma ─────

Route::middleware(['auth', 'verified', 'superadmin'])->prefix('super')->name('super.')->group(function () {
    Route::get('/', [PanelController::class, 'index'])->name('panel');
    Route::post('/importar-uso', [PanelController::class, 'importar'])->middleware('throttle:3,1')->name('importar');

    Route::get('/usuarios', [SuperUsuarioController::class, 'index'])->name('usuarios');
    Route::patch('/usuarios/{usuario}/estado', [SuperUsuarioController::class, 'estado'])->name('usuarios.estado');
    Route::post('/usuarios/{usuario}/confirmacion', [SuperUsuarioController::class, 'confirmacion'])->middleware('throttle:10,1')->name('usuarios.confirmacion');

    Route::get('/canales', [CanalController::class, 'index'])->name('canales');
    Route::post('/canales/correo', [CanalController::class, 'store'])->name('canales.store');
    Route::patch('/canales/correo/{canal}', [CanalController::class, 'update'])->name('canales.update');
    Route::delete('/canales/correo/{canal}', [CanalController::class, 'destroy'])->name('canales.destroy');
    Route::post('/canales/correo/activar', [CanalController::class, 'activar'])->name('canales.activar');
    Route::post('/canales/correo/{canal}/probar', [CanalController::class, 'probar'])->middleware('throttle:10,1')->name('canales.probar');
    Route::post('/canales/whatsapp/probar', [CanalController::class, 'probarWhatsapp'])->middleware('throttle:10,1')->name('canales.whatsapp.probar');

    Route::get('/waba', [WabaController::class, 'index'])->name('waba');
    Route::post('/waba', [WabaController::class, 'store'])->name('waba.store');
    Route::patch('/waba/{cuenta}', [WabaController::class, 'update'])->name('waba.update');
    Route::delete('/waba/{cuenta}', [WabaController::class, 'destroy'])->name('waba.destroy');
    Route::get('/waba/{cuenta}/datos', [WabaController::class, 'datos'])->name('waba.datos');
    Route::get('/waba/{cuenta}/numeros/{numero}/perfil', [WabaController::class, 'perfil'])->name('waba.perfil');
    Route::get('/waba/{cuenta}/plantillas', [WabaController::class, 'plantillas'])->name('waba.plantillas');
    Route::post('/waba/{cuenta}/plantillas', [WabaController::class, 'crearPlantilla'])->middleware('throttle:20,1')->name('waba.plantillas.store');
    Route::delete('/waba/{cuenta}/plantillas', [WabaController::class, 'eliminarPlantilla'])->name('waba.plantillas.destroy');

    Route::get('/agentes', [SuperAgenteController::class, 'index'])->name('agentes');
    Route::post('/agentes', [SuperAgenteController::class, 'store'])->name('agentes.store');
    Route::patch('/agentes/{agente}', [SuperAgenteController::class, 'update'])->name('agentes.update');
    Route::delete('/agentes/{agente}', [SuperAgenteController::class, 'destroy'])->name('agentes.destroy');
    Route::post('/agentes-asignados', [SuperAgenteController::class, 'asignar'])->name('agentes.asignar');
    Route::patch('/agentes-asignados/{asignacion}', [SuperAgenteController::class, 'habilitar'])->name('agentes.habilitar');
    Route::delete('/agentes-asignados/{asignacion}', [SuperAgenteController::class, 'quitar'])->name('agentes.quitar');
});

// ───── CRM: admin y colaboradores con permiso (cada acción revisa crm.ver / crm.gestionar / embudos.configurar) ─────

Route::middleware(['auth', 'verified'])->prefix('crm')->name('crm')->group(function () {
    Route::get('/', [CrmController::class, 'index']);
    Route::post('/casos', [CrmController::class, 'store'])->middleware('throttle:60,1')->name('.casos.store');
    Route::get('/casos/{caso}', [CrmController::class, 'show'])->name('.casos.show');
    Route::patch('/casos/{caso}', [CrmController::class, 'update'])->name('.casos.update');
    Route::post('/casos/{caso}/mover', [CrmController::class, 'mover'])->name('.casos.mover');
    Route::post('/casos/{caso}/ubicar', [CrmController::class, 'ubicar'])->name('.casos.ubicar');
    Route::post('/casos/{caso}/descartar', [CrmController::class, 'descartar'])->name('.casos.descartar');
    Route::post('/casos/{caso}/restaurar', [CrmController::class, 'restaurar'])->name('.casos.restaurar');
    Route::delete('/casos/{caso}/sugerencia', [CrmController::class, 'descartarSugerencia'])->name('.casos.sugerencia');
    Route::delete('/casos/{caso}/derivacion', [CrmController::class, 'descartarDerivacion'])->name('.casos.derivacion');
    Route::post('/casos/{caso}/reunion', [CrmController::class, 'reunion'])->middleware('throttle:20,1')->name('.casos.reunion');
    Route::patch('/casos/{caso}/contacto', [CrmController::class, 'renombrarContacto'])->name('.casos.contacto');
    Route::post('/casos/{caso}/reunion/omitir', [CrmController::class, 'omitirReunion'])->name('.casos.reunion.omitir');
    Route::post('/casos/{caso}/notas', [CrmController::class, 'nota'])->middleware('throttle:60,1')->name('.casos.nota');
    Route::delete('/casos/{caso}', [CrmController::class, 'destroy'])->name('.casos.destroy');
    Route::get('/chat/{instancia}', [CrmController::class, 'chat'])->name('.chat');

    Route::get('/configuracion', [EmbudoController::class, 'configuracion'])->name('.configuracion');
    // Dirección antigua de la configuración de embudos (enlaces guardados).
    Route::get('/embudos', fn () => redirect()->route('crm.configuracion'))->name('.embudos');
    Route::post('/embudos', [EmbudoController::class, 'store'])->name('.embudos.store');
    Route::put('/embudos/{embudo}', [EmbudoController::class, 'update'])->name('.embudos.update');
    Route::delete('/embudos/{embudo}', [EmbudoController::class, 'destroy'])->name('.embudos.destroy');
    Route::post('/embudos/{embudo}/mensaje-ia', [EmbudoController::class, 'mensajeIa'])->middleware('throttle:20,1')->name('.embudos.mensaje-ia');
    Route::patch('/ajustes', [EmbudoController::class, 'ajustes'])->name('.ajustes');
});

// ───── Chat: admin y colaboradores (cada acción revisa número, chat y permisos) ─────

Route::middleware(['auth', 'verified'])->prefix('chat')->name('chat')->group(function () {
    Route::get('/', [ChatController::class, 'index']);
    Route::get('/stickers/archivo/{archivo}', [ChatController::class, 'stickerArchivo'])->name('.stickers.archivo');
    Route::delete('/stickers/{archivo}', [ChatController::class, 'stickerEliminar'])->name('.stickers.eliminar');

    Route::prefix('{instancia}')->group(function () {
        Route::get('/chats', [ChatController::class, 'chats'])->name('.chats');
        Route::get('/contactos', [ChatController::class, 'contactos'])->name('.contactos');
        Route::get('/mensajes', [ChatController::class, 'mensajes'])->name('.mensajes');
        Route::get('/vista-previa', [ChatController::class, 'vistaPrevia'])->middleware('throttle:120,1')->name('.vista-previa');
        Route::get('/novedades', [ChatController::class, 'novedades'])->name('.novedades');
        Route::post('/leer', [ChatController::class, 'leer'])->name('.leer');
        Route::post('/enviar', [ChatController::class, 'enviar'])->middleware('throttle:60,1')->name('.enviar');
        Route::post('/reaccionar', [ChatController::class, 'reaccionar'])->middleware('throttle:60,1')->name('.reaccionar');
        Route::get('/media/{id}', [ChatController::class, 'media'])->name('.media');
        Route::get('/stickers', [ChatController::class, 'stickers'])->name('.stickers');
        Route::post('/stickers', [ChatController::class, 'stickerGuardar'])->name('.stickers.guardar');
        Route::get('/estados', [ChatController::class, 'estados'])->name('.estados');
        Route::post('/estados/leer', [ChatController::class, 'leerEstados'])->name('.estados.leer');
        Route::post('/derivar', [ChatController::class, 'derivar'])->name('.derivar');
        Route::post('/resolver', [ChatController::class, 'resolver'])->name('.resolver');
        Route::post('/notas', [ChatController::class, 'nota'])->middleware('throttle:60,1')->name('.notas');
        Route::patch('/contacto', [ChatController::class, 'renombrarContacto'])->name('.contacto');
        Route::post('/reuniones', [ChatController::class, 'reunion'])->middleware('throttle:20,1')->name('.reuniones');
        Route::get('/reuniones', [ReunionController::class, 'delChat'])->name('.reuniones.lista');
        Route::post('/reuniones/{reunion}/enviar', [ChatController::class, 'enviarReunion'])->middleware('throttle:30,1')->name('.reuniones.enviar');
    });
});

// Contactos de la cuenta (permiso contactos.ver; sin ver todos los casos, solo los suyos).
Route::middleware(['auth', 'verified'])->prefix('contactos')->name('contactos')->group(function () {
    Route::get('/', [ContactoController::class, 'index']);
    Route::get('/{contacto}', [ContactoController::class, 'show'])->name('.show');
    Route::patch('/{contacto}', [ContactoController::class, 'update'])->middleware('throttle:60,1')->name('.update');
});

// Reuniones de Google Meet ya creadas: cambiar la fecha (chat, CRM o Integraciones; revisa quién puede).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::patch('/reuniones/{reunion}', [ReunionController::class, 'update'])->middleware('throttle:20,1')->name('reuniones.update');
});

// Notificaciones de cada persona: campanita del panel y push al celular / computadora.
Route::middleware(['auth', 'verified'])->prefix('notificaciones')->name('notificaciones')->group(function () {
    Route::get('/', [NotificacionController::class, 'index']);
    Route::post('/leer', [NotificacionController::class, 'leerTodas'])->name('.leer-todas');
    Route::post('/{id}/leer', [NotificacionController::class, 'leer'])->name('.leer');
    Route::post('/push', [NotificacionController::class, 'suscribir'])->middleware('throttle:20,1')->name('.push');
    Route::delete('/push', [NotificacionController::class, 'desuscribir'])->name('.push.borrar');
    Route::post('/push/prueba', [NotificacionController::class, 'probar'])->middleware('throttle:5,1')->name('.push.prueba');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Health check de Railway (railway.json → healthcheckPath): responde 200 si la app arranca.
Route::get('/up', fn () => response('ok', 200))->name('up');

require __DIR__.'/auth.php';
