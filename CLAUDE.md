# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

"Prime Code" WhatsApp management panel: users register WhatsApp devices (instances), connect them via QR, publish WhatsApp statuses (Estados), and view sent-message stats. The app is a thin client over an external **Evolution API Lite** server (`config('services.whatsapp.url')`, default `https://api-whatsapp.prime-code.net`); it stores only ownership/history locally. UI text, code comments, model/column names, and docs are in **Spanish** — keep new code consistent.

Stack: Laravel 10 (PHP 8.2+), Inertia.js + Vue 3 (Breeze scaffold, plain JS, no TypeScript), Vite, Tailwind 3 with shadcn-vue components (reka-ui), Ziggy for `route()` in Vue. Production DB is PostgreSQL (`ext-pdo_pgsql` is required); `.env.example` defaults to MySQL locally.

## Commands

```bash
composer install && npm install
php artisan migrate
npm run dev                  # Vite dev server (run alongside `php artisan serve`)
npm run build                # production assets (also the Railway build command)

php artisan test                                   # all tests (PHPUnit 10)
php artisan test --filter=AuthenticationTest       # single class / method
php artisan test tests/Feature/ProfileTest.php     # single file
./vendor/bin/pint                                  # PHP code style (Laravel Pint)

php artisan queue:work       # jobs (CRM automations); Railway runs it in a separate worker service (railway/worker.sh)
php artisan schedule:work    # scheduler (follow-ups, reminders)
```

Tests run against a separate PostgreSQL database `<DB_DATABASE>_test` (`alvanova_test`, set in `phpunit.xml`; create it once). `RefreshDatabase` wipes it, so `tests/TestCase.php` aborts if the configured database name doesn't end in `_test` — run `php artisan config:clear` if a cached config points elsewhere. Feature tests fake Evolution/Meta with `Http::fake()`.

## Architecture

**External API integration.** All WhatsApp operations go to Evolution API with an `apiKey` header (`WHATSAPP_API_KEY`, backend-only — never expose it to the frontend).
- `app/Services/EvolutionApi.php` is the shared client: `instances()` (fetchInstances keyed by name), `sentCounts()` (parallel `Http::pool` counting `fromMe` messages per day via `messages.total`), and `sendStatus()` which normalizes two response shapes (send summary with `success`/`enviados`/`fallidos`, where 207 = partial, vs. generic error) into `resultado: enviado|parcial|error`.
- `DispositivoController` predates the service and still calls the API directly with `Http::` (create/delete/connect/QR/logout under `/instance/...`).
- `resources/js/axios/AxiosConfig.js` hardcodes an old API URL and is currently unused; frontend talks only to Laravel via Inertia.
- Target API is Evolution API **2.3.8** (local source at `D:\SHANDE ALVAN\api-whatsapp\evolution-api-2.3.8`, runs on `http://localhost:8080`); don't change the API itself — configure it per instance from Laravel (`/webhook/set`, `/settings/set`).

**Webhook (API → Laravel).** `POST /api/webhooks/whatsapp` (`WhatsappWebhookController`, in `routes/api.php`, no CSRF/session/throttle) validated by the `X-Webhook-Secret` header (`WHATSAPP_WEBHOOK_SECRET`). Events are set per instance by `EvolutionApi::webhookConfig()` / `setWebhook()` (on create, on "Conectar", and once an hour from the chat page). Events arrive lowercase-dotted (`connection.update`) and are normalized to `CONNECTION_UPDATE`. Locally `WHATSAPP_WEBHOOK_URL` points at the Laragon host (`http://f-alvanova.test/...`) because `APP_URL` is wrong for it.
- `CONNECTION_UPDATE` → `dispositivos.estado_conexion/numero/nombre_perfil/foto/conectado_en`; `QRCODE_UPDATED` → cache `whatsapp:qr:{instancia}`. The connect page polls `dispositivos.estado`.
- `MESSAGES_UPSERT` / `SEND_MESSAGE` / `MESSAGES_UPDATE` → `App\Support\ChatEventos`, a per-instance ring buffer in cache with an incrementing `seq`; the chat page polls `chat.novedades?desde=seq` every 3s. There is no broadcasting/websocket.

