// Estado compartido de la campanita: una sola consulta cada 30 s aunque haya dos campanitas montadas
// (pie del menú en computadora y barra superior en celular). Un push recibido la actualiza al momento.
import { reactive } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';

const INTERVALO = 30000;

export const notificaciones = reactive({ lista: [], noLeidas: 0, cargando: false });

let usuarios = 0;
let temporizador = null;
let quitarNavegacion = null;

export async function cargar() {
    if (document.hidden && notificaciones.lista.length) return;
    try {
        const { data } = await axios.get(route('notificaciones'), { silent: true });
        notificaciones.lista = data.lista;
        notificaciones.noLeidas = data.noLeidas;
        actualizarTitulo();
    } catch {
        // sin conexión o sesión vencida: se reintenta en la siguiente vuelta
    }
}

const alMensajeSw = (e) => { if (e.data?.tipo === 'notificacion') cargar(); };
const alVolver = () => { if (!document.hidden) cargar(); };

export function usarNotificaciones() {
    if (usuarios++ === 0) {
        cargar();
        temporizador = setInterval(cargar, INTERVALO);
        navigator.serviceWorker?.addEventListener('message', alMensajeSw);
        document.addEventListener('visibilitychange', alVolver);
        // Inertia cambia el título al navegar: se vuelve a poner el número.
        quitarNavegacion = router.on('navigate', () => setTimeout(actualizarTitulo, 50));
    }
    return notificaciones;
}

export function soltarNotificaciones() {
    if (--usuarios === 0) {
        clearInterval(temporizador);
        navigator.serviceWorker?.removeEventListener('message', alMensajeSw);
        document.removeEventListener('visibilitychange', alVolver);
        quitarNavegacion?.();
    }
}

export async function marcarLeida(n) {
    if (n.leida) return;
    n.leida = true;
    notificaciones.noLeidas = Math.max(0, notificaciones.noLeidas - 1);
    actualizarTitulo();
    await axios.post(route('notificaciones.leer', n.id), {}, { silent: true }).catch(() => {});
}

export async function marcarTodas() {
    notificaciones.lista.forEach((n) => { n.leida = true; });
    notificaciones.noLeidas = 0;
    actualizarTitulo();
    await axios.post(route('notificaciones.leer-todas'), {}, { silent: true }).catch(() => {});
}

// "(3) Pipeline - Hilead" en la pestaña, y número en el ícono de la app instalada (donde se pueda).
function actualizarTitulo() {
    const n = notificaciones.noLeidas;
    document.title = document.title.replace(/^\(\d+\+?\)\s*/, '');
    if (n) document.title = `(${n > 99 ? '99+' : n}) ${document.title}`;
    if ('setAppBadge' in navigator) (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch?.(() => {});
}
