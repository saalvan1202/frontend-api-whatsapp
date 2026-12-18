// Utilidades del CRM: colores de etapas/embudos, formatos y etiquetas.

// Cada color: punto (dot), etiqueta suave (suave) y borde superior de la columna (borde).
export const COLORES = {
    gris: { dot: 'bg-stone-400', suave: 'bg-stone-100 text-stone-700 dark:bg-stone-500/20 dark:text-stone-300', borde: 'border-t-stone-400' },
    azul: { dot: 'bg-blue-500', suave: 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300', borde: 'border-t-blue-500' },
    celeste: { dot: 'bg-sky-400', suave: 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300', borde: 'border-t-sky-400' },
    verde: { dot: 'bg-emerald-500', suave: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300', borde: 'border-t-emerald-500' },
    amarillo: { dot: 'bg-amber-400', suave: 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300', borde: 'border-t-amber-400' },
    naranja: { dot: 'bg-orange-500', suave: 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300', borde: 'border-t-orange-500' },
    rojo: { dot: 'bg-red-500', suave: 'bg-red-50 text-red-700 dark:bg-red-500/15 dark:text-red-300', borde: 'border-t-red-500' },
    morado: { dot: 'bg-violet-500', suave: 'bg-violet-50 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300', borde: 'border-t-violet-500' },
    rosa: { dot: 'bg-pink-500', suave: 'bg-pink-50 text-pink-700 dark:bg-pink-500/15 dark:text-pink-300', borde: 'border-t-pink-500' },
    vino: { dot: 'bg-vino', suave: 'bg-vino-subtle text-vino', borde: 'border-t-vino' },
};

export const color = (nombre) => COLORES[nombre] || COLORES.gris;

export const TIPOS_ETAPA = {
    abierta: { nombre: 'Abierta', ayuda: 'Se sigue trabajando el caso.' },
    ganada: { nombre: 'Ganada', ayuda: 'Cierra el caso como logrado (venta hecha).' },
    perdida: { nombre: 'Perdida', ayuda: 'Cierra el caso sin lograrlo.' },
    cerrada: { nombre: 'Terminada', ayuda: 'Cierra el caso (resuelto, atendido).' },
};

export const ESTADOS_CASO = {
    cola: ['En cola', 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300'],
    descartado: ['Descartado', 'bg-stone-100 text-stone-600 dark:bg-stone-500/20 dark:text-stone-300'],
    abierto: ['Abierto', 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300'],
    ganado: ['Ganado', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'],
    perdido: ['Perdido', 'bg-red-50 text-red-700 dark:bg-red-500/15 dark:text-red-300'],
    cerrado: ['Terminado', 'bg-stone-100 text-stone-700 dark:bg-stone-500/20 dark:text-stone-300'],
};

export const PRIORIDADES = {
    baja: ['Baja', 'bg-stone-100 text-stone-600 dark:bg-stone-500/20 dark:text-stone-300'],
    media: ['Media', 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300'],
    alta: ['Alta', 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300'],
    urgente: ['Urgente', 'bg-red-50 text-red-700 dark:bg-red-500/15 dark:text-red-300'],
};

// Avance de etapas con IA (por embudo).
export const MODOS_AVANCE = {
    apagado: { nombre: 'Desactivado', ayuda: 'Las etapas las cambia tu equipo.' },
    sugerir: { nombre: 'Sugerir', ayuda: 'La tarjeta muestra la etapa que propone la IA y la aceptas con un clic.' },
    automatico: { nombre: 'Automático', ayuda: 'La IA mueve el caso sola y lo deja en el historial, con opción de deshacer.' },
};

// Variables de los mensajes automáticos.
export const VARIABLES_MENSAJE = [
    ['{nombre}', 'Nombre del cliente'],
    ['{caso}', 'Código del caso'],
    ['{etapa}', 'Etapa'],
    ['{embudo}', 'Embudo'],
    ['{responsable}', 'Responsable'],
];

/** "Al entrar", "a los 30 min", "a las 2 h", "al día". */
export const esperaTexto = (min) => {
    const m = Number(min) || 0;
    if (!m) return 'al entrar';
    if (m < 60) return `a los ${m} min`;
    if (m % 1440 === 0) return m === 1440 ? 'al día siguiente' : `a los ${m / 1440} días`;
    return `a las ${+(m / 60).toFixed(1)} h`;
};

export const TIPOS_CAMPO = { texto: 'Texto', numero: 'Número', fecha: 'Fecha', opcion: 'Opciones' };

const moneda = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN', maximumFractionDigits: 0 });
export const dinero = (v) => (v === null || v === undefined ? '' : moneda.format(v));

/** "hace 3 h", "hace 2 d" — tiempo en la etapa. */
export const hace = (iso) => {
    if (!iso) return '';
    const min = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    if (min < 1) return 'ahora';
    if (min < 60) return `${min} min`;
    const h = Math.round(min / 60);
    if (h < 24) return `${h} h`;
    return `${Math.round(h / 24)} d`;
};

export const fechaHora = (iso) => (iso
    ? new Date(iso).toLocaleString('es-PE', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    : '');

/** Mensaje de error de una respuesta axios (422 con errors o message). */
export const errorDe = (e) => {
    const d = e?.response?.data;
    if (d?.errors) return Object.values(d.errors).flat()[0];
    if (e?.response?.status === 403) return 'No tienes permiso para esta acción.';
    return d?.message || 'No se pudo completar. Intenta de nuevo.';
};
