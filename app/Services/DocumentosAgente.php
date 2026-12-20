<?php

namespace App\Services;

use App\Exceptions\IaOcupada;
use App\Jobs\ProcesarDocumentoAgente;
use App\Models\AgenteCuenta;
use App\Models\AgenteDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documentos de conocimiento del agente de una empresa (storage/app/agentes/{cuenta}/{agente}/…).
 * El texto se extrae una sola vez, en segundo plano: TXT/MD/CSV tal cual, Word (.docx) leyendo su XML y PDF con Gemini
 * (así no hace falta una librería de PDF y también funcionan los escaneados).
 */
class DocumentosAgente
{
    public const EXTENSIONES = ['pdf', 'docx', 'txt', 'md', 'csv'];

    public const MAX_KB = 10240;

    public const MAX_POR_AGENTE = 15;

    // Texto que se guarda por documento (lo que entra al prompt se recorta aparte en AgenteIa).
    private const MAX_TEXTO = 200000;

    public function __construct(private Gemini $gemini) {}

    public function guardar(AgenteCuenta $agente, UploadedFile $archivo): AgenteDocumento
    {
        $extension = strtolower($archivo->getClientOriginalExtension());
        $ruta = $archivo->storeAs(
            "agentes/{$agente->id_cuenta}/{$agente->id}",
            Str::random(24).'.'.$extension,
        );

        $documento = AgenteDocumento::create([
            'id_agente_cuenta' => $agente->id,
            'nombre' => mb_substr($archivo->getClientOriginalName(), 0, 200),
            'ruta' => $ruta,
            'mime' => $archivo->getMimeType(),
            'tamano' => (int) $archivo->getSize(),
            'estado' => 'procesando',
        ]);

        ProcesarDocumentoAgente::dispatch($documento->id);

        return $documento;
    }

    public function eliminar(AgenteDocumento $documento): void
    {
        Storage::delete($documento->ruta);
        $documento->delete();
    }

    /** Borra todos los archivos de un agente de empresa (al quitarle el agente). */
    public function eliminarTodos(AgenteCuenta $agente): void
    {
        Storage::deleteDirectory("agentes/{$agente->id_cuenta}/{$agente->id}");
    }

    /** Lo llama el job. Lanza IaOcupada si Gemini está saturado y aún quedan intentos. */
    public function procesar(int $documentoId, bool $ultimoIntento = false): void
    {
        $documento = AgenteDocumento::find($documentoId);
        if (! $documento || ! Storage::exists($documento->ruta)) {
            return;
        }

        $extension = strtolower(pathinfo($documento->ruta, PATHINFO_EXTENSION));
        $contenido = Storage::get($documento->ruta);

        $resultado = match ($extension) {
            'txt', 'md', 'csv' => ['texto' => self::utf8($contenido)],
            'docx' => self::textoDocx(Storage::path($documento->ruta)),
            'pdf' => $this->gemini->extraerTexto('application/pdf', $contenido),
            default => ['error' => 'Tipo de archivo no admitido.'],
        };

        if (isset($resultado['error'])) {
            if (! empty($resultado['temporal']) && ! $ultimoIntento) {
                throw new IaOcupada($resultado['error']);
            }
            $documento->update(['estado' => 'error', 'error' => mb_substr($resultado['error'], 0, 300)]);

            return;
        }

        $texto = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $resultado['texto'])));
        $documento->update($texto === ''
            ? ['estado' => 'error', 'error' => 'El documento no tiene texto.']
            : ['estado' => 'listo', 'error' => null, 'texto' => mb_substr($texto, 0, self::MAX_TEXTO)]);
    }

    /** Texto de un .docx: párrafos de word/document.xml. */
    private static function textoDocx(string $ruta): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($ruta) !== true) {
            return ['error' => 'No se pudo abrir el archivo de Word.'];
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            return ['error' => 'El archivo de Word no tiene contenido.'];
        }

        $xml = str_replace(['</w:p>', '<w:br/>', '<w:tab/>'], ["\n", "\n", "\t"], $xml);

        return ['texto' => html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8')];
    }

    private static function utf8(string $texto): string
    {
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);

        return mb_check_encoding($texto, 'UTF-8') ? $texto : mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }
}
