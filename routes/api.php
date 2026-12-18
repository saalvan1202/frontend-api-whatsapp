<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Webhook de la API de WhatsApp (sin sesión ni CSRF; se valida con el header X-Webhook-Secret).
// Sin el límite de 60/min del grupo api: con mensajes y confirmaciones de entrega llegan muchos eventos.
Route::post('/webhooks/whatsapp', App\Http\Controllers\WhatsappWebhookController::class)
    ->withoutMiddleware('throttle:api')
    ->name('webhooks.whatsapp');