**Chat module** (`ChatController`, `Pages/Chat.vue` + `Pages/Chat/*`). The API is the source of truth for chats/contacts/messages (it stores them in its own DB); Laravel only stores downloaded media (`storage/app/chat-media/{instancia}/{id}`, fetched once via `getBase64FromMediaMessage`) and each user's sticker library (`storage/app/stickers/{userId}`). `App\Support\ChatMensaje` normalizes any raw API message (findMessages record or webhook payload) into `{id, jid, deMi, tipo, texto, media, extra, estado…}` — keep PHP `vistaPrevia` and JS `util.js#vistaPrevia` in sync.
- Most chats are `@lid` JIDs (not phone numbers) while contacts are `@s.whatsapp.net`, so they can't be joined; chat names come from contacts → chat pushName → a cached map of pushNames from incoming messages (`mapaNombres`).
- **`@lid` vs phone:** Evolution stores messages under the `@lid` jid (with the phone in `key.remoteJidAlt`) and lists chats by `@lid`, but the **webhook replaces `remoteJid` with the phone jid**. `App\Support\Contactos::normalizarMensaje` (called first in the webhook) maps it back to the `@lid` (from `contactos`, or by fetching the stored message by `key.id`) and upserts the contact; without this, live messages/assignments don't match the open chat.
- Contacts' statuses (`status@broadcast`) are only stored by the API when the instance setting `readStatus` is on (toggle in the Estados tab; it also marks statuses as seen).
- Polling requests pass `{ silent: true }` to axios so `lib/loading.js` doesn't show the global loading indicator.

**Data model / ownership.** Every per-user table uses `id_usuario` (not `user_id`). `Dispositivos` (note plural model name, table `dispositivos`) maps a user to an Evolution `instancia` — the instance name is a random hex token, and the user-facing name is stored remotely as `profileName`. Controllers must scope queries by `id_usuario = Auth::id()` (e.g. `destroy` uses `firstOrFail` on owner). Remote state (connection status, profile name, number) is merged onto local records at request time, with fallbacks when the API is down (`apiOnline` flag, `connectionStatus` `missing`/`unknown`).
- `Estado` stores status-publish history; media files go to `storage/app/estados` and are served through the `estados.media` route. `activo` accessor = sent/partial within the last 24h.
- `RolUsuario` / table `roles_usuario` is legacy and unused. `roles` has no timestamps (`Rol::$timestamps = false`).

**Accounts, team and permissions.** A user with `users.id_cuenta = null` is an account **admin** (owns devices). Collaborators have `id_cuenta` = their admin's id, `id_rol` = an area (`roles`, scoped by `roles.id_cuenta`, permissions in `roles.permisos` JSON from `App\Support\Permisos`), and access only to the devices in the `dispositivo_usuario` pivot. Use `User::esAdmin()`, `cuentaId()`, `tienePermiso()` (admins have all), `dispositivosPermitidos()`; `estado` `I` = deactivated.
- The admin creates collaborators (`UsuarioController`, `Pages/Usuarios.vue`, areas in `RolController` / `Pages/Roles.vue`); they get an invitation email with a token (stored as sha256) to set their password (`Auth\InvitacionController`).
- Middleware `SesionVerificada` (web group) requires an email OTP (`App\Services\VerificacionSesion`, `Auth\VerificacionSesionController`) once per browser; a trusted browser cookie lasts 30 days (`dispositivos_confiables`). Disable with `AUTH_OTP=false` (phpunit does). Needs working mail: locally `MAIL_MAILER=log` puts codes in `storage/logs/laravel.log`.
- Middleware alias `admin` (`SoloAdmin`) guards everything except chat and profile. In `ChatController`, `acceso()` checks the device and `accesoChat()` also requires `chats.todos` or a `chat_asignaciones` row assigned to the user; `novedades` filters events the same way.
- Chat derivation (`App\Support\ChatEquipo`): `derivar`/`resolver`/`nota` write `chat_asignaciones` + `chat_notas` (internal notes and events shown in the timeline) and push `asignacion`/`nota` events to `ChatEventos`. The webhook reopens a resolved chat when the customer writes again.

