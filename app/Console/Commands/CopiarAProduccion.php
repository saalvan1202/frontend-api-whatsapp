<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Copia una o más cuentas (usuarios, equipo y CRM) de esta base a otra (p. ej. producción en Railway).
 * Uso de una sola vez, en dos fases:
 *   usuarios: super admin / admins que falten, áreas y colaboradores (mismos IDs y contraseñas).
 *   casos:    contactos, embudos, etapas, casos, historial, chats, reuniones y ajustes de la cola. Los números
 *             deben estar ya conectados en el destino: cada dispositivo se busca por su número de teléfono y se
 *             reemplaza su instancia.
 * Sin --ejecutar solo muestra lo que haría. Los IDs de usuarios, áreas, embudos, etapas y casos se conservan
 * (el JSON de casos/etapas/eventos los referencia); el destino no debe tener esos IDs ocupados.
 */
class CopiarAProduccion extends Command
{
    protected $signature = 'crm:copiar-a-produccion
        {fase : usuarios | casos}
        {--url= : URL de la base destino (postgresql://...)}
        {--cuentas=1,10 : IDs (locales) de las cuentas a copiar}
        {--ejecutar : Escribir en el destino (sin esto solo simula)}';

    protected $description = 'Copia cuentas (equipo y CRM) de la base local a otra base, p. ej. producción';

    private Connection $origen;

    private Connection $destino;

    private array $cuentas;

    public function handle(): int
    {
        $url = (string) $this->option('url');
        if (! str_starts_with($url, 'postgres')) {
            $this->error('Falta --url=postgresql://... de la base destino.');

            return self::FAILURE;
        }

        config(['database.connections.destino' => array_merge(config('database.connections.pgsql'), ['url' => $url])]);
        $this->origen = DB::connection();
        $this->destino = DB::connection('destino');
        $this->cuentas = array_map('intval', explode(',', (string) $this->option('cuentas')));

        $this->info('Origen: '.$this->origen->getDatabaseName().'  →  Destino: '.$this->destino->getDatabaseName().' ('.parse_url($url, PHP_URL_HOST).')');
        $this->line($this->option('ejecutar') ? '<fg=red>Modo EJECUTAR: se escribirá en el destino.</>' : '<fg=yellow>Simulación: no se escribe nada (usa --ejecutar).</>');

        try {
            $this->destino->beginTransaction();
            $ok = match ($this->argument('fase')) {
                'usuarios' => $this->usuarios(),
                'casos' => $this->casos(),
                default => $this->fallo('Fase desconocida: usa "usuarios" o "casos".'),
            };

            if ($ok && $this->option('ejecutar')) {
                $this->destino->commit();
                $this->info('Listo: cambios guardados en el destino.');
            } else {
                $this->destino->rollBack();
                if ($ok) {
                    $this->line('Simulación terminada sin errores (nada guardado).');
                }
            }

            return $ok ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            if ($this->destino->transactionLevel() > 0) {
                $this->destino->rollBack();
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    // ── Fase 1 ──────────────────────────────────────────────────────────────────────────────

    private function usuarios(): bool
    {
        $admins = $this->origen->table('users')->whereIn('id', $this->cuentas)->orderBy('id')->get();
        $roles = $this->origen->table('roles')->whereIn('id_cuenta', $this->cuentas)->orderBy('id')->get();
        $equipo = $this->origen->table('users')->whereIn('id_cuenta', $this->cuentas)->orderBy('id')->get();

        foreach ([...$admins, ...$equipo] as $u) {
            if (! $this->copiarUsuario($u)) {
                return false;
            }
        }

        foreach ($roles as $r) {
            $existe = $this->destino->table('roles')->find($r->id);
            if ($existe && ($existe->id_cuenta != $r->id_cuenta || $existe->nombre !== $r->nombre)) {
                return $this->fallo("El área #{$r->id} ya existe en el destino con otros datos.");
            }
            if (! $existe) {
                $this->destino->table('roles')->insert((array) $r);
                $this->line("  + área #{$r->id} {$r->nombre}");
            }
        }

        // Los colaboradores se insertan sin área (la FK pide el área primero) y se completa aquí.
        foreach ($equipo as $u) {
            $this->destino->table('users')->where('id', $u->id)->update(['id_rol' => $u->id_rol]);
        }

        $this->secuencias(['users', 'roles']);

        return true;
    }

    private function copiarUsuario(object $u): bool
    {
        $porId = $this->destino->table('users')->find($u->id);
        $porCorreo = $this->destino->table('users')->where('email', $u->email)->first();

        if ($porId && $porId->email === $u->email) {
            $this->line("  = usuario #{$u->id} {$u->email} (ya existe)");

            return true;
        }
        if ($porId) {
            return $this->fallo("El ID de usuario #{$u->id} está ocupado en el destino por {$porId->email}.");
        }
        if ($porCorreo) {
            return $this->fallo("{$u->email} ya existe en el destino con otro ID (#{$porCorreo->id}).");
        }
        if ($u->usuario && $this->destino->table('users')->where('usuario', $u->usuario)->exists()) {
            return $this->fallo("El nombre de usuario \"{$u->usuario}\" ya existe en el destino.");
        }

        $fila = (array) $u;
        $fila['id_rol'] = null;
        $this->destino->table('users')->insert($fila);
        $this->line("  + usuario #{$u->id} {$u->email}".($u->es_super_admin ? ' (super admin)' : ''));

        return true;
    }

    // ── Fase 2 ──────────────────────────────────────────────────────────────────────────────

    private function casos(): bool
    {
        foreach ($this->cuentas as $c) {
            if (! $this->destino->table('users')->find($c)) {
                return $this->fallo("La cuenta #{$c} no existe en el destino: corre primero la fase usuarios.");
            }
        }

        // Instancias: cada número local → el dispositivo conectado en el destino con ese número.
        $instancias = $this->origen->table('casos')->whereIn('id_cuenta', $this->cuentas)->distinct()->pluck('instancia')->filter()->values();
        $mapa = [];
        $dispositivos = [];
        foreach ($instancias as $inst) {
            $local = $this->origen->table('dispositivos')->where('instancia', $inst)->first();
            if (! $local?->numero) {
                return $this->fallo("El dispositivo local {$inst} no tiene número guardado.");
            }
            $remoto = $this->destino->table('dispositivos')->where('numero', $local->numero)->where('id_usuario', $local->id_usuario)->first();
            if (! $remoto) {
                return $this->fallo("El número {$local->numero} (cuenta #{$local->id_usuario}) aún no está conectado en el destino.");
            }
            $mapa[$inst] = $remoto->instancia;
            $dispositivos[$local->id] = $remoto->id;
            $this->line("  número {$local->numero}: {$inst} → {$remoto->instancia}");
        }

        // Contactos: si el webhook ya creó el contacto en el destino se reutiliza; si no, se inserta.
        $contactos = [];
        foreach ($this->origen->table('contactos')->whereIn('id_cuenta', $this->cuentas)->orderBy('id')->get() as $c) {
            $existe = $this->destino->table('contactos')->where('id_cuenta', $c->id_cuenta)->where('jid', $c->jid)->first();
            if ($existe) {
                $contactos[$c->id] = $existe->id;
                if ($c->nombre_editado_en || (! $existe->nombre && $c->nombre)) {
                    $this->destino->table('contactos')->where('id', $existe->id)->update(array_filter([
                        'nombre' => $c->nombre, 'nombre_editado_en' => $c->nombre_editado_en, 'telefono' => $existe->telefono ?: $c->telefono, 'correo' => $existe->correo ?: $c->correo,
                    ], fn ($v) => $v !== null));
                }

                continue;
            }
            $fila = (array) $c;
            unset($fila['id']);
            $contactos[$c->id] = $this->destino->table('contactos')->insertGetId($fila);
        }
        $this->line('  contactos: '.count($contactos));

        // Embudos, etapas y casos conservan su ID (el JSON los referencia).
        $embudos = $this->origen->table('embudos')->whereIn('id_cuenta', $this->cuentas)->orderBy('id')->get();
        $etapas = $this->origen->table('etapas')->whereIn('id_embudo', $embudos->pluck('id'))->orderBy('id')->get();
        $casos = $this->origen->table('casos')->whereIn('id_cuenta', $this->cuentas)->orderBy('id')->get();

        foreach (['embudos' => $embudos, 'etapas' => $etapas, 'casos' => $casos] as $tabla => $filas) {
            $ocupados = $this->destino->table($tabla)->whereIn('id', $filas->pluck('id'))->pluck('id');
            if ($ocupados->isNotEmpty()) {
                return $this->fallo("En el destino ya hay {$tabla} con los IDs ".$ocupados->implode(', ').'. ¿Ya se copiaron?');
            }
        }
        $numeros = $this->destino->table('casos')->whereIn('id_cuenta', $this->cuentas)->pluck('numero');
        if ($numeros->isNotEmpty()) {
            return $this->fallo('El destino ya tiene casos en estas cuentas (números '.$numeros->implode(', ').').');
        }

        $this->insertar('embudos', $embudos);
        $this->insertar('etapas', $etapas);
        $this->insertar('casos', $casos->map(function ($c) use ($mapa, $contactos) {
            $c->instancia = $mapa[$c->instancia] ?? $c->instancia;
            $c->id_contacto = $c->id_contacto ? ($contactos[$c->id_contacto] ?? null) : null;

            return $c;
        }));

        $eventos = $this->origen->table('caso_eventos')->whereIn('id_caso', $casos->pluck('id'))->orderBy('id')->get();
        $this->insertar('caso_eventos', $eventos, sinId: true);

        // Ajustes de la cola: reemplazan los del destino si ya se crearon.
        foreach ($this->origen->table('crm_ajustes')->whereIn('id_cuenta', $this->cuentas)->get() as $a) {
            $fila = (array) $a;
            unset($fila['id']);
            $this->destino->table('crm_ajustes')->updateOrInsert(['id_cuenta' => $a->id_cuenta], $fila);
        }
        $this->line('  ajustes de la cola: copiados');

        // Chats: asignaciones, notas/eventos y no leídos (por instancia nueva).
        foreach (['chat_asignaciones', 'chat_notas', 'chat_lecturas'] as $tabla) {
            $filas = $this->origen->table($tabla)->whereIn('instancia', array_keys($mapa))->orderBy('id')->get()
                ->map(function ($f) use ($mapa) {
                    $f->instancia = $mapa[$f->instancia];

                    return $f;
                });
            $this->insertar($tabla, $filas, sinId: true, ignorar: $tabla !== 'chat_notas');
        }

        $reuniones = $this->origen->table('reuniones')->whereIn('id_cuenta', $this->cuentas)->orderBy('id')->get()
            ->map(function ($r) use ($mapa) {
                $r->instancia = $mapa[$r->instancia] ?? $r->instancia;

                return $r;
            });
        $this->insertar('reuniones', $reuniones, sinId: true);

        // Acceso de los colaboradores a los números.
        $accesos = 0;
        foreach ($this->origen->table('dispositivo_usuario')->whereIn('id_dispositivo', array_keys($dispositivos))->get() as $a) {
            $accesos += $this->destino->table('dispositivo_usuario')->insertOrIgnore([
                'id_dispositivo' => $dispositivos[$a->id_dispositivo], 'id_usuario' => $a->id_usuario, 'created_at' => $a->created_at, 'updated_at' => $a->updated_at,
            ]);
        }
        $this->line("  accesos a números: {$accesos}");

        $this->secuencias(['contactos', 'embudos', 'etapas', 'casos', 'caso_eventos', 'crm_ajustes', 'chat_asignaciones', 'chat_notas', 'chat_lecturas', 'reuniones', 'dispositivo_usuario']);

        return true;
    }

    private function insertar(string $tabla, $filas, bool $sinId = false, bool $ignorar = false): void
    {
        $n = 0;
        foreach ($filas->chunk(200) as $lote) {
            $datos = $lote->map(function ($f) use ($sinId) {
                $f = (array) $f;
                if ($sinId) {
                    unset($f['id']);
                }

                return $f;
            })->values()->all();
            $n += $ignorar ? $this->destino->table($tabla)->insertOrIgnore($datos) : ($this->destino->table($tabla)->insert($datos) ? count($datos) : 0);
        }
        $this->line("  {$tabla}: {$n}");
    }

    private function secuencias(array $tablas): void
    {
        foreach ($tablas as $t) {
            $this->destino->statement("select setval(pg_get_serial_sequence('{$t}', 'id'), greatest(coalesce((select max(id) from {$t}), 0), 1))");
        }
    }

    private function fallo(string $mensaje): bool
    {
        $this->error($mensaje);

        return false;
    }
}
