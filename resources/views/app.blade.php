<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Hilead') }}</title>

        <!-- Tema: aplica la clase dark antes de pintar (misma clave que resources/js/composables/useTheme.js) -->
        <script>
            (function () {
                var t = null;
                try { t = localStorage.getItem('prime-theme'); } catch (e) {}
                var dark = t === 'dark' || ((!t || t === 'auto') && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) document.documentElement.classList.add('dark');
            })();
        </script>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
        <link rel="icon" type="image/svg+xml" href="/images/brand/hilead-icon.svg">
        <link rel="icon" type="image/png" sizes="192x192" href="/images/brand/hilead-icon.png">
        <link rel="apple-touch-icon" href="/images/app/apple-touch-icon.png">
        <!-- App instalable (PWA): celular y computadora; las notificaciones push las recibe public/sw.js -->
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Hilead">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="theme-color" content="#F2F7F8" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0A2724" media="(prefers-color-scheme: dark)">
        <meta name="color-scheme" content="light dark">


        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