**CRM (`/crm`, `CrmController`, `EmbudoController`, `Pages/Crm/*`).** Per account: `embudos` (pipelines, custom `campos` JSON with stable `clave`), ordered `etapas` (type `abierta|ganada|perdida|cerrada` → case `estado`), `casos` (one `contactos` row can have many cases over time; `instancia` = number it's handled on) and `caso_eventos` (history). All case changes go through `App\Services\Crm` (history + `App\Events\CasoEntroAEtapa`, the hook for automations); assigning an open case with a chat also derives the chat (`ChatEquipo::derivar`). Permissions `crm.ver` / `crm.todos` (else only cases assigned to you, `Caso::visiblesPara`) / `crm.gestionar` / `embudos.configurar`. Case actions answer JSON (the kanban updates in place); the chat has a CRM side panel (`Chat/PanelCrm.vue`) and `/chat?instancia=&jid=` opens a chat. Templates in `App\Support\PlantillasEmbudo`. The sidebar shows the CRM as **Pipeline** (shared prop `menuCrm` from `HandleInertiaRequests`: up to two embudos + cola + configuración, by permission). Case code = embudo `prefijo` + per-account `casos.numero` (`VEN-0012`, `COLA-0012` while queued).
- **Entry queue** (`App\Services\EntradaCrm`, toggled per account in `crm_ajustes`): the webhook puts each new conversation without an open case into a case with `estado = 'cola'` (no embudo/etapa), keeps the last texts in `casos.clasificacion`, and dispatches `App\Jobs\ClasificarCaso` delayed 8 s (a token skips stale jobs). Classification order: embudo keywords (`embudos.entrada.palabras`) → greetings wait → `App\Services\Gemini` (`GEMINI_API_KEY`, backend-only; JSON schema output, max 3 tries/case, confidence ≥ 0.6). Gemini also returns `asunto`/`resumen`, which become the case title/`descripcion` unless a person edited them (`clasificacion.titulo_auto`); `clasificacion.origen/motivo/en` explain why a case is in its embudo (also set by manual moves). Transient Gemini errors (429/5xx) throw `App\Exceptions\IaOcupada` and the job is released (20 s, 1 min, 2 min) without spending a try. Unidentified cases stay queued; people move them with `Crm::ubicar` (also used to change a case's embudo). Requires the queue worker (locally `php artisan queue:work`). Tailwind scans `resources/js/**/*.js` too (color maps in `Pages/Crm/util.js`).

**Super admin (`/super`, middleware `superadmin`, `App\Http\Controllers\SuperAdmin\*`).** `users.es_super_admin` marks the platform owner (created by `SuperAdminSeeder`: `usuario` "admin" / password "admin"; login accepts email or `usuario`). It is also an account admin limited to **one device: the business number** (`DispositivoController@store` enforces it), which the platform uses to message clients via `App\Services\WhatsappSistema` (account confirmation on register — `users.telefono` is required at signup — and later reminders/OTP); every send is logged in `notificaciones_whatsapp`. The panel lists it apart from the registered clients. It is exempt from the email OTP (`VerificacionSesion::verificada`); its email may stay as the placeholder `admin@superadmin.local` (`SUPER_ADMIN_EMAIL` sets a real one).
- Panel: platform/account usage from `uso_whatsapp` (daily sent/received per instance, incremented by the webhook via `App\Support\UsoWhatsapp`, deduped by message id; history can be backfilled from the API with `EvolutionApi::dailyCounts`).
- Channels: `canales_correo` (SMTP accounts, password encrypted); the active one overrides `MAIL_*` at boot (`App\Support\CorreoSistema::aplicarCanalActivo`, cached under `canal_correo_activo`). Every email is logged in `correos_enviados` through `MessageSending`/`MessageSent` listeners linked by the `X-Registro-Correo` header (Symfony clones the message).
- WABA: `cuentas_waba` (Meta token encrypted) and `App\Services\MetaWaba` call the Graph API directly (account, phone numbers, business profile, templates list/create/delete). The token never reaches the frontend.
- Charts use `Components/GraficoDiario.vue` with the validated `--chart-1/--chart-2` tokens.

**Caching.** `DashboardController` caches per user for 60s under `dashboard:{userId}` (timezone `America/Lima`, last 7 days). Any action that changes a user's devices must `Cache::forget('dashboard:' . Auth::id())`.

**Routes.** All in `routes/web.php` (auth via Breeze in `routes/auth.php`); `routes/api.php` is unused. `/` is the dashboard (admins; `RouteServiceProvider::HOME` is `/chat`); `/up` is the Railway health check. `/api-docs` renders in-app API documentation plus a tester (`ApiTesterController`, throttled) restricted to the user's own instances.

**Frontend.** Pages in `resources/js/Pages` resolved by name from `Inertia::render`. Shared props (`HandleInertiaRequests`): `auth.user`, `flash.message`, `flash.envio` (last status-send summary). Controllers report success via `->with('message', ...)` and errors via `withErrors(['error' => ...])`. Authenticated pages use `Layouts/AuthenticatedLayout.vue` (shadcn sidebar + dark-mode toggle via `composables/useTheme.js`). Global loading spinner is driven by `lib/loading.js` (auto-hooked to Inertia navigation; `withLoading`/`startLoading` also exposed on `window`). Tables use `Components/ui/DataTable.vue` (TanStack) with a per-page `columns.js`.
- shadcn-vue components live in `resources/js/Components/ui` (config in `components.json`, alias `@` → `resources/js`); add new ones via the shadcn-vue CLI rather than hand-writing.
- Product brand is **Hilead** (by Prime Code); guide in `Documentacion/identidad-visual.html`: Poppins everywhere (`font-bold` is remapped to 600; big h1/h2 use `font-normal`, bar/section titles and h3 `font-medium`; `.acento` = underlined brand phrase in a title, `.antetitulo` = small spaced uppercase label; action buttons are pills `rounded-full`, no forced uppercase). Page titles go in `<template #cabecera>` with `Components/Cabecera.vue` (props `antetitulo`, `titulo`, `acento`, `descripcion`; default slot = actions; dotted `.puntos-marca` detail); there is no top bar (only a mobile bar with the menu trigger): the sidebar footer holds the user menu (DropdownMenu: profile, theme, logout) and the collapse trigger, and the sidebar content scrolls on its own, green palette, logo = `Components/ApplicationLogo.vue` (inline SVG "h" monogram, props `showText`/`app`/`onDark`), favicon `public/images/brand/hilead-icon.*`. Token names are legacy but their values are the new palette: `vino` = brand (Pino `#0E4F47` light, Brote `#8DBE6E` dark, via `--vino`), `cacao` = Abismo, `crema` = light green, `celeste` = Brote (dark text on it); `pino/abismo/salvia/brote/viva` exist too; theme-aware `ink`/`surface`. In dark mode the brand is light green, so text on `bg-vino` must be `text-vino-fg` (a CSS rule also fixes `bg-vino text-white`). Never use WhatsApp green `#25D366` or its logo. `BRAND-KIT.md` and `prime-red`/`prime-navy` (now static green/Abismo) are legacy.

## Deployment

Railway (see `docs/DEPLOY-RAILWAY.md`): Railpack builder, `npm run build`, pre-deploy `railway/init-app.sh` runs `migrate --force` and rebuilds config/route/view/event caches — because config is cached, read env only through `config()` (never `env()` outside `config/`). Uses `DATABASE_URL` (Laravel 10 name), `SESSION_DRIVER=database`, and HTTPS is forced in production (`AppServiceProvider`). Uploaded status media needs a volume at `/app/storage/app` to survive deploys.

`docs/WHATSAPP-OTP.md` documents sending text/OTP messages through the same API for other backends.
