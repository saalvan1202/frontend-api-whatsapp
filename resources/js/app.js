import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { setupInertiaLoading, withLoading, startLoading, stopLoading, useLoading } from './lib/loading';
import GlobalLoadingSpinner from './Components/GlobalLoadingSpinner.vue';
import { registrarServiceWorker } from './lib/push';

// Global helper access
window.withLoading = withLoading;
window.startLoading = startLoading;
window.stopLoading = stopLoading;

const appName = import.meta.env.VITE_APP_NAME || 'Hilead';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        setupInertiaLoading();
        return createApp({
            render: () => h('div', { class: 'prime-app-root' }, [
                h(App, props),
                h(GlobalLoadingSpinner)
            ])
        })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#FF0000',
        showSpinner: false,
    },
});

// App instalable y notificaciones push (public/sw.js).
registrarServiceWorker();
