<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CuentaWaba;
use App\Services\MetaWaba;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Cuentas de WhatsApp Business (Meta): credenciales, números vinculados y plantillas.
 * Las consultas a Meta van por JSON (axios) para que una cuenta lenta no bloquee la página.
 */
class WabaController extends Controller
{
    public const CATEGORIAS = ['MARKETING', 'UTILITY', 'AUTHENTICATION'];

    public function index()
    {
        return Inertia::render('SuperAdmin/Waba', [
            'cuentas' => CuentaWaba::orderBy('nombre')->get()->map(fn (CuentaWaba $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'waba_id' => $c->waba_id,
                'version' => $c->version,
                'token' => '••••'.substr((string) $c->token, -4), // nunca el token completo
            ]),
            'categorias' => self::CATEGORIAS,
        ]);
    }

    public function store(Request $request)
    {
        $cuenta = new CuentaWaba($this->validar($request));
        $this->comprobar($cuenta);
        $cuenta->save();

        return back()->with('message', "Cuenta \"{$cuenta->nombre}\" conectada.");
    }

    public function update(Request $request, CuentaWaba $cuenta)
    {
        $data = $this->validar($request, $cuenta);
        if (blank($data['token'] ?? null)) {
            unset($data['token']); // vacío = mantener el token guardado
        }
        $cuenta->fill($data);
        $this->comprobar($cuenta);
        $cuenta->save();

        return back()->with('message', 'Credenciales actualizadas.');
    }

    public function destroy(CuentaWaba $cuenta)
    {
        $cuenta->delete();

        return back()->with('message', 'Cuenta eliminada del panel (en Meta no se borra nada).');
    }

    /** Datos de la cuenta y sus números. */
    public function datos(CuentaWaba $cuenta)
    {
        return $this->meta(fn (MetaWaba $m) => ['cuenta' => $m->cuenta(), 'numeros' => $m->numeros()], $cuenta);
    }

    public function perfil(CuentaWaba $cuenta, string $numero)
    {
        abort_unless(ctype_digit($numero), 404);

        return $this->meta(fn (MetaWaba $m) => ['perfil' => $m->perfil($numero)], $cuenta);
    }

    public function plantillas(CuentaWaba $cuenta)
    {
        return $this->meta(fn (MetaWaba $m) => ['plantillas' => $m->plantillas()], $cuenta);
    }

