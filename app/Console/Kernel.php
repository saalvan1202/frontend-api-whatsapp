<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // withoutOverlapping(10): si el worker se corta a mitad de la tarea, el bloqueo vence en 10 min (por defecto, 24 h).
        // Casos sin responder o sin derivar: campanita + push al responsable (crm_ajustes.minutos_pendiente).
        $schedule->command('crm:avisar-pendientes')->everyFiveMinutes()->withoutOverlapping(10);

        // Recordatorios de los eventos de los agentes de IA (automáticos y programados).
        $schedule->command('agentes:recordatorios')->everyMinute()->withoutOverlapping(10);
        // Registro de los agentes de IA: solo se guardan los últimos días.
        $schedule->command('agentes:limpiar-registros')->dailyAt('04:30')->withoutOverlapping();
        // Instagram: renueva los tokens (60 días) antes de que venzan y borra los archivos ya enviados.
        $schedule->command('instagram:renovar')->dailyAt('04:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
