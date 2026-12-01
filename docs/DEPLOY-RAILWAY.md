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
CACHE_DRIVER=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local

# Railpack corre migraciones al arrancar; ya las corre el pre-deploy
RAILPACK_SKIP_MIGRATIONS=true

# API de WhatsApp
WHATSAPP_API_URL=https://api-whatsapp.prime-code.net
WHATSAPP_API_KEY=   # la API key global (no se sube al repo)

# Correo (solo para "olvidé mi contraseña"; con log no se envía nada)
MAIL_MAILER=log
MAIL_FROM_ADDRESS="no-reply@prime-code.net"
MAIL_FROM_NAME="${APP_NAME}"
```

- En Laravel 10 la variable de la base es **`DATABASE_URL`** (no `DB_URL`).
- `${{Postgres.DATABASE_URL}}` es una referencia: Railway la reemplaza por la URL del servicio Postgres. Si tu servicio de base tiene otro nombre, cámbialo.
- **No reutilices el `APP_KEY` local.** Si cambias el `APP_KEY` después, se cierran todas las sesiones.

## Archivos subidos (estados)

Las imágenes, videos y audios de **Estados** se guardan en `storage/app/estados`. En Railway el disco se borra en cada despliegue: sin un volumen, el historial pierde las miniaturas y "Reutilizar" no encuentra el archivo (publicar sigue funcionando).

Para conservarlos: en el servicio de la app, **New → Volume** con mount path **`/app/storage/app`**.

## Después de desplegar

- `https://TU-DOMINIO/up` debe responder `ok`.
- Los logs están en la pestaña **Deployments → View logs** (van a stderr).
- Para correr un comando: `railway run php artisan <comando>` (Railway CLI) o desde **Shell** del servicio.
