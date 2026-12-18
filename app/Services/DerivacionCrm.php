<?php

namespace App\Services;

use App\Models\Caso;
use App\Models\CrmAjuste;
use App\Models\Embudo;
use App\Models\User;

/**
 * Coordinador de entrada: recibe todos los casos que entran a la cola y los deriva o los resuelve él.
 * Cuando el caso se identifica (palabra clave o IA), según crm_ajustes.derivacion:
 *  - manual: queda con el coordinador (solo se le avisa en la campanita a qué embudo fue).
 *  - sugerir: la IA propone derivarlo al responsable del embudo; el coordinador acepta o descarta (chip en la tarjeta).
 *  - automatico: pasa solo al responsable del embudo (recibe el aviso de asignación).
 * Si el embudo no tiene responsable, o el responsable es el coordinador, se le avisa que el caso es para él.
 */
class DerivacionCrm
{
    public function __construct(private Crm $crm) {}

    /** Caso nuevo en la cola (o que volvió a ella): se asigna al coordinador y se le avisa. */
    public function alEntrar(Caso $caso, string $texto = ''): void
    {
        $coordinador = CrmAjuste::de($caso->id_cuenta)->coordinador();
        if ($coordinador && $caso->id_asignado !== $coordinador->id) {
            $caso->update(['id_asignado' => $coordinador->id]);
            $this->crm->evento($caso, null, 'asignado', "Responsable: {$coordinador->nombreCompleto()} (coordinador de entrada)", ['a' => $coordinador->id]);
            $this->crm->sincronizarChat($caso, null);
        }

        $caso->loadMissing('contacto');
        $quien = $caso->contacto?->etiqueta() ?? 'Un cliente';
        $texto = trim($texto);
        Notificar::caso(
            $coordinador ?? User::find($caso->id_cuenta),
            $caso,
            'caso_nuevo',
            "Caso nuevo · {$caso->codigo()}",
            $texto !== '' ? "{$quien}: «".mb_strimwidth($texto, 0, 140, '…').'»' : "{$quien} escribió.",
        );
    }

    /** El caso salió de la cola a un embudo (palabra clave o IA). */
    public function alClasificar(Caso $caso, Embudo $embudo): void
    {
        $ajustes = CrmAjuste::de($caso->id_cuenta);
        $coordinador = $ajustes->coordinador();
        // Ya lo tiene otra persona (no el coordinador): no se toca.
        if ($caso->id_asignado && $caso->id_asignado !== $coordinador?->id) {
            return;
        }
        $receptor = $coordinador ?? User::find($caso->id_cuenta);
        $responsable = $embudo->responsable();
        $resumen = "{$caso->titulo} · {$embudo->nombre}";

        if (! $responsable || $responsable->id === $coordinador?->id) {
            if ($coordinador) {
                Notificar::caso($coordinador, $caso, 'para_ti', "Este caso es para ti · {$caso->codigo()}", $resumen);
            }

            return;
        }

        switch ($ajustes->modoDerivacion()) {
            case 'automatico':
                $this->crm->asignar($caso, $responsable, null);
                if ($coordinador) {
                    Notificar::caso($coordinador, $caso, 'derivado', "Derivado a {$responsable->nombreCompleto()} · {$caso->codigo()}", $resumen, push: false);
                }
                break;

            case 'sugerir':
                $c = $caso->clasificacion ?? [];
                $c['derivar'] = ['id' => $responsable->id, 'nombre' => $responsable->nombreCompleto(), 'embudo' => $embudo->nombre, 'en' => now()->toIso8601String()];
                $caso->update(['clasificacion' => $c]);
                $this->crm->evento($caso, null, 'sugerencia', "La IA sugiere derivarlo a {$responsable->nombreCompleto()} (responsable de «{$embudo->nombre}»).", ['derivar' => $responsable->id]);
                Notificar::caso($receptor, $caso, 'derivar', "¿Derivar {$caso->codigo()} a {$responsable->nombreCompleto()}?", $resumen);
                break;

            default: // manual
                Notificar::caso($receptor, $caso, 'clasificado', "{$caso->codigo()} es de «{$embudo->nombre}»", $caso->titulo, push: false);
        }
    }

    /** El coordinador no acepta la sugerencia de a quién derivar. */
    public function descartarSugerencia(Caso $caso, User $autor): void
    {
        $c = $caso->clasificacion ?? [];
        $nombre = $c['derivar']['nombre'] ?? null;
        if (! $nombre) {
            return;
        }
        unset($c['derivar']);
        $caso->update(['clasificacion' => $c]);
        $this->crm->evento($caso, $autor, 'sugerencia', "No lo derivó a {$nombre}: lo atiende {$autor->nombreCompleto()}.");
    }
}
