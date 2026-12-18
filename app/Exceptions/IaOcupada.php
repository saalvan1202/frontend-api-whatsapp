<?php

namespace App\Exceptions;

/** La IA no está disponible por un momento (saturada o límite de uso): el trabajo se reintenta más tarde. */
class IaOcupada extends \RuntimeException
{
}
