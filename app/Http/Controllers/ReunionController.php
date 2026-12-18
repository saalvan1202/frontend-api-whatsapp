<?php

namespace App\Http\Controllers;

use App\Models\Caso;
use App\Models\ChatAsignacion;
use App\Models\Reunion;
use App\Models\User;
use App\Services\Reuniones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Reuniones ya creadas (chat, CRM o Integraciones): listar las próximas de un chat y cambiarles la fecha.
 */
class ReunionController extends Controller
{
    /** Próximas reuniones de un chat (para cambiarles la fecha desde el chat). */
    public function delChat(Request $request, string $instancia)
    {
        $jid = $request->validate(['jid' => 'required|string|max:120'])['jid'];
        $user = Auth::user();
        $dispositivo = $user->dispositivosPermitidos()->where('instancia', $instancia)->firstOrFail();
        abort_unless($this->veChat($user, $instancia, $jid), 403);

        return response()->json(['reuniones' => Reunion::where('id_cuenta', $dispositivo->id_usuario)
            ->where('instancia', $instancia)->where('jid', $jid)->where('fin', '>', now())
            ->with('usuario:id,name,apellido_paterno')->orderBy('inicio')->limit(10)->get()->map->resumen()]);
    }

    /** Cambiar fecha, hora y duración. El enlace de Meet es el mismo; si se pide, se avisa al cliente. */
    public function update(Request $request, Reunion $reunion, Reuniones $reuniones)
    {
        $user = Auth::user();
        abort_unless($this->puedeEditar($user, $reunion), 403, 'No puedes cambiar esta reunión.');

        $data = $request->validate([
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'duracion' => 'required|integer|min:15|max:480',
            'avisar' => 'boolean',
            'mensaje' => 'nullable|string|max:1000',
        ]);

        try {
            $inicio = Reuniones::inicio($data['fecha'], $data['hora']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        try {
            $aviso = $reuniones->reprogramar($reunion, $user, $inicio, (int) $data['duracion'], (bool) ($data['avisar'] ?? false), $data['mensaje'] ?? null);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo cambiar la reunión: '.$e->getMessage()], 502);
        }

        return response()->json([
            'reunion' => $reunion->fresh('usuario')->resumen(),
            'nota' => $reunion->notaChat?->resumen(),
            'aviso' => $aviso,
        ]);
    }

    /**
     * De la misma cuenta y: el admin, quien la creó, quien trabaja el caso (gestiona o es el responsable)
     * o quien puede responder ese chat.
     */
    private function puedeEditar(User $user, Reunion $reunion): bool
    {
        if ($reunion->id_cuenta !== $user->cuentaId()) {
            return false;
        }
        if ($user->esAdmin() || $reunion->id_usuario === $user->id) {
            return true;
        }
        if ($reunion->id_caso) {
            $caso = Caso::visiblesPara($user)->whereKey($reunion->id_caso)->first();
            if ($caso && ($user->tienePermiso('crm.gestionar') || $caso->id_asignado === $user->id)) {
                return true;
            }
        }

        return $reunion->instancia && $reunion->jid && $user->tienePermiso('chats.responder')
            && $user->dispositivosPermitidos()->where('instancia', $reunion->instancia)->exists()
            && $this->veChat($user, $reunion->instancia, $reunion->jid);
    }

    private function veChat(User $user, string $instancia, string $jid): bool
    {
        return $user->tienePermiso('chats.todos')
            || ChatAsignacion::where('instancia', $instancia)->where('jid', $jid)->where('id_asignado', $user->id)->exists();
    }
}