    public function crearPlantilla(Request $request, CuentaWaba $cuenta)
    {
        $d = $request->validate([
            'nombre' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'idioma' => ['required', 'string', 'max:10', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
            'categoria' => ['required', Rule::in(self::CATEGORIAS)],
            'encabezado' => 'nullable|string|max:60',
            'ejemploEncabezado' => 'nullable|string|max:60',
            'cuerpo' => 'required_unless:categoria,AUTHENTICATION|nullable|string|max:1024',
            'ejemplosCuerpo' => 'array|max:20',
            'ejemplosCuerpo.*' => 'nullable|string|max:200',
            'pie' => 'nullable|string|max:60',
            'botones' => 'array|max:10',
            'botones.*.tipo' => ['required', Rule::in(['QUICK_REPLY', 'URL', 'PHONE_NUMBER'])],
            'botones.*.texto' => 'required|string|max:25',
            'botones.*.valor' => 'nullable|string|max:2000',
            'seguridad' => 'boolean',
            'expiracion' => 'nullable|integer|min:1|max:90',
            'textoCopiar' => 'nullable|string|max:25',
        ], [
            'nombre.regex' => 'El nombre solo puede tener minúsculas, números y guion bajo (ej: recordatorio_cita).',
            'idioma.regex' => 'Idioma con formato es, es_PE, en_US…',
        ]);

        $plantilla = [
            'name' => $d['nombre'],
            'language' => $d['idioma'],
            'category' => $d['categoria'],
            'components' => $d['categoria'] === 'AUTHENTICATION' ? $this->componentesAutenticacion($d) : $this->componentes($d),
        ];

        return $this->meta(fn (MetaWaba $m) => ['resultado' => $m->crearPlantilla($plantilla)], $cuenta);
    }

    public function eliminarPlantilla(Request $request, CuentaWaba $cuenta)
    {
        $d = $request->validate(['nombre' => 'required|string|max:512', 'id' => 'nullable|string|max:40']);

        return $this->meta(fn (MetaWaba $m) => ['resultado' => $m->eliminarPlantilla($d['nombre'], $d['id'] ?? null)], $cuenta);
    }

    // ───────────────────────── Ayudantes ─────────────────────────

    private function componentes(array $d): array
    {
        $componentes = [];

        if (filled($d['encabezado'] ?? null)) {
            $h = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $d['encabezado']];
            if (str_contains($d['encabezado'], '{{1}}')) {
                $this->exigir(filled($d['ejemploEncabezado'] ?? null), 'ejemploEncabezado', 'Escribe un ejemplo para la variable del encabezado.');
                $h['example'] = ['header_text' => [$d['ejemploEncabezado']]];
            }
            $componentes[] = $h;
        }

        $body = ['type' => 'BODY', 'text' => $d['cuerpo']];
        $variables = $this->variables($d['cuerpo']);
        if ($variables) {
            $ejemplos = array_slice(array_values($d['ejemplosCuerpo'] ?? []), 0, $variables);
            $this->exigir(count(array_filter($ejemplos, 'filled')) === $variables, 'ejemplosCuerpo', "Escribe un ejemplo para cada una de las {$variables} variables del cuerpo.");
            $body['example'] = ['body_text' => [$ejemplos]];
        }
        $componentes[] = $body;

        if (filled($d['pie'] ?? null)) {
            $componentes[] = ['type' => 'FOOTER', 'text' => $d['pie']];
        }

        if (! empty($d['botones'])) {
            $componentes[] = ['type' => 'BUTTONS', 'buttons' => array_map(function ($b) {
                return match ($b['tipo']) {
                    'URL' => ['type' => 'URL', 'text' => $b['texto'], 'url' => $b['valor']],
                    'PHONE_NUMBER' => ['type' => 'PHONE_NUMBER', 'text' => $b['texto'], 'phone_number' => $b['valor']],
                    default => ['type' => 'QUICK_REPLY', 'text' => $b['texto']],
                };
            }, $d['botones'])];
        }

        return $componentes;
    }

    // Las de autenticación tienen formato fijo: Meta pone el texto; se elige aviso de seguridad, vencimiento y botón de copiar.
    private function componentesAutenticacion(array $d): array
    {
        $componentes = [['type' => 'BODY', 'add_security_recommendation' => (bool) ($d['seguridad'] ?? true)]];
        if (! empty($d['expiracion'])) {
            $componentes[] = ['type' => 'FOOTER', 'code_expiration_minutes' => (int) $d['expiracion']];
        }
        $componentes[] = ['type' => 'BUTTONS', 'buttons' => [[
            'type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => $d['textoCopiar'] ?: 'Copiar código',
        ]]];

        return $componentes;
    }

    private function variables(string $texto): int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $texto, $m);

        return $m[1] ? max(array_map('intval', $m[1])) : 0;
    }

    private function exigir(bool $ok, string $campo, string $mensaje): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$campo => $mensaje]);
        }
    }

    /** Ejecuta una consulta a Meta y devuelve JSON; los errores de Meta llegan como 422 con su mensaje. */
    private function meta(callable $fn, CuentaWaba $cuenta)
    {
        try {
            return response()->json($fn(MetaWaba::para($cuenta)));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return response()->json(['message' => 'No se pudo conectar con Meta. Intenta de nuevo.'], 502);
        }
    }

    // Antes de guardar se prueban las credenciales contra Meta.
    private function comprobar(CuentaWaba $cuenta): void
    {
        try {
            MetaWaba::para($cuenta)->cuenta();
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['token' => 'Meta rechazó las credenciales: '.$e->getMessage()]);
        }
    }

    private function validar(Request $request, ?CuentaWaba $cuenta = null): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:80',
            'waba_id' => ['required', 'string', 'max:40', 'regex:/^\d+$/'],
            'token' => [$cuenta ? 'nullable' : 'required', 'string', 'max:1000'],
            'version' => ['required', 'string', 'regex:/^v\d{2}\.\d$/'],
        ], [
            'waba_id.regex' => 'El ID de la cuenta de WhatsApp Business es solo números.',
            'version.regex' => 'Versión con formato v23.0.',
        ]);
    }
}
