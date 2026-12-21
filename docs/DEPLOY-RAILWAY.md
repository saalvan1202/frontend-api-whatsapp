# Despliegue en Railway

Railway detecta la app como Laravel (por el archivo `artisan`) y la construye con **Railpack**: instala PHP (versión de `composer.json`, 8.2+) con la extensión `pdo_pgsql`, corre `composer install`, instala Node, compila los assets y sirve la app con FrankenPHP desde `public/`.

La configuración está en el repo, así que no hace falta escribirla en el panel:

| Archivo | Qué hace |
|---|---|
| `railway.json` | Builder Railpack, build `npm run build`, pre-deploy y health check en `/up` |
| `railway/init-app.sh` | Pre-deploy: migraciones y cachés de Laravel. Si falla, Railway no publica la versión nueva |

## Comandos

| Paso | Comando |
|---|---|
| **Build** | `npm run build` |
| **Pre-deploy** | `chmod +x ./railway/init-app.sh && sh ./railway/init-app.sh` |
| **Start** | *(vacío: el de Railpack, FrankenPHP)* |

## Pasos

1. Sube el repo a GitHub.
2. En Railway: **New Project → Deploy from GitHub repo** y elige el repo.
3. En el mismo proyecto: **New → Database → PostgreSQL**.
4. En el servicio de la app, pestaña **Variables**, carga las de abajo.
5. **Settings → Networking → Generate Domain**, y pon ese dominio en `APP_URL`.
6. Despliega. El pre-deploy crea todas las tablas en la base vacía.
7. Crea tu usuario desde `/register`.

## Variables de entorno

```env
APP_NAME="Prime Code"
APP_ENV=production
APP_DEBUG=false
APP_KEY=            # genera una nueva: php artisan key:generate --show
APP_URL=https://TU-DOMINIO.up.railway.app

DB_CONNECTION=pgsql
DATABASE_URL=${{Postgres.DATABASE_URL}}

LOG_CHANNEL=stderr
LOG_LEVEL=warning
LOG_STDERR_FORMATTER=\Monolog\Formatter\JsonFormatter

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_DRIVER=database   # compartida entre la web y el worker (tabla cache)
QUEUE_CONNECTION=database   # las automatizaciones corren en el servicio worker (ver abajo)
FILESYSTEM_DISK=local

# Railpack corre migraciones al arrancar; ya las corre el pre-deploy
RAILPACK_SKIP_MIGRATIONS=true

# API de WhatsApp
WHATSAPP_API_URL=https://api-whatsapp.prime-code.net
WHATSAPP_API_KEY=   # la API key global (no se sube al repo)
WHATSAPP_WEBHOOK_URL=https://TU-DOMINIO/api/webhooks/whatsapp
WHATSAPP_WEBHOOK_SECRET=   # OBLIGATORIO: sin él se rechazan todos los mensajes entrantes (cualquier texto aleatorio largo)

# Correo: OBLIGATORIO. Envía el código OTP de inicio de sesión, las invitaciones a colaboradores
# y "olvidé mi contraseña". Con MAIL_MAILER=log nadie recibe el código y no se puede entrar.
# Proveedor: Mailtrap (Email Sending, envío real). Usuario fijo "api", contraseña = API token de Producción.
# Railway bloquea la salida SMTP (25/465/587) en el plan Hobby: con MAIL_MAILER=smtp el envío se cuelga 30 s.
# "mailtrap" envía por la API HTTPS de Mailtrap con el mismo token (MAIL_PASSWORD); HOST/PORT quedan de respaldo.
MAIL_MAILER=mailtrap
MAIL_HOST=live.smtp.mailtrap.io
MAIL_PORT=587
MAIL_USERNAME=api
MAIL_PASSWORD=   # API token de Mailtrap (Producción), no se sube al repo
GEMINI_API_KEY=  # IA de la cola de entrada del CRM (Google AI Studio), no se sube al repo
VAPID_PUBLIC_KEY=   # Notificaciones push (celular/computadora): crear UNA vez con `php artisan push:claves`.
VAPID_PRIVATE_KEY=  # Si cambian, todos deben volver a activar las notificaciones. La privada no se sube al repo.
VAPID_SUBJECT=mailto:soporte@prime-code.net
GOOGLE_CLIENT_ID=      # Integraciones: OAuth de Google (Calendar + Meet), redirect {APP_URL}/integraciones/google/callback
GOOGLE_CLIENT_SECRET=
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="gerencia@prime-code.net"
MAIL_FROM_NAME="Prime Code"

# Código OTP por correo en navegadores nuevos (true por defecto). Solo ponlo en false si aún no hay correo.
AUTH_OTP=true

# Super admin (usuario "admin"): opcional, su correo real. Entra sin código OTP.
SUPER_ADMIN_EMAIL=
```

- **Super admin**: después del primer deploy con esta versión, crea el usuario una vez desde la consola de Railway:
  `php artisan db:seed --class=SuperAdminSeeder --force` (usuario `admin`, contraseña `admin`).
  **El super admin entra sin código OTP: cambia la contraseña `admin` en Perfil antes de publicar**, es lo único que protege el panel.
- Los canales de correo del panel del super admin reemplazan a `MAIL_*` cuando hay uno activo; `MAIL_*` queda como respaldo.

- **Antes de desplegar el módulo de equipo, configura el correo**: tras el deploy, todos los usuarios (también los que ya existían) deben validar su sesión con el código que llega por correo.

- En Laravel 10 la variable de la base es **`DATABASE_URL`** (no `DB_URL`).
- `${{Postgres.DATABASE_URL}}` es una referencia: Railway la reemplaza por la URL del servicio Postgres. Si tu servicio de base tiene otro nombre, cámbialo.
- **No reutilices el `APP_KEY` local.** Si cambias el `APP_KEY` después, se cierran todas las sesiones.

## Servicio worker (colas y tareas programadas)

Las automatizaciones del CRM (mensajes automáticos, seguimientos, reservas y recordatorios de reunión) no corren en la web: necesitan un segundo servicio.

1. En el proyecto: **New → GitHub Repo** con el mismo repositorio (o **Duplicate** del servicio web).
2. Mismas variables de entorno que la web (puedes usar *Shared Variables*).
3. **Settings → Config-as-code → Railway config file**: `/railway/worker.json` (comando de inicio `bash railway/worker.sh`, sin pre-deploy ni health check: las migraciones ya las corre la web).
4. Sin dominio público.

El script levanta `schedule:work` (cada minuto) y `queue:work`. Si uno termina o se cae, el script lo vuelve a levantar (en los logs: `[worker] cola terminó…`). Si este servicio está caído, el chat sigue funcionando pero no salen mensajes automáticos, ni las notificaciones push, ni los avisos de casos pendientes (`crm:avisar-pendientes`, cada 5 min).

## Archivos subidos (estados)

Las imágenes, videos y audios de **Estados** se guardan en `storage/app/estados`. En Railway el disco se borra en cada despliegue: sin un volumen, el historial pierde las miniaturas y "Reutilizar" no encuentra el archivo (publicar sigue funcionando).

Para conservarlos: en el servicio de la app, **New → Volume** con mount path **`/app/storage/app`**.

## Después de desplegar

- `https://TU-DOMINIO/up` debe responder `ok`.
- Los logs están en la pestaña **Deployments → View logs** (van a stderr).
- Para correr un comando: `railway run php artisan <comando>` (Railway CLI) o desde **Shell** del servicio.
