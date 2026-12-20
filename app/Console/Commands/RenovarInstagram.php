<?php

namespace App\Console\Commands;

use App\Services\Instagram;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Renueva los tokens de Instagram que vencen pronto y borra los archivos enviados hace más de un día. */
class RenovarInstagram extends Command
{
    protected $signature = 'instagram:renovar';

    protected $description = 'Renueva los tokens de las cuentas de Instagram y limpia los archivos enviados';

    public function handle(Instagram $instagram): int
    {
        $r = $instagram->renovarTokens();

        $borrados = 0;
        foreach (Storage::files('instagram-salida') as $archivo) {
            if (Storage::lastModified($archivo) < now()->subDay()->timestamp) {
                Storage::delete($archivo);
                $borrados++;
            }
        }

        $this->info("Tokens renovados: {$r['renovados']}, vencidos: {$r['vencidos']}. Archivos borrados: {$borrados}.");

        return self::SUCCESS;
    }
}
