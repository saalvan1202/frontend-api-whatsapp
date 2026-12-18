import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig(({ mode }) => {
    // DEV_LAN_HOST=192.168.x.x en .env → el servidor de desarrollo se ve desde otros equipos de la red
    // (celular, otra PC). Sin la variable funciona como siempre, solo en esta PC.
    const lan = loadEnv(mode, process.cwd(), '').DEV_LAN_HOST;

    return {
        server: lan
            ? {
                host: '0.0.0.0',
                hmr: { host: lan }, // URL que se anota en public/hot (la que usa el navegador)
                cors: true,
            }
            : undefined,
        plugins: [
            laravel({
                input: 'resources/js/app.js',
                refresh: true,
            }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
        ],
    };
});
