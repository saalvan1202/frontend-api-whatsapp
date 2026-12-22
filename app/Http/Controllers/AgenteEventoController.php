<?php

namespace App\Http\Controllers;

use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteInscripcion;
use App\Models\AgenteRecordatorio;
use App\Services\EventosAgente;
use App\Services\RecordatoriosAgente;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Eventos del agente de la empresa (solo el admin de la cuenta y si la plantilla tiene la capacidad "eventos"):
 * eventos, inscritos por fecha, inscripción manual, Excel y recordatorios desde el panel.
 */
class AgenteEventoController extends Controller
{
    public function __construct(private EventosAgente $eventos, private RecordatoriosAgente $recordatorios) {}

    public function store(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);
        $agente->eventos()->create($this->validar($request));

        return back()->with('message', 'Evento creado.');
    }

    public function update(Request $request, AgenteCuenta $agente, AgenteEvento $evento)
    {
        $this->propio($agente, $evento);
        $evento->update($this->validar($request, $evento));

        return back()->with('message', 'Evento actualizado.');
    }

    public function destroy(AgenteCuenta $agente, AgenteEvento $evento)
    {
        $this->propio($agente, $evento);
        $evento->delete();

        return back()->with('message', 'Evento eliminado (con sus inscripciones y recordatorios).');
    }

    /** Inscritos de una fecha (por defecto la próxima) y los habituales del evento. */
    public function inscritos(Request $request, AgenteCuenta $agente, AgenteEvento $evento)
    {
        $this->propio($agente, $evento);
        $proximas = $evento->proximasFechas(14);
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('fecha')) ? $request->query('fecha') : ($proximas[0] ?? CarbonImmutable::now(AgenteEvento::ZONA)->toDateString());

        // Fechas recientes con inscritos, para revisar quién vino.
        $pasadas = AgenteInscripcion::where('id_evento', $evento->id)
            ->whereDate('fecha', '<', CarbonImmutable::now(AgenteEvento::ZONA)->toDateString())
            ->selectRaw('fecha, COUNT(*) as total')->groupBy('fecha')->orderByDesc('fecha')->limit(10)->get()
            ->map(fn ($f) => CarbonImmutable::parse($f->fecha)->toDateString());

        return response()->json([
            'fecha' => $fecha,
            'fechaTexto' => EventosAgente::fechaTexto($fecha),
            'fechas' => collect($proximas)->merge($pasadas)->push($fecha)->unique()->sort()->values(),
            'inscritos' => $this->eventos->inscritos($evento, $fecha)->map->resumen(),
            'habituales' => $this->eventos->habituales($evento, (int) $agente->habituales_minimo),
        ]);
    }

    public function inscribir(Request $request, AgenteCuenta $agente, AgenteEvento $evento)
    {
        $this->propio($agente, $evento);
        $data = $request->validate([
            'fecha' => 'required|date_format:Y-m-d',
            'nombre' => 'required|string|max:120',
            'telefono' => ['required', 'string', 'max:20', 'regex:/^[+\d\s()-]{8,}$/'],
        ], ['telefono.regex' => 'Escribe un número válido (con código de país si no es de Perú).']);

        $r = $this->eventos->inscribir($evento->load('agente'), $data['fecha'], $data['nombre'], null, $data['telefono'], 'manual');

        return $r['ok'] ? response()->json(['mensaje' => $r['mensaje']]) : response()->json(['error' => $r['mensaje']], 422);
    }

    public function quitarInscripcion(AgenteCuenta $agente, AgenteInscripcion $inscripcion)
    {
        $this->propio($agente);
        abort_unless($inscripcion->evento?->id_agente_cuenta === $agente->id, 404);
        $inscripcion->delete();

        return response()->json(['ok' => true]);
    }

    /** Excel de inscripciones (por defecto, los últimos 30 días y los próximos 30). */
    public function excel(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);
        $hoy = CarbonImmutable::now(AgenteEvento::ZONA);
        $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('desde')) ? $request->query('desde') : $hoy->subDays(30)->toDateString();
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('hasta')) ? $request->query('hasta') : $hoy->addDays(30)->toDateString();

        $filas = AgenteInscripcion::whereIn('id_evento', $agente->eventos()->when($request->query('evento'), fn ($q, $id) => $q->where('id', $id))->pluck('id'))
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->with('evento:id,nombre,hora')
            ->orderBy('fecha')->orderBy('id_evento')->orderBy('id')
            ->get()
            ->map(fn (AgenteInscripcion $i) => [
                $i->fecha->toDateString(),
                $i->evento->nombre,
                $i->evento->hora,
                $i->nombre,
                $i->telefono ? '+'.$i->telefono : '',
                ['bot' => 'WhatsApp (bot)', 'manual' => 'Panel', 'admin' => 'Admin del bot'][$i->origen] ?? $i->origen,
                $i->created_at?->setTimezone(AgenteEvento::ZONA)->format('Y-m-d H:i'),
            ])
            ->all();

        return Xlsx::descargar(
            "inscritos-{$desde}-a-{$hasta}.xlsx",
            ['Fecha', 'Evento', 'Hora', 'Nombre', 'Teléfono', 'Origen', 'Inscrito el'],
            $filas,
            'Inscritos',
        );
    }

    public function programar(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);
        $data = $request->validate([
            'id_evento' => ['required', Rule::exists('agente_eventos', 'id')->where('id_agente_cuenta', $agente->id)],
            'fecha_evento' => 'required|date_format:Y-m-d',
            'enviar_en' => 'required|date_format:Y-m-d H:i',
            'texto' => 'nullable|string|max:1000',
            'destinatarios' => ['required', Rule::in(['inscritos', 'habituales', 'ambos'])],
        ]);

        $evento = AgenteEvento::with('agente')->find($data['id_evento']);
        $r = $this->recordatorios->programar(
            $evento, $data['fecha_evento'], CarbonImmutable::createFromFormat('Y-m-d H:i', $data['enviar_en'], AgenteEvento::ZONA),
            (string) ($data['texto'] ?? ''), $data['destinatarios'], 'panel', Auth::id(),
        );

        return $r['ok'] ? back()->with('message', $r['mensaje']) : back()->withErrors(['recordatorio' => $r['mensaje']]);
    }

    public function cancelarRecordatorio(AgenteCuenta $agente, AgenteRecordatorio $recordatorio)
    {
        $this->propio($agente);
        abort_unless($recordatorio->id_agente_cuenta === $agente->id, 404);

        return $this->recordatorios->cancelar($recordatorio)
            ? back()->with('message', 'Recordatorio cancelado.')
            : back()->withErrors(['recordatorio' => 'Ese recordatorio ya no se puede cancelar.']);
    }

    // ─────────────────────────────────────────────

    private function propio(AgenteCuenta $agente, ?AgenteEvento $evento = null): void
    {
        abort_unless($agente->id_cuenta === Auth::user()->cuentaId(), 404);
        abort_unless($agente->loadMissing('agente')->puede('eventos'), 403);
        if ($evento) {
            abort_unless($evento->id_agente_cuenta === $agente->id, 404);
        }
    }

    private function validar(Request $request, ?AgenteEvento $evento = null): array
    {
        $data = $request->validate([
            ...AgenteEvento::reglas(),
            'recordatorio.activo' => 'boolean',
            'recordatorio.minutos_antes' => 'nullable|integer|min:5|max:1440',
            'recordatorio.destinatarios' => ['nullable', Rule::in(['inscritos', 'habituales', 'ambos'])],
            'recordatorio.texto' => 'nullable|string|max:1000',
        ], ['hora.regex' => 'Usa el formato HH:MM (ej: 09:00).', 'dias.required_without' => 'Elige al menos un día.']);

        $data = AgenteEvento::normalizar($data);
        // Una fecha nueva debe ser futura (editar otra cosa de un evento que ya pasó sí se puede).
        if ($data['fecha'] && $data['fecha'] !== $evento?->fecha?->toDateString() && ! (new AgenteEvento($data))->inicio($data['fecha'])->isFuture()) {
            throw ValidationException::withMessages(['fecha' => 'Esa fecha y hora ya pasaron.']);
        }
        $data['recordatorio'] = [
            'activo' => (bool) ($data['recordatorio']['activo'] ?? false),
            'minutos_antes' => (int) ($data['recordatorio']['minutos_antes'] ?? 60),
            'destinatarios' => $data['recordatorio']['destinatarios'] ?? 'ambos',
            'texto' => trim((string) ($data['recordatorio']['texto'] ?? '')),
        ];

        return $data;
    }
}
