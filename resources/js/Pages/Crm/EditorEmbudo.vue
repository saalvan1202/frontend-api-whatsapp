<script setup>
// Editor de un embudo (nombre, prefijo, color, cómo entra, etapas con su criterio y mensajes automáticos,
// avance con IA y campos). Se abre desde su tablero.
import { computed, nextTick, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { ArrowDown, ArrowRightCircle, ArrowUp, CalendarPlus, ChevronDown, Loader2, MessageSquareText, Plus, Sparkles, Trash2, Undo2, UserCheck, X } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';
import { COLORES, MODOS_AVANCE, TIPOS_CAMPO, TIPOS_ETAPA, VARIABLES_MENSAJE, color, esperaTexto } from './util';

const props = defineProps({
    show: { type: Boolean, default: false },
    embudo: { type: Object, default: null },
    colores: { type: Array, default: () => [] },
    tiposCampo: { type: Array, default: () => [] },
    // Abre con una etapa nueva lista para escribir (la columna "+ Agregar etapa" del tablero).
    conEtapaNueva: { type: Boolean, default: false },
    // completo | automatizaciones (solo mensajes automáticos, criterio y avance con IA de una etapa: el rayo de cada columna).
    modo: { type: String, default: 'completo' },
    etapaId: { type: Number, default: null },
    iaDisponible: { type: Boolean, default: false },
    // Personas del equipo, para elegir el responsable del embudo.
    equipo: { type: Array, default: () => [] },
});
const soloAuto = computed(() => props.modo === 'automatizaciones');
const etapaSola = computed(() => (soloAuto.value && props.etapaId ? props.embudo?.etapas.find((e) => e.id === props.etapaId) : null));
const visible = (et) => !etapaSola.value || et.id === props.etapaId;
const emit = defineEmits(['cerrar']);

const form = useForm({
    nombre: '', prefijo: '', descripcion: '', color: 'vino', activo: true, etapas: [], campos: [], descripcionIa: '', palabrasTexto: '',
    avance: { modo: 'apagado', cerrar: false, respuestas: true },
    id_responsable: null,
});

const MAX_MENSAJES = 3;
const ESPERAS = [0, 5, 15, 30, 60, 120, 240, 1440, 2880];
const esperas = (m) => (ESPERAS.includes(Number(m)) ? ESPERAS : [...ESPERAS, Number(m)].sort((a, b) => a - b));

const cargar = () => {
    const e = props.embudo;
    if (!e) return;
    form.clearErrors();
    form.nombre = e.nombre;
    form.prefijo = e.prefijo || '';
    form.descripcion = e.descripcion || '';
    form.descripcionIa = e.entrada?.descripcion || '';
    form.palabrasTexto = (e.entrada?.palabras || []).join(', ');
    form.color = e.color;
    form.activo = e.activo;
    form.avance = { modo: 'apagado', cerrar: false, respuestas: true, ...(e.avance || {}) };
    form.id_responsable = e.id_responsable ?? null;
    form.etapas = e.etapas.map((x) => ({
        ...x, criterio: x.criterio || '', mensajes: (x.mensajes || []).map((m) => ({ ...m })), expandida: false,
        mover: x.mover ? { ...x.mover, destino: String(x.mover.destino) } : moverVacio(), moverGuardado: !!x.mover,
        reunion: x.reunion ? { ...x.reunion } : reunionVacia(), reunionGuardada: !!x.reunion,
    }));
    form.campos = (e.campos || []).map((c) => ({ ...c, opcionesTexto: (c.opciones || []).join(', ') }));
    if (props.conEtapaNueva) {
        agregarEtapa();
        nextTick(() => document.querySelector('[data-etapa-nueva]')?.focus());
    }
};
watch(() => props.show, (v) => { if (v) cargar(); }, { immediate: true });

// "Pasar a otra etapa" automáticamente: cuándo y a cuál.
const CUANDO_MOVER = {
    entrar: 'Al entrar a esta etapa',
    mensajes: 'Después de enviar los mensajes automáticos',
    respuesta: 'Cuando el cliente responda',
};
const moverVacio = () => ({ activo: false, cuando: 'entrar', minutos: 0, destino: 'siguiente' });
// "Agendar reunión" al entrar: quien mueve el caso aquí elige fecha y hora (Google Meet) y se envía el enlace con este mensaje.
const MENSAJE_REUNION = 'Hola {nombre}, te comparto el enlace de nuestra reunión del {fecha} a las {hora}:\n{enlace}';
const reunionVacia = () => ({ activo: false, duracion: 30, mensaje: MENSAJE_REUNION });
const VARIABLES_REUNION = [['{fecha}', 'Fecha'], ['{hora}', 'Hora'], ['{enlace}', 'Enlace de Meet'], ...VARIABLES_MENSAJE];
const siguienteDe = (et) => form.etapas[form.etapas.indexOf(et) + 1] || null;
// Otras etapas ya guardadas (las nuevas aún no tienen id: se eligen como "siguiente" o después de guardar).
const destinos = (et) => form.etapas.filter((x) => x !== et && x.id);
const esperaMover = (m) => (Number(m) ? esperaTexto(m).replace(/^./, (c) => c.toUpperCase()) : 'De inmediato');
const resumenMover = (et) => {
    const d = et.mover.destino === 'siguiente' ? siguienteDe(et)?.nombre : form.etapas.find((x) => String(x.id) === et.mover.destino)?.nombre;
    if (!d) return 'No hay una etapa siguiente: elige a cuál pasa.';
    const espera = et.mover.cuando !== 'respuesta' && Number(et.mover.minutos) ? ` (${esperaTexto(et.mover.minutos).replace(/^a(l)? /, '')} después)` : '';
    const cuando = { entrar: 'apenas entra aquí', mensajes: et.mensajes.some((m) => m.activo) ? 'después de enviar sus mensajes' : 'al entrar (no hay mensajes activos)', respuesta: 'cuando el cliente responde' }[et.mover.cuando];
    return `El caso pasa a «${d}» ${cuando}${espera}.`;
};

const moverEtapa = (i, d) => {
    const j = i + d;
    if (j < 0 || j >= form.etapas.length) return;
    const arr = [...form.etapas];
    [arr[i], arr[j]] = [arr[j], arr[i]];
    form.etapas = arr;
};
const agregarEtapa = () => {
    // Las etapas nuevas van antes de las de cierre.
    const i = form.etapas.findIndex((e) => e.tipo !== 'abierta');
    const nueva = { id: null, nombre: '', color: 'azul', tipo: 'abierta', casos: 0, nueva: true, criterio: '', mensajes: [], expandida: false, mover: moverVacio(), moverGuardado: false, reunion: reunionVacia(), reunionGuardada: false };
    const arr = [...form.etapas];
    arr.splice(i === -1 ? arr.length : i, 0, nueva);
    form.etapas = arr;
};
const quitarEtapa = (i) => { form.etapas = form.etapas.filter((_, k) => k !== i); };

// Mensajes automáticos de una etapa.
const agregarMensaje = (et) => {
    if (et.mensajes.length >= MAX_MENSAJES) return;
    et.mensajes.push({ texto: '', minutos: 0, activo: true });
    et.expandida = true;
    // Con IA, el mensaje nuevo llega ya escrito (se puede editar o pedir otra versión).
    if (props.iaDisponible && et.nombre.trim()) redactar(et, et.mensajes[et.mensajes.length - 1]);
};

// La IA escribe el mensaje (si está vacío) o propone una versión mejorada que se acepta o descarta.
// Estado temporal en cada mensaje: ia (consultando), sugerencia, anterior (para deshacer), iaError. No se guarda.
const redactar = async (et, m) => {
    if (!props.iaDisponible || m.ia) return;
    if (!et.nombre.trim()) { m.iaError = 'Ponle nombre a la etapa primero.'; return; }
    const base = m.texto.trim();
    m.ia = true;
    m.iaError = '';
    try {
        const { data } = await axios.post(route('crm.embudos.mensaje-ia', props.embudo.id), {
            etapa: et.nombre, tipo: et.tipo, criterio: et.criterio || null, minutos: Number(m.minutos) || 0, texto: base || null,
        }, { silent: true });
        if (!base && !m.texto.trim()) m.texto = data.texto;
        else m.sugerencia = data.texto;
    } catch (e) {
        m.iaError = e.response?.status === 429 ? 'Muchas consultas seguidas: espera un minuto.' : (e.response?.data?.error || 'No se pudo consultar a la IA.');
    } finally {
        m.ia = false;
    }
};
const usarSugerencia = (m) => { m.anterior = m.texto; m.texto = m.sugerencia; m.sugerencia = ''; };
const deshacer = (m) => { m.texto = m.anterior; m.anterior = undefined; };
const insertarVariable = (m, v) => { m.texto = `${m.texto}${m.texto && !m.texto.endsWith(' ') ? ' ' : ''}${v}`; };

const agregarCampo = () => { form.campos = [...form.campos, { clave: null, nombre: '', tipo: 'texto', opcionesTexto: '' }]; };
const quitarCampo = (i) => { form.campos = form.campos.filter((_, k) => k !== i); };

const guardar = () => {
    form.transform(({ descripcionIa, palabrasTexto, ...d }) => ({
        ...d,
        entrada: { descripcion: descripcionIa, palabras: palabrasTexto.split(',').map((p) => p.trim()).filter(Boolean) },
        etapas: d.etapas.map(({ id, nombre, color: c, tipo, criterio, mensajes, mover, moverGuardado, reunion, reunionGuardada }) => ({
            id, nombre, color: c, tipo, criterio: criterio || null,
            mensajes: mensajes.map((m) => ({ texto: m.texto, minutos: Number(m.minutos) || 0, activo: m.activo })),
            // Apagada se conserva si ya existía (para volver a activarla tal cual).
            mover: mover.activo || moverGuardado ? { activo: mover.activo, cuando: mover.cuando, minutos: Number(mover.minutos) || 0, destino: String(mover.destino) } : null,
            reunion: reunion.activo || reunionGuardada ? { activo: reunion.activo, duracion: Number(reunion.duracion) || 30, mensaje: reunion.mensaje } : null,
        })),
        campos: d.campos.map((c) => ({
            clave: c.clave, nombre: c.nombre, tipo: c.tipo,
            opciones: c.tipo === 'opcion' ? c.opcionesTexto.split(',').map((o) => o.trim()).filter(Boolean) : [],
        })),
    })).put(route('crm.embudos.update', props.embudo.id), {
        preserveScroll: true,
        onSuccess: () => emit('cerrar'),
    });
};

const eliminar = () => {
    if (confirm(`¿Eliminar el embudo «${props.embudo.nombre}»?`)) {
        router.delete(route('crm.embudos.destroy', props.embudo.id), { onSuccess: () => emit('cerrar') });
    }
};

// Errores de validación (incluye los de cada fila: etapas.0.nombre…).
const errores = computed(() => Object.values(form.errors));
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('cerrar')">
        <form v-if="embudo" class="space-y-6 p-6" @submit.prevent="guardar">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="antetitulo mb-1.5">{{ soloAuto ? `Automatizaciones e IA · ${embudo.nombre}` : 'Configurar embudo' }}</p>
                    <h3 class="text-2xl font-normal text-ink">{{ etapaSola ? etapaSola.nombre : embudo.nombre }}</h3>
                    <p v-if="soloAuto" class="mt-1 text-sm text-ink/55">{{ etapaSola ? 'Mensajes que se envían solos cuando un caso entra a esta etapa y cuándo la IA debe pasar un caso aquí.' : 'Mensajes que se envían solos al entrar a cada etapa y cómo la IA avanza los casos.' }}</p>
                </div>
                <label v-if="!soloAuto" class="flex items-center gap-2 pt-1 text-sm text-ink/70">
                    <input v-model="form.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> Activo
                </label>
            </div>

            <div v-if="errores.length" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">
                <p v-for="(m, i) in errores" :key="i">{{ m }}</p>
            </div>

            <div v-if="!soloAuto" class="grid gap-4 sm:grid-cols-[1fr_auto]">
                <div class="grid grid-cols-[1fr_6rem] gap-3">
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-ink">Nombre</span>
                        <input v-model="form.nombre" required maxlength="80" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                    <label class="block text-sm" title="Identifica el tipo de caso: VEN-0012">
                        <span class="mb-1 block font-medium text-ink">Prefijo</span>
                        <input v-model="form.prefijo" required maxlength="6" class="w-full rounded-xl border-border bg-surface uppercase text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                </div>
                <div class="text-sm">
                    <span class="mb-1 block font-medium text-ink">Color</span>
                    <div class="flex flex-wrap gap-1.5 pt-1.5">
                        <button
                            v-for="c in colores"
                            :key="c"
                            type="button"
                            class="size-6 rounded-full transition"
                            :class="[COLORES[c].dot, form.color === c ? 'ring-2 ring-ink/50 ring-offset-2 ring-offset-card' : 'opacity-70 hover:opacity-100']"
                            :title="c"
                            @click="form.color = c"
                        ></button>
                    </div>
                </div>
                <label class="block text-sm sm:col-span-2">
                    <span class="mb-1 block font-medium text-ink">Descripción</span>
                    <input v-model="form.descripcion" maxlength="255" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                </label>
            </div>

            <!-- Etapas -->
            <section>
                <div v-if="!etapaSola" class="mb-2 flex items-end justify-between">
                    <div>
                        <p class="font-medium text-ink">{{ soloAuto ? 'Mensajes y criterio por etapa' : 'Etapas' }}</p>
                        <p class="text-xs text-ink/50">{{ soloAuto ? 'Hasta 3 mensajes por etapa. El criterio le dice a la IA cuándo un caso debe pasar a esa etapa.' : 'Las columnas del tablero, en orden. Las de tipo «Ganada», «Perdida» o «Terminada» cierran el caso.' }}</p>
                    </div>
                    <button v-if="!soloAuto" type="button" class="flex items-center gap-1 rounded-full px-3 py-1 text-sm font-medium text-vino hover:bg-vino-subtle" @click="agregarEtapa"><Plus class="size-4" /> Etapa</button>
                </div>
                <div class="space-y-2">
                    <div
                        v-for="(et, i) in form.etapas"
                        v-show="visible(et)"
                        :key="et.id ?? `n${i}`"
                        class="rounded-xl border bg-surface/50"
                        :class="et.nueva ? 'border-vino/50 ring-2 ring-vino/15' : 'border-border'"
                    >
                        <div v-if="soloAuto && !etapaSola" class="flex items-center gap-2 px-3 pt-2.5">
                            <span class="size-3 shrink-0 rounded-full" :class="color(et.color).dot"></span>
                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{{ et.nombre }}</span>
                            <span class="shrink-0 text-xs text-ink/45">{{ TIPOS_ETAPA[et.tipo].nombre }}</span>
                        </div>
                        <div v-else-if="!soloAuto" class="flex items-center gap-2 p-2">
                            <div class="flex flex-col">
                                <button type="button" class="text-ink/40 hover:text-ink disabled:opacity-20" :disabled="i === 0" title="Subir" @click="moverEtapa(i, -1)"><ArrowUp class="size-3.5" /></button>
                                <button type="button" class="text-ink/40 hover:text-ink disabled:opacity-20" :disabled="i === form.etapas.length - 1" title="Bajar" @click="moverEtapa(i, 1)"><ArrowDown class="size-3.5" /></button>
                            </div>
                            <select v-model="et.color" class="w-24 rounded-lg border-border bg-card py-1 text-xs text-ink focus:border-vino focus:ring-vino/30" title="Color">
                                <option v-for="c in colores" :key="c" :value="c">{{ c }}</option>
                            </select>
                            <span class="size-3 shrink-0 rounded-full" :class="color(et.color).dot"></span>
                            <input
                                v-model="et.nombre"
                                required
                                maxlength="60"
                                placeholder="Nombre de la etapa"
                                :data-etapa-nueva="et.nueva ? '' : null"
                                class="min-w-0 flex-1 rounded-lg border-border bg-card py-1 text-sm text-ink focus:border-vino focus:ring-vino/30"
                            />
                            <select v-model="et.tipo" class="w-28 rounded-lg border-border bg-card py-1 text-xs text-ink focus:border-vino focus:ring-vino/30" :title="TIPOS_ETAPA[et.tipo].ayuda">
                                <option v-for="(t, k) in TIPOS_ETAPA" :key="k" :value="k">{{ t.nombre }}</option>
                            </select>
                            <span v-if="et.casos" class="shrink-0 text-xs tabular-nums text-ink/40" title="Casos abiertos en la etapa">{{ et.casos }}</span>
                            <!-- Automatizaciones e IA de la etapa -->
                            <button
                                type="button"
                                class="flex shrink-0 items-center gap-1 rounded-full px-2 py-1 text-xs transition"
                                :class="et.expandida || et.mensajes.length || et.criterio || et.reunion?.activo ? 'bg-vino-subtle text-vino' : 'text-ink/45 hover:bg-card hover:text-ink'"
                                :title="et.expandida ? 'Ocultar' : 'Mensajes automáticos y criterio para la IA'"
                                @click="et.expandida = !et.expandida"
                            >
                                <Sparkles v-if="et.criterio" class="size-3.5" />
                                <MessageSquareText class="size-3.5" />
                                <span v-if="et.mensajes.length" class="tabular-nums">{{ et.mensajes.length }}</span>
                                <ChevronDown class="size-3.5 transition" :class="{ 'rotate-180': et.expandida }" />
                            </button>
                            <button
                                type="button"
                                class="rounded-lg p-1 text-ink/40 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30"
                                :disabled="et.casos > 0 || form.etapas.length <= 2"
                                :title="et.casos ? 'Tiene casos: muévelos antes de quitarla' : 'Quitar'"
                                @click="quitarEtapa(i)"
                            ><X class="size-4" /></button>
                        </div>

                        <div v-if="et.expandida || soloAuto" class="space-y-4 px-3 pb-3 pt-3" :class="{ 'border-t border-border': !soloAuto }">
                            <label class="block">
                                <span class="mb-1 flex items-center gap-1 text-xs font-medium text-ink/60"><Sparkles class="size-3.5" /> ¿Cuándo entra un caso aquí? <span class="font-normal text-ink/40">(lo lee la IA)</span></span>
                                <input
                                    v-model="et.criterio"
                                    maxlength="300"
                                    placeholder="Ej: El cliente pide o acepta una reunión"
                                    class="w-full rounded-lg border-border bg-card py-1.5 text-sm text-ink focus:border-vino focus:ring-vino/30"
                                />
                                <span v-if="form.avance.modo === 'apagado'" class="mt-1 block text-[11px] text-ink/40">Se usa cuando actives el avance con IA (más abajo).</span>
                            </label>

                            <div>
                                <div class="mb-1.5 flex items-center justify-between">
                                    <span class="flex items-center gap-1 text-xs font-medium text-ink/60"><MessageSquareText class="size-3.5" /> Mensajes automáticos al entrar a esta etapa</span>
                                    <button
                                        v-if="et.mensajes.length < MAX_MENSAJES"
                                        type="button"
                                        class="flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium text-vino hover:bg-vino-subtle"
                                        @click="agregarMensaje(et)"
                                    ><Plus class="size-3.5" /> Mensaje</button>
                                </div>
                                <p v-if="!et.mensajes.length" class="rounded-lg border border-dashed border-border py-3 text-center text-xs text-ink/40">
                                    Sin mensajes. Se envían por WhatsApp al cliente del caso, por el número con el que escribió.
                                </p>
                                <div class="space-y-2">
                                    <div v-for="(m, k) in et.mensajes" :key="k" class="rounded-lg border border-border bg-card p-2" :class="{ 'opacity-60': !m.activo }">
                                        <textarea
                                            v-model="m.texto"
                                            rows="2"
                                            maxlength="1000"
                                            :disabled="m.ia && !m.texto"
                                            :placeholder="m.ia ? 'La IA está escribiendo el mensaje…' : 'Hola {nombre}, recibimos tu consulta. Tu código es {caso}.'"
                                            class="w-full resize-y rounded-lg border-border bg-surface/50 text-sm text-ink focus:border-vino focus:ring-vino/30"
                                        ></textarea>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <button
                                                v-for="v in VARIABLES_MENSAJE"
                                                :key="v[0]"
                                                type="button"
                                                class="rounded-full bg-surface px-2 py-0.5 font-mono text-[11px] text-ink/60 hover:bg-vino-subtle hover:text-vino"
                                                :title="v[1]"
                                                @click="insertarVariable(m, v[0])"
                                            >{{ v[0] }}</button>
                                            <button
                                                v-if="iaDisponible"
                                                type="button"
                                                :disabled="m.ia"
                                                class="flex items-center gap-1 rounded-full bg-vino-subtle px-2.5 py-0.5 text-[11px] font-medium text-vino transition hover:bg-vino/15 disabled:opacity-60"
                                                :title="m.texto.trim() ? 'La IA propone una versión más clara (tú decides si la usas)' : 'La IA escribe el mensaje para esta etapa'"
                                                @click="redactar(et, m)"
                                            >
                                                <Loader2 v-if="m.ia" class="size-3 animate-spin" /><Sparkles v-else class="size-3" />
                                                {{ m.ia ? 'Escribiendo…' : (m.texto.trim() ? 'Mejorar con IA' : 'Crear con IA') }}
                                            </button>
                                            <button v-if="m.anterior !== undefined && !m.sugerencia" type="button" class="flex items-center gap-1 text-[11px] text-ink/50 hover:text-ink" title="Volver al texto anterior" @click="deshacer(m)">
                                                <Undo2 class="size-3" /> Deshacer
                                            </button>
                                            <div class="ml-auto flex items-center gap-2">
                                                <select v-model.number="m.minutos" class="rounded-lg border-border bg-surface py-0.5 text-xs text-ink focus:border-vino focus:ring-vino/30" title="Cuándo se envía">
                                                    <option v-for="op in esperas(m.minutos)" :key="op" :value="op">{{ esperaTexto(op).replace(/^./, (c) => c.toUpperCase()) }}</option>
                                                </select>
                                                <label class="flex items-center gap-1 text-xs text-ink/60">
                                                    <input v-model="m.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> Activo
                                                </label>
                                                <button type="button" class="rounded p-0.5 text-ink/40 hover:text-red-600" title="Quitar mensaje" @click="et.mensajes.splice(k, 1)"><X class="size-3.5" /></button>
                                            </div>
                                        </div>
                                        <p v-if="m.iaError" class="mt-1.5 text-[11px] text-red-600 dark:text-red-400">{{ m.iaError }}</p>
                                        <!-- Propuesta de la IA para un texto que ya existía -->
                                        <div v-if="m.sugerencia" class="mt-2 rounded-lg border border-vino/30 bg-vino-subtle/50 p-2.5">
                                            <p class="mb-1 flex items-center gap-1 text-[11px] font-medium text-vino"><Sparkles class="size-3" /> Sugerencia de la IA</p>
                                            <p class="whitespace-pre-line text-sm text-ink">{{ m.sugerencia }}</p>
                                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                                <button type="button" class="rounded-full bg-vino px-3 py-1 text-xs font-medium text-vino-fg hover:bg-vino-hover" @click="usarSugerencia(m)">Usar esta versión</button>
                                                <button type="button" :disabled="m.ia" class="flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium text-vino hover:bg-vino-subtle disabled:opacity-60" @click="redactar(et, m)">
                                                    <Loader2 v-if="m.ia" class="size-3 animate-spin" /> Otra versión
                                                </button>
                                                <button type="button" class="rounded-full px-3 py-1 text-xs text-ink/55 hover:bg-surface" @click="m.sugerencia = ''">Descartar</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <p v-if="et.mensajes.length" class="mt-1.5 text-[11px] text-ink/40">Si el caso sale de la etapa antes de la espera, ese mensaje ya no se envía.</p>
                            </div>

                            <!-- Pasar a otra etapa automáticamente -->
                            <div class="rounded-lg border border-border bg-card p-2.5" :class="{ 'border-vino/40': et.mover.activo }">
                                <label class="flex cursor-pointer items-center justify-between gap-3">
                                    <span class="flex items-center gap-1 text-xs font-medium" :class="et.mover.activo ? 'text-vino' : 'text-ink/60'">
                                        <ArrowRightCircle class="size-3.5" /> Pasar a otra etapa automáticamente
                                    </span>
                                    <input v-model="et.mover.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" />
                                </label>
                                <template v-if="et.mover.activo">
                                    <div class="mt-2.5 grid gap-2 sm:grid-cols-[1fr_auto]">
                                        <label class="block">
                                            <span class="mb-1 block text-[11px] text-ink/50">Cuándo</span>
                                            <select v-model="et.mover.cuando" class="w-full rounded-lg border-border bg-surface py-1 text-xs text-ink focus:border-vino focus:ring-vino/30">
                                                <option v-for="(t, k) in CUANDO_MOVER" :key="k" :value="k">{{ t }}</option>
                                            </select>
                                        </label>
                                        <label v-if="et.mover.cuando !== 'respuesta'" class="block">
                                            <span class="mb-1 block text-[11px] text-ink/50">Espera</span>
                                            <select v-model.number="et.mover.minutos" class="w-full rounded-lg border-border bg-surface py-1 text-xs text-ink focus:border-vino focus:ring-vino/30">
                                                <option v-for="op in esperas(et.mover.minutos)" :key="op" :value="op">{{ esperaMover(op) }}</option>
                                            </select>
                                        </label>
                                        <label class="block sm:col-span-2">
                                            <span class="mb-1 block text-[11px] text-ink/50">Pasa a</span>
                                            <select v-model="et.mover.destino" class="w-full rounded-lg border-border bg-surface py-1 text-xs text-ink focus:border-vino focus:ring-vino/30">
                                                <option value="siguiente">Siguiente etapa{{ siguienteDe(et) ? ` (${siguienteDe(et).nombre || 'sin nombre'})` : ' (no hay)' }}</option>
                                                <option v-for="x in destinos(et)" :key="x.id" :value="String(x.id)">{{ x.nombre }}</option>
                                            </select>
                                        </label>
                                    </div>
                                    <p class="mt-2 text-[11px] text-ink/50">{{ resumenMover(et) }} Si alguien lo mueve antes, no pasa nada.</p>
                                </template>
                            </div>

                            <!-- Agendar reunión de Google Meet al entrar -->
                            <div class="rounded-lg border border-border bg-card p-2.5" :class="{ 'border-vino/40': et.reunion.activo }">
                                <label class="flex cursor-pointer items-center justify-between gap-3">
                                    <span class="flex items-center gap-1 text-xs font-medium" :class="et.reunion.activo ? 'text-vino' : 'text-ink/60'">
                                        <CalendarPlus class="size-3.5" /> Agendar reunión de Google Meet al entrar
                                    </span>
                                    <input v-model="et.reunion.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" />
                                </label>
                                <template v-if="et.reunion.activo">
                                    <p class="mt-1.5 text-[11px] text-ink/50">
                                        Al mover un caso a esta etapa se pregunta la fecha y la hora; se crea la reunión en Google Calendar y se envía el enlace al cliente por WhatsApp.
                                        Si la IA o una automatización mueve el caso, la tarjeta muestra «Agendar reunión».
                                    </p>
                                    <label class="mt-2.5 block">
                                        <span class="mb-1 block text-[11px] text-ink/50">Duración</span>
                                        <select v-model.number="et.reunion.duracion" class="w-full rounded-lg border-border bg-surface py-1 text-xs text-ink focus:border-vino focus:ring-vino/30 sm:w-48">
                                            <option :value="15">15 minutos</option>
                                            <option :value="30">30 minutos</option>
                                            <option :value="45">45 minutos</option>
                                            <option :value="60">1 hora</option>
                                            <option :value="90">1 hora y media</option>
                                            <option :value="120">2 horas</option>
                                        </select>
                                    </label>
                                    <label class="mt-2 block">
                                        <span class="mb-1 block text-[11px] text-ink/50">Mensaje con el enlace</span>
                                        <textarea
                                            v-model="et.reunion.mensaje"
                                            rows="3"
                                            maxlength="1000"
                                            class="w-full resize-y rounded-lg border-border bg-surface/50 text-sm text-ink focus:border-vino focus:ring-vino/30"
                                        ></textarea>
                                    </label>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                        <button
                                            v-for="v in VARIABLES_REUNION"
                                            :key="v[0]"
                                            type="button"
                                            class="rounded-full bg-surface px-2 py-0.5 font-mono text-[11px] text-ink/60 hover:bg-vino-subtle hover:text-vino"
                                            :title="v[1]"
                                            @click="et.reunion.mensaje = `${et.reunion.mensaje}${et.reunion.mensaje && !et.reunion.mensaje.endsWith(' ') ? ' ' : ''}${v[0]}`"
                                        >{{ v[0] }}</button>
                                    </div>
                                    <p v-if="!et.reunion.mensaje.includes('{enlace}')" class="mt-1.5 text-[11px] text-amber-700 dark:text-amber-300">El mensaje no tiene {enlace}: el cliente no recibirá el enlace de Meet.</p>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Avance con IA -->
            <section class="space-y-3 rounded-xl border border-border bg-surface/40 p-4">
                <div>
                    <p class="flex items-center gap-1.5 font-medium text-ink"><Sparkles class="size-4 text-vino" /> Avance de etapas con IA</p>
                    <p class="text-xs text-ink/50">La IA lee la conversación del caso y, según el criterio de cada etapa, propone o hace el cambio. «Gracias», «ok» o emojis no lo mueven.<template v-if="etapaSola"> Esto vale para todo el embudo.</template></p>
                </div>
                <div class="grid gap-2 sm:grid-cols-3">
                    <button
                        v-for="(m, k) in MODOS_AVANCE"
                        :key="k"
                        type="button"
                        class="rounded-xl border p-3 text-left transition"
                        :class="form.avance.modo === k ? 'border-vino bg-vino-subtle/60 ring-1 ring-vino/30' : 'border-border bg-card hover:border-vino/40'"
                        @click="form.avance.modo = k"
                    >
                        <p class="text-sm font-medium" :class="form.avance.modo === k ? 'text-vino' : 'text-ink'">{{ m.nombre }}</p>
                        <p class="mt-0.5 text-xs leading-snug text-ink/55">{{ m.ayuda }}</p>
                    </button>
                </div>
                <div class="space-y-2 pt-1" :class="{ 'pointer-events-none opacity-40': form.avance.modo === 'apagado' }">
                    <label class="flex items-start gap-2 text-sm text-ink">
                        <input v-model="form.avance.respuestas" type="checkbox" class="mt-0.5 rounded border-border text-vino focus:ring-vino/30" />
                        <span>Tener en cuenta también nuestras respuestas <span class="block text-xs text-ink/50">Ej: si escribes «Te agendo el jueves a las 3», puede pasar el caso a la etapa de reunión.</span></span>
                    </label>
                    <label class="flex items-start gap-2 text-sm text-ink" :class="{ 'opacity-50': form.avance.modo !== 'automatico' }">
                        <input v-model="form.avance.cerrar" :disabled="form.avance.modo !== 'automatico'" type="checkbox" class="mt-0.5 rounded border-border text-vino focus:ring-vino/30" />
                        <span>Permitir que la IA cierre casos sola <span class="block text-xs text-ink/50">Etapas Ganada, Perdida o Terminada. Si no, el cierre siempre queda como sugerencia.</span></span>
                    </label>
                </div>
            </section>
            <!-- Cómo entra -->
            <section v-if="!soloAuto" class="space-y-3 rounded-xl border border-border bg-surface/40 p-4">
                <div>
                    <p class="font-medium text-ink">¿Qué casos entran a este embudo?</p>
                    <p class="text-xs text-ink/50">La cola de entrada usa esto para enviar aquí las conversaciones nuevas.</p>
                </div>
                <label class="block text-sm">
                    <span class="mb-1 block text-xs font-medium text-ink/60">Palabras clave (separadas por coma): si el cliente escribe una, entra aquí sin usar IA</span>
                    <input v-model="form.palabrasTexto" maxlength="1200" placeholder="precio, cotización, comprar, planes" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30" />
                </label>
                <label class="block text-sm">
                    <span class="mb-1 flex items-center gap-1 text-xs font-medium text-ink/60"><Sparkles class="size-3.5" /> Descripción para la IA</span>
                    <textarea v-model="form.descripcionIa" rows="2" maxlength="500" placeholder="Ej: El cliente quiere comprar, cotizar o pide información de planes o precios." class="w-full resize-none rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30"></textarea>
                </label>
                <label class="block text-sm">
                    <span class="mb-1 flex items-center gap-1 text-xs font-medium text-ink/60"><UserCheck class="size-3.5" /> Responsable del embudo</span>
                    <select v-model="form.id_responsable" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30">
                        <option :value="null">Sin responsable (los casos quedan con el coordinador de entrada)</option>
                        <option v-for="p in equipo" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                    </select>
                    <span class="mt-1 block text-[11px] text-ink/45">A quien se derivan los casos que la cola identifica para este embudo (según el modo elegido en Configuración de la cola).</span>
                    <p v-if="form.errors.id_responsable" class="mt-1 text-xs text-red-600">{{ form.errors.id_responsable }}</p>
                </label>
            </section>

            <!-- Campos propios -->
            <section v-if="!soloAuto">
                <div class="mb-2 flex items-end justify-between">
                    <div>
                        <p class="font-medium text-ink">Campos propios</p>
                        <p class="text-xs text-ink/50">Datos que quieres guardar en cada caso (presupuesto, producto, N.º de pedido…).</p>
                    </div>
                    <button type="button" class="flex items-center gap-1 rounded-full px-3 py-1 text-sm font-medium text-vino hover:bg-vino-subtle" @click="agregarCampo"><Plus class="size-4" /> Campo</button>
                </div>
                <p v-if="!form.campos.length" class="rounded-xl border border-dashed border-border py-4 text-center text-xs text-ink/40">Sin campos propios.</p>
                <div class="space-y-2">
                    <div v-for="(c, i) in form.campos" :key="i" class="rounded-xl border border-border bg-surface/50 p-2">
                        <div class="flex items-center gap-2">
                            <input v-model="c.nombre" required maxlength="60" placeholder="Nombre del campo" class="min-w-0 flex-1 rounded-lg border-border bg-card py-1 text-sm text-ink focus:border-vino focus:ring-vino/30" />
                            <select v-model="c.tipo" class="w-28 rounded-lg border-border bg-card py-1 text-xs text-ink focus:border-vino focus:ring-vino/30">
                                <option v-for="t in tiposCampo" :key="t" :value="t">{{ TIPOS_CAMPO[t] }}</option>
                            </select>
                            <button type="button" class="rounded-lg p-1 text-ink/40 hover:text-red-600" title="Quitar" @click="quitarCampo(i)"><X class="size-4" /></button>
                        </div>
                        <input
                            v-if="c.tipo === 'opcion'"
                            v-model="c.opcionesTexto"
                            placeholder="Opciones separadas por coma: Reclamo, Solicitud, Otro"
                            class="mt-2 w-full rounded-lg border-border bg-card py-1 text-xs text-ink focus:border-vino focus:ring-vino/30"
                        />
                    </div>
                </div>
            </section>

            <div class="flex items-center gap-2 border-t border-border pt-4">
                <button
                    v-if="!soloAuto && !embudo.casosAbiertos"
                    type="button"
                    class="flex items-center gap-1.5 rounded-full px-3 py-2 text-sm text-ink/50 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-500/10"
                    @click="eliminar"
                ><Trash2 class="size-4" /> Eliminar embudo</button>
                <span v-else-if="!soloAuto" class="text-xs text-ink/40">Tiene casos abiertos: desactívalo para ocultarlo.</span>
                <div class="ml-auto flex gap-2">
                    <button type="button" class="rounded-full px-4 py-2 text-sm font-medium text-ink/60 hover:bg-surface" @click="emit('cerrar')">Cancelar</button>
                    <button type="submit" :disabled="form.processing" class="rounded-full bg-vino px-5 py-2 text-sm font-medium text-vino-fg hover:bg-vino-hover disabled:opacity-50">{{ soloAuto ? 'Guardar' : 'Guardar embudo' }}</button>
                </div>
            </div>
        </form>
    </Modal>
</template>
