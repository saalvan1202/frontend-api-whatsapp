// Notificaciones push y app instalable: registra public/sw.js y suscribe este navegador o celular.
// Android: Chrome directo. iPhone/iPad: iOS 16.4+ y Hilead agregado a la pantalla de inicio desde Safari
// (en Safari normal no existe PushManager).
import axios from 'axios';

export const esIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
export const instalada = () => window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
export const soportado = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

let registro = null;

/** Se llama al iniciar la app: registra el service worker (también lo necesita la instalación). */
export async function registrarServiceWorker() {
    if (!('serviceWorker' in navigator)) return null;
    try {
        registro = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        return registro;
    } catch (e) {
        console.warn('No se pudo registrar el service worker', e);
        return null;
    }
}

const listo = async () => registro || (await navigator.serviceWorker.ready);

/**
 * Estado en este dispositivo:
 *  - ios-instalar: iPhone sin agregar a inicio (primero hay que instalarla)
 *  - no-soportado | bloqueado (el usuario las negó en el navegador) | activo | inactivo
 */
export async function estado() {
    if (!soportado()) return esIos() && !instalada() ? 'ios-instalar' : 'no-soportado';
    if (Notification.permission === 'denied') return 'bloqueado';
    const reg = await listo();
    const sub = await reg.pushManager.getSubscription();
    return sub && Notification.permission === 'granted' ? 'activo' : 'inactivo';
}

const claveBytes = (base64) => {
    const relleno = '='.repeat((4 - (base64.length % 4)) % 4);
    const bin = atob((base64 + relleno).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...bin].map((c) => c.charCodeAt(0)));
};

/** Pide permiso (debe venir de un clic) y guarda la suscripción en el servidor. */
export async function activar(clavePublica) {
    if (!clavePublica) throw new Error('Las notificaciones no están configuradas en el servidor.');
    const permiso = await Notification.requestPermission();
    if (permiso !== 'granted') throw new Error('No diste permiso para las notificaciones.');

    const reg = await listo();
    let sub = await reg.pushManager.getSubscription();
    if (!sub) {
        sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: claveBytes(clavePublica) });
    }
    await axios.post(route('notificaciones.push'), sub.toJSON(), { silent: true });
    return 'activo';
}

export async function desactivar() {
    const reg = await listo();
    const sub = await reg.pushManager.getSubscription();
    if (sub) {
        await axios.delete(route('notificaciones.push.borrar'), { data: { endpoint: sub.endpoint }, silent: true }).catch(() => {});
        await sub.unsubscribe();
    }
    return 'inactivo';
}

/** Si la suscripción ya existe (otra sesión o cambió de usuario), la vuelve a asociar a quien está conectado. */
export async function sincronizar() {
    if (!soportado() || Notification.permission !== 'granted') return;
    const reg = await listo();
    const sub = await reg.pushManager.getSubscription();
    if (sub) await axios.post(route('notificaciones.push'), sub.toJSON(), { silent: true }).catch(() => {});
}
