<?php

namespace App\Console\Commands;

use App\Models\Agente;
use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Importa un agente exportado con agentes:exportar en la cuenta de una empresa (por ejemplo, de local a producción).
 *
 * - La plantilla se busca por nombre: si existe se actualiza, si no se crea.
 * - La copia de la empresa se crea o se actualiza (una por plantilla y cuenta) y queda APAGADA: se enciende desde /agentes.
 * - El número es el de WhatsApp conectado de la empresa (o --instancia si tiene varios).
 * - Los eventos de la copia se reemplazan por los del archivo.
 *
 * Sin --confirmar solo muestra lo que haría (no escribe nada).
 */
class ImportarAgente extends Command
{
    protected $signature = 'agentes:importar {archivo : JSON de agentes:exportar}
        {--cuenta= : id, nombre o correo del administrador de la empresa, o nombre de su número}
        {--instancia= : instancia del número donde responderá (si la empresa tiene varios conectados)}
        {--confirmar : escribe los cambios; sin esto solo simula}';

    protected $description = 'Importa un agente (plantilla, configuración y eventos) en la cuenta de una empresa';

    public function handle(): int
    {
        $datos = json_decode((string) @file_get_contents($this->argument('archivo')), true);
        if (! is_array($datos) || empty($datos['plantilla']['nombre']) || ! isset($datos['copia'])) {
            $this->error('El archivo no es un export de agentes:exportar.');

            return self::FAILURE;
        }

        $cuenta = $this->cuenta((string) $this->option('cuenta'));
        if (! $cuenta) {
            return self::FAILURE;
        }
        $dispositivo = $this->dispositivo($cuenta);
        if (! $dispositivo) {
            return self::FAILURE;
        }

        $plantilla = Agente::where('nombre', $datos['plantilla']['nombre'])->first();
        $copia = $plantilla ? AgenteCuenta::where('id_agente', $plantilla->id)->where('id_cuenta', $cuenta->id)->first() : null;

        $this->table(['', ''], [
            ['Empresa', "#{$cuenta->id} {$cuenta->name} <{$cuenta->email}>"],
            ['Número', ($dispositivo->nombre_perfil ?: '—').' · +'.($dispositivo->numero ?: '?')." ({$dispositivo->instancia}, {$dispositivo->estado_conexion})"],
            ['Plantilla', $datos['plantilla']['nombre'].($plantilla ? " (existe #{$plantilla->id}: se actualiza)" : ' (se crea)')],
            ['Agente de la empresa', ($datos['copia']['nombre'] ?? '').($copia ? " (existe #{$copia->id}: se actualiza)" : ' (se crea, apagado)')],
            ['Eventos', count($datos['eventos'] ?? []).' (reemplazan a los actuales)'],
            ['Admins del bot', implode(', ', $datos['copia']['admins'] ?? []) ?: '—'],
        ]);

        if (! $this->option('confirmar')) {
            $this->warn('Simulación: no se escribió nada. Vuelve a ejecutarlo con --confirmar.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($datos, $cuenta, $dispositivo, &$plantilla, &$copia) {
            $plantilla ??= new Agente;
            $plantilla->fill($datos['plantilla'])->save();

            $copia ??= new AgenteCuenta(['id_agente' => $plantilla->id, 'id_cuenta' => $cuenta->id, 'activo' => false, 'habilitado' => true]);
            $copia->fill($datos['copia'] + ['instancias' => []]);
            $copia->instancias = [$dispositivo->instancia];
            $copia->save();

            // Un número solo puede tener un agente: se le quita a los otros agentes de la cuenta.
            AgenteCuenta::where('id_cuenta', $cuenta->id)->where('id', '!=', $copia->id)->get()
                ->each(fn (AgenteCuenta $o) => $o->update(['instancias' => array_values(array_diff($o->instancias ?? [], [$dispositivo->instancia]))]));

            $copia->eventos()->delete();
            foreach ($datos['eventos'] ?? [] as $e) {
                AgenteEvento::create($e + ['id_agente_cuenta' => $copia->id]);
            }
        });

        $this->info("Listo: agente #{$copia->id} «{$copia->nombre}» en la cuenta #{$cuenta->id}, apagado. Revísalo y enciéndelo en /agentes.");

        return self::SUCCESS;
    }

    private function cuenta(string $buscar): ?User
    {
        if ($buscar === '') {
            $this->error('Indica la empresa con --cuenta (id, nombre, correo o nombre del número).');

            return null;
        }

        $admins = User::whereNull('id_cuenta')->where('es_super_admin', false);
        $encontradas = ctype_digit($buscar)
            ? (clone $admins)->whereKey((int) $buscar)->get()
            : (clone $admins)->where(fn ($q) => $q->where('name', 'ilike', "%{$buscar}%")->orWhere('email', 'ilike', "%{$buscar}%")
                ->orWhereIn('id', Dispositivos::where('nombre_perfil', 'ilike', "%{$buscar}%")->select('id_usuario')))->get();

        if ($encontradas->count() === 1) {
            return $encontradas->first();
        }
        $this->error($encontradas->isEmpty() ? "No hay ninguna empresa que coincida con «{$buscar}»." : 'Hay varias empresas que coinciden; usa --cuenta=<id>:');
        $encontradas->each(fn (User $u) => $this->line("  #{$u->id} {$u->name} <{$u->email}>"));

        return null;
    }

    private function dispositivo(User $cuenta): ?Dispositivos
    {
        $numeros = Dispositivos::whatsapp()->where('id_usuario', $cuenta->id)->orderBy('id')->get();
        if ($this->option('instancia')) {
            $d = $numeros->firstWhere('instancia', $this->option('instancia'));
            $d ?: $this->error('Esa instancia no es de la empresa.');

            return $d;
        }

        $conectados = $numeros->where('estado_conexion', 'open');
        $candidatos = $conectados->isNotEmpty() ? $conectados : $numeros;
        if ($candidatos->count() === 1) {
            return $candidatos->first();
        }
        $this->error($candidatos->isEmpty() ? 'La empresa no tiene números de WhatsApp.' : 'La empresa tiene varios números; usa --instancia=<instancia>:');
        $candidatos->each(fn ($d) => $this->line("  {$d->instancia}  {$d->nombre_perfil} +{$d->numero} ({$d->estado_conexion})"));

        return null;
    }
}
