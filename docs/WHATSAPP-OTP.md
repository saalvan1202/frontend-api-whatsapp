# 📲 Envío de mensajes de WhatsApp y códigos OTP

Guía para integrar desde el backend el envío de **mensajes de texto** y **códigos OTP** por WhatsApp con la API de Prime Code.

---

## 1. Datos de conexión

| Dato | Valor |
|---|---|
| **Base URL** | `https://api-whatsapp.prime-code.net` |
| **Instancia** | `54aab5f1a2ce1622bf1f51d06a7193bc` |
| **Autenticación** | Header `apiKey: <TU_API_KEY>` |
| **Content-Type** | `application/json; charset=utf-8` |

> ⚠️ **La API key va solo en el backend.** No la pongas en el frontend ni en el repositorio. Guárdala en el `.env`.

```env
WHATSAPP_API_URL=https://api-whatsapp.prime-code.net
WHATSAPP_API_KEY=TU_API_KEY
WHATSAPP_INSTANCE=54aab5f1a2ce1622bf1f51d06a7193bc
```

---

## 2. Endpoint: enviar mensaje de texto

```
POST /message/sendText/{instanceName}
```

### Headers

```http
Content-Type: application/json; charset=utf-8
apiKey: TU_API_KEY
```

### Body

| Campo | Tipo | Obligatorio | Descripción |
|---|---|:---:|---|
| `number` | string | ✅ | Número con código de país, **sin `+` ni espacios**. Ej: `51901981127` |
| `text` | string | ✅ | Contenido del mensaje. Admite emojis y formato de WhatsApp. |
| `delay` | number | ❌ | Milisegundos de espera antes de enviar (simula que alguien está escribiendo). |
| `linkPreview` | boolean | ❌ | Muestra la vista previa de los links del texto. |

```json
{
  "number": "51901981127",
  "text": "Hola, este es un mensaje de prueba"
}
```

### Ejemplo con cURL

```bash
curl -X POST "https://api-whatsapp.prime-code.net/message/sendText/54aab5f1a2ce1622bf1f51d06a7193bc" \
  -H "Content-Type: application/json; charset=utf-8" \
  -H "apiKey: TU_API_KEY" \
  -d '{"number":"51901981127","text":"Hola, este es un mensaje de prueba"}'
```

### Respuesta exitosa (`2xx`)

```json
{
  "key": {
    "remoteJid": "51901981127@s.whatsapp.net",
    "fromMe": true,
    "id": "3EB0DA57472B4227BEA3AAB2C2319303343A1B14"
  },
  "status": "PENDING",
  "messageType": "conversation",
  "messageTimestamp": 1795840712
}
```

`status: "PENDING"` significa que el mensaje se aceptó y se está entregando. Guarda `key.id` si quieres rastrearlo.

### Respuesta con error

```json
{
  "status": 400,
  "error": "Bad Request",
  "response": { "message": ["..."] }
}
```

| Código | Causa probable |
|---|---|
| `400` | El número no existe en WhatsApp o el body está mal armado. |
| `401` / `403` | La `apiKey` es incorrecta. |
| `404` | La instancia no existe. |
| `500` | La instancia está desconectada o hubo un error interno. |

---

## 3. Plantilla de código OTP

### Cómo se ve en WhatsApp

```
🔐 *Código de verificación*

Hola, tu código para ingresar a *Alvanova* es:

*735581*

⏳ Vence en *5 minutos* (a las 23:45).

🚫 No compartas este código con nadie. Nuestro equipo nunca te lo va a pedir.

_Si no solicitaste este código, ignora este mensaje._
```

### Variables de la plantilla

| Variable | Ejemplo | Descripción |
|---|---|---|
| `{app}` | `Alvanova` | Nombre de la aplicación. |
| `{codigo}` | `735581` | Código de 6 dígitos. |
| `{minutos}` | `5` | Minutos de validez. |
| `{hora}` | `23:45` | Hora exacta de vencimiento (zona `America/Lima`). |

### Formato de WhatsApp

| Sintaxis | Resultado |
|---|---|
| `*texto*` | **negrita** |
| `_texto_` | _cursiva_ |
| `~texto~` | ~~tachado~~ |
| `\n` | salto de línea |

---

## 4. Implementación en Laravel

### `config/services.php`

```php
'whatsapp' => [
    'url'      => env('WHATSAPP_API_URL'),
    'key'      => env('WHATSAPP_API_KEY'),
    'instance' => env('WHATSAPP_INSTANCE'),
],
```

### `app/Services/WhatsAppService.php`

```php
<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WhatsAppService
{
    public function sendText(string $number, string $text): array
    {
        $cfg = config('services.whatsapp');

        $response = Http::withHeaders(['apiKey' => $cfg['key']])
            ->timeout(15)
            ->post("{$cfg['url']}/message/sendText/{$cfg['instance']}", [
                'number' => $number,
                'text'   => $text,
            ]);

        $response->throw(); // lanza excepción si es 4xx/5xx

        return $response->json();
    }

    public function sendOtp(string $number, string $codigo, int $minutos = 5): array
    {
        $hora = now('America/Lima')->addMinutes($minutos)->format('H:i');
        $app  = config('app.name');

        $texto = implode("\n", [
            "🔐 *Código de verificación*",
            "",
            "Hola, tu código para ingresar a *{$app}* es:",
            "",
            "*{$codigo}*",
            "",
            "⏳ Vence en *{$minutos} minutos* (a las {$hora}).",
            "",
            "🚫 No compartas este código con nadie. Nuestro equipo nunca te lo va a pedir.",
            "",
            "_Si no solicitaste este código, ignora este mensaje._",
        ]);

        return $this->sendText($number, $texto);
    }
}
```

### Generar, guardar y verificar el OTP

```php
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

// 1) Generar y enviar
$codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

Cache::put("otp:{$numero}", Hash::make($codigo), now()->addMinutes(5));

app(WhatsAppService::class)->sendOtp($numero, $codigo, 5);

// 2) Verificar lo que escribió el usuario
$hash = Cache::get("otp:{$numero}");

if ($hash && Hash::check($codigoIngresado, $hash)) {
    Cache::forget("otp:{$numero}"); // un solo uso
    // ✅ código válido
} else {
    // ❌ código incorrecto o vencido
}
```

---

## 5. Buenas prácticas

- ✅ Genera el código con `random_int()`, nunca con `rand()`.
- ✅ Guarda el código **hasheado** y con vencimiento (5 a 10 minutos).
- ✅ Bórralo apenas se use: cada código sirve una sola vez.
- ✅ Limita los intentos (por ejemplo, 5 por número cada 15 minutos) con `RateLimiter`.
- ✅ Envía el body en **UTF-8**. Si no, los acentos y emojis llegan como `�`.
- ❌ No escribas el código en los logs.
- ❌ No llames a la API desde el frontend: expondrías la `apiKey`.
