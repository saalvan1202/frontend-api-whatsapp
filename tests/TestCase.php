<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // Seguro: RefreshDatabase vacía la base. Si la configuración apunta a la base real, se detiene todo.
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($db, '_test') && $db !== ':memory:') {
            fwrite(STDERR, "\nPruebas detenidas: la base \"{$db}\" no es de pruebas (debe terminar en _test). Revisa phpunit.xml o ejecuta php artisan config:clear.\n");
            exit(1);
        }
    }
}
