<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Prime Code | Software Solutions') }}</title>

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
        <link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
        <link rel="icon" type="image/png" href="/images/brand/prime-code-icon.png">
        <link rel="apple-touch-icon" href="/images/brand/prime-code-icon.png">
        <meta name="theme-color" content="#241A1C">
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
