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
let vistas = null; // ids ya mostrados (null = aún no se cargó la primera vez)

export async function cargar() {
    if (document.hidden && notificaciones.lista.length) return;
    try {
        const { data } = await axios.get(route('notificaciones'), { silent: true });
        const nuevas = vistas ? data.lista.filter((n) => !n.leida && !vistas.has(n.id)) : [];
        vistas = new Set(data.lista.map((n) => n.id));
        notificaciones.lista = data.lista;
        notificaciones.noLeidas = data.noLeidas;
        actualizarTitulo();
        if (nuevas.length) sonar();
    } catch {
        // sin conexión o sesión vencida: se reintenta en la siguiente vuelta
    }
}

// ── Sonido con Hilead abierto ──
// El navegador solo deja reproducir audio después de que la persona tocó la página: el contexto de audio
// se prepara en el primer toque. Es un "ding" de dos tonos generado aquí (sin archivo de sonido).
let audio = null;
const prepararAudio = () => {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        if (audio.state === 'suspended') audio.resume();
    } catch {
        audio = null;
    }
};
if (typeof window !== 'undefined') {
    ['pointerdown', 'keydown'].forEach((e) => window.addEventListener(e, prepararAudio, { passive: true }));
}

export function sonar() {
    navigator.vibrate?.([200, 100, 200]);
    if (!audio || audio.state !== 'running') return;
    const ahora = audio.currentTime;
    [[880, 0], [1320, 0.14]].forEach(([frecuencia, inicio]) => {
        const osc = audio.createOscillator();
        const vol = audio.createGain();
        osc.type = 'sine';
        osc.frequency.value = frecuencia;
        vol.gain.setValueAtTime(0.0001, ahora + inicio);
        vol.gain.exponentialRampToValueAtTime(0.25, ahora + inicio + 0.02);
        vol.gain.exponentialRampToValueAtTime(0.0001, ahora + inicio + 0.35);
        osc.connect(vol).connect(audio.destination);
        osc.start(ahora + inicio);
        osc.stop(ahora + inicio + 0.4);
    });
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
