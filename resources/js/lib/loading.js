import { reactive, computed } from 'vue';
import { router } from '@inertiajs/vue3';

// Reactive Global Loading State
const state = reactive({
    activeRequests: 0,
    manualLoadings: 0,
    message: 'Cargando...',
});

export const isLoading = computed(() => (state.activeRequests + state.manualLoadings) > 0);
export const loadingMessage = computed(() => state.message || 'Cargando...');

/**
 * Manually increment loading state
 */
export function startLoading(message = 'Cargando...') {
    state.manualLoadings++;
    if (message) state.message = message;
}

/**
 * Manually decrement loading state
 */
export function stopLoading() {
    if (state.manualLoadings > 0) {
        state.manualLoadings--;
    }
}

/**
 * Wraps an async function or Promise automatically managing the loading state
 * @template T
 * @param {() => Promise<T> | Promise<T>} target - Async function or Promise to execute
 * @param {string} [message='Procesando...'] - Optional message
 * @returns {Promise<T>}
 */
export async function withLoading(target, message = 'Procesando...') {
    startLoading(message);
    try {
        if (typeof target === 'function') {
            return await target();
        }
        return await target;
    } finally {
        stopLoading();
    }
}

/**
 * Attaches request/response interceptors to an Axios instance for automatic loading tracking
 * @param {import('axios').AxiosInstance} axiosInstance
 */
export function setupAxiosLoading(axiosInstance) {
    if (!axiosInstance || !axiosInstance.interceptors) return;

    axiosInstance.interceptors.request.use(
        (config) => {
            // Check if request specifically requests no global spinner
            if (!config.silent) {
                state.activeRequests++;
            }
            return config;
        },
        (error) => {
            if (state.activeRequests > 0) state.activeRequests--;
            return Promise.reject(error);
        }
    );

    axiosInstance.interceptors.response.use(
        (response) => {
            if (!response.config?.silent && state.activeRequests > 0) {
                state.activeRequests--;
            }
            return response;
        },
        (error) => {
            if (!error.config?.silent && state.activeRequests > 0) {
                state.activeRequests--;
            }
            return Promise.reject(error);
        }
    );
}

/**
 * Configures Inertia router navigation listeners for automatic loading states
 */
export function setupInertiaLoading() {
    if (typeof window === 'undefined' || !router) return;

    // Las recargas en segundo plano (header X-Silencioso, p. ej. el refresco de Dispositivos) no muestran el indicador.
    const silenciosa = (event) => !!event.detail?.visit?.headers?.['X-Silencioso'];

    router.on('start', (event) => {
        if (!silenciosa(event)) state.activeRequests++;
    });

    router.on('finish', (event) => {
        if (!silenciosa(event) && state.activeRequests > 0) {
            state.activeRequests--;
        }
    });
}

/**
 * Vue Composable for component-level or global loading control
 */
export function useLoading() {
    return {
        isLoading,
        loadingMessage,
        startLoading,
        stopLoading,
        withLoading,
    };
}
