<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { Archive, Ban, CalendarPlus, Check, Clock, Inbox, KanbanSquare, Loader2, Plus, Search, Settings2, Sparkles, Undo2, UserCheck, UserRound, Video, X, Zap } from 'lucide-vue-next';
import AgendarReunion from './AgendarReunion.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import Modal from '@/Components/Modal.vue';
import DetalleCaso from './DetalleCaso.vue';
import EditorEmbudo from './EditorEmbudo.vue';
import NuevoEmbudo from './NuevoEmbudo.vue';
import { PRIORIDADES, color, dinero, errorDe, hace } from './util';
import { colorAvatar, iniciales } from '../Chat/util';

const props = defineProps({
    embudos: { type: Array, default: () => [] },
    embudo: { type: Object, default: null },
    etapas: { type: Array, default: () => [] },
    casos: { type: Array, default: () => [] },
    equipo: { type: Array, default: () => [] },
    dispositivos: { type: Array, default: () => [] },
    filtros: { type: Object, default: () => ({}) },
    puede: { type: Object, default: () => ({}) },
    diasCerrados: { type: Number, default: 30 },
    vista: { type: String, default: 'embudo' }, // embudo | cola
    colaTotal: { type: Number, default: null },  // null = sin permiso para ver la cola
    colaActiva: { type: Boolean, default: false },
    bandeja: { type: String, default: 'cola' },        // en la cola: cola (por identificar) | descartadas
    descartadasTotal: { type: Number, default: null },
    config: { type: Object, default: null },     // null = sin permiso para configurar embudos
    abrir: { type: String, default: null },
    abrirCaso: { type: Number, default: null }, // ?caso=ID (enlace del aviso de asignación)      // editor | nuevo (desde el menú o al crear un embudo)
    google: { type: Boolean, default: false }, // Google conectado en Integraciones (reuniones de Meet)
});

// ── Reunión de Google Meet: al entrar a una etapa con "Agendar reunión" se pregunta la fecha ──
const reunionCaso = ref(null);
const etapaDe = (c) => props.etapas.find((e) => e.id === c?.idEtapa) || null;
const preguntarReunion = (caso) => {
    if (caso?.reunion?.pendiente && trabaja(caso)) reunionCaso.value = caso;
};
const alAgendar = (c, mensaje) => {
    reunionCaso.value = null;
    alActualizar(c);
    if (mensaje) avisar(mensaje);
};
const fechaReunion = (iso) => new Date(iso).toLocaleString('es-PE', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

// ── Configuración del embudo en su propio tablero ──
const editorAbierto = ref(false);
const conEtapaNueva = ref(false);
const nuevoEmbudo = ref(false);
const modoEditor = ref('completo'); // completo | automatizaciones
const etapaEditor = ref(null);
const configurar = (etapa = false, modo = 'completo', etapaId = null) => {
    conEtapaNueva.value = etapa;
    modoEditor.value = modo;
    etapaEditor.value = etapaId;
    editorAbierto.value = true;
};
// Mensajes automáticos activos y criterio de IA de cada etapa (resalta el rayo de su columna).
const autoEtapa = (id) => {
    const et = props.config?.embudo?.etapas.find((e) => e.id === id);
    return { mensajes: (et?.mensajes || []).filter((m) => m.activo).length, criterio: !!et?.criterio || !!et?.mover?.activo || !!et?.reunion?.activo };
};
watch(() => [props.abrir, props.embudo?.id], () => {
    if (!props.config) return;
    if (props.abrir === 'editor' && props.config.embudo) configurar();
    if (props.abrir === 'nuevo') nuevoEmbudo.value = true;
}, { immediate: true });

const lista = ref([...props.casos]);
watch(() => props.casos, (v) => { lista.value = [...v]; });

const aviso = ref('');
let avisoTimer = null;
const avisar = (t) => {
    aviso.value = t;
    clearTimeout(avisoTimer);
    avisoTimer = setTimeout(() => { aviso.value = ''; }, 4000);
};

// ── Filtros ──
const q = ref(props.filtros.q || '');
const ir = (cambios = {}) => router.get(route('crm'), {
    embudo: props.vista === 'cola' ? 'cola' : props.embudo?.id,
    bandeja: props.vista === 'cola' && props.bandeja === 'descartadas' ? 'descartadas' : undefined,
    q: q.value || undefined,
    asignado: props.filtros.asignado || undefined,
    ...cambios,
}, { preserveState: true, preserveScroll: true, replace: true });
let espera = null;
watch(q, () => {
    clearTimeout(espera);
    espera = setTimeout(() => ir(), 350);
});

// ── Columnas ──
const columnas = computed(() => props.etapas.map((e) => {
    const casos = lista.value.filter((c) => c.idEtapa === e.id);
    return { ...e, casos, total: casos.reduce((s, c) => s + (c.valor || 0), 0) };
}));
const totalAbiertos = computed(() => lista.value.filter((c) => c.estado === 'abierto').length);

// ── Arrastrar y soltar ──
const arrastrando = ref(null);
const sobre = ref(null);

const alSoltar = async (etapa) => {
    const caso = arrastrando.value;
    sobre.value = null;
    arrastrando.value = null;
    if (!caso || caso.idEtapa === etapa.id || !trabaja(caso)) return;

    const antes = { ...caso };
    Object.assign(caso, { idEtapa: etapa.id, etapaDesde: new Date().toISOString() });
    try {
        const { data } = await axios.post(route('crm.casos.mover', caso.id), { id_etapa: etapa.id }, { silent: true });
        Object.assign(caso, data.caso);
        preguntarReunion(caso);
    } catch (e) {
        Object.assign(caso, antes);
        avisar(errorDe(e));
    }
};

// ── Detalle ──
const abiertoId = ref(props.abrirCaso);
// Cada uno trabaja sus casos (mover, editar, sugerencias); quien gestiona, todos los que ve.
const yo = usePage().props.auth.user?.id;
const trabaja = (c) => props.puede.gestionar || c?.asignado?.id === yo;
const alActualizar = (c) => {
    const i = lista.value.findIndex((x) => x.id === c.id);
    if (i !== -1) lista.value[i] = { ...lista.value[i], ...c };
};
const alEliminar = (id) => { lista.value = lista.value.filter((c) => c.id !== id); };

// ── Nuevo caso ──
const modal = ref(false);
const nuevo = ref({});
const errores = ref({});
const creando = ref(false);
const abrirNuevo = (etapa = null) => {
    nuevo.value = {
        titulo: '', descripcion: '', nombre: '', telefono: '51', instancia: props.dispositivos[0]?.instancia || '',
        id_etapa: etapa?.id || props.etapas.find((e) => e.tipo === 'abierta')?.id, id_asignado: '', valor: '', prioridad: '',
    };
    errores.value = {};
    modal.value = true;
};
const crear = async () => {
    creando.value = true;
    errores.value = {};
    try {
        const n = nuevo.value;
        const { data } = await axios.post(route('crm.casos.store'), {
            id_embudo: props.embudo.id,
            id_etapa: n.id_etapa,
            titulo: n.titulo,
            descripcion: n.descripcion || null,
            nombre: n.nombre || null,
            telefono: n.telefono && n.telefono !== '51' ? n.telefono : null,
            instancia: n.instancia || null,
            id_asignado: n.id_asignado || null,
            valor: n.valor === '' ? null : n.valor,
            prioridad: n.prioridad || null,
        });
        lista.value.unshift(data.caso);
        modal.value = false;
        abiertoId.value = data.caso.id;
    } catch (e) {
        errores.value = e.response?.data?.errors || { titulo: [errorDe(e)] };
    } finally {
        creando.value = false;
    }
};

// ── Cola de entrada: elegir a qué embudo va cada caso ──
const enviando = ref(null);
const enviarA = async (caso, idEmbudo) => {
    if (!idEmbudo) return;
    enviando.value = caso.id;
    try {
        const { data } = await axios.post(route('crm.casos.ubicar', caso.id), { id_embudo: Number(idEmbudo) });
        lista.value = lista.value.filter((c) => c.id !== caso.id);
        if (props.bandeja === 'descartadas') cuentaDescartadas.value -= 1;
        else cuentaCola.value -= 1;
        const destino = props.embudos.find((e) => e.id === Number(idEmbudo));
        avisarOk(`${data.caso.codigo} pasó a ${destino?.nombre}.`);
    } catch (e) {
        avisar(errorDe(e));
    } finally {
        enviando.value = null;
    }
};
const avisoOk = ref('');
const avisarOk = (t) => {
    avisoOk.value = t;
    setTimeout(() => { avisoOk.value = ''; }, 4000);
};
const ESTADO_COLA = {
    pendiente: ['Clasificando…', 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300'],
    sin_identificar: ['Sin identificar', 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300'],
    descartado: ['Descartado', 'bg-stone-100 text-stone-600 dark:bg-stone-500/20 dark:text-stone-300'],
};
// Conteos de las pestañas de la cola (se ajustan al descartar o devolver sin recargar).
const cuentaCola = ref(props.colaTotal);
const cuentaDescartadas = ref(props.descartadasTotal);
watch(() => [props.colaTotal, props.descartadasTotal], ([c, d]) => { cuentaCola.value = c; cuentaDescartadas.value = d; });

// "No es un caso" (cola → Descartadas) y "Devolver a la cola".
const cambiarBandeja = async (caso, accion) => {
    enviando.value = caso.id;
    try {
        await axios.post(route(accion === 'descartar' ? 'crm.casos.descartar' : 'crm.casos.restaurar', caso.id));
        lista.value = lista.value.filter((c) => c.id !== caso.id);
        const d = accion === 'descartar' ? 1 : -1;
        cuentaCola.value -= d;
        cuentaDescartadas.value += d;
        avisarOk(accion === 'descartar' ? `${caso.codigo} pasó a Descartadas.` : `${caso.codigo} volvió a la cola.`);
    } catch (e) {
        avisar(errorDe(e));
    } finally {
        enviando.value = null;
    }
};

// ── Avance con IA: aceptar o descartar la etapa sugerida ──
const decidiendo = ref(null);
const aceptarSugerencia = async (caso) => {
    const etapa = props.etapas.find((e) => e.id === caso.ia?.sugerencia?.id_etapa);
    if (!etapa) return;
    decidiendo.value = caso.id;
    try {
        const { data } = await axios.post(route('crm.casos.mover', caso.id), { id_etapa: etapa.id }, { silent: true });
        Object.assign(caso, data.caso);
        preguntarReunion(caso);
    } catch (e) {
        avisar(errorDe(e));
    } finally {
        decidiendo.value = null;
    }
};
const descartarSugerencia = async (caso) => {
    decidiendo.value = caso.id;
    try {
        const { data } = await axios.delete(route('crm.casos.sugerencia', caso.id), { silent: true });
        Object.assign(caso, data.caso);
    } catch (e) {
        avisar(errorDe(e));
    } finally {
        decidiendo.value = null;
    }
};
// ── Coordinador de entrada: derivar al responsable que sugiere la IA, o quedárselo ──
const derivar = async (caso) => {
    decidiendo.value = caso.id;
    try {
        const { data } = await axios.patch(route('crm.casos.update', caso.id), { id_asignado: caso.ia.derivar.id }, { silent: true });
        Object.assign(caso, data.caso);
    } catch (e) {
        avisar(errorDe(e));
    } finally {
        decidiendo.value = null;
    }
};
const noDerivar = async (caso) => {
    decidiendo.value = caso.id;
    try {
        const { data } = await axios.delete(route('crm.casos.derivacion', caso.id), { silent: true });
        Object.assign(caso, data.caso);
    } catch (e) {
        avisar(errorDe(e));
    } finally {
        decidiendo.value = null;
    }
};
const alActualizarCola = (c) => {
    // Si desde el detalle lo mandaron a un embudo, sale de la cola.
    if (props.vista === 'cola' && c.estado !== (props.bandeja === 'descartadas' ? 'descartado' : 'cola')) alEliminar(c.id);
    else alActualizar(c);
};

// ── Sin embudos: crear desde plantilla ──
const creandoEmbudo = ref(null);
const crearEmbudo = (plantilla) => {
    creandoEmbudo.value = plantilla;
    router.post(route('crm.embudos.store'), { plantilla }, {
        // El servidor abre el tablero del embudo nuevo con su editor.
        onFinish: () => { creandoEmbudo.value = null; },
    });
};
</script>

<template>
    <Head title="CRM" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera
                :antetitulo="vista === 'cola' ? 'Pipeline · Cola de entrada' : (embudo ? `Embudo · ${embudo.nombre}` : 'CRM')"
                :titulo="vista === 'cola' ? 'Casos por' : 'Casos'"
                :acento="vista === 'cola' ? 'identificar' : 'en curso'"
                :descripcion="vista === 'cola' ? (bandeja === 'descartadas' ? 'Charlas personales que no son casos. Quedan aquí hasta que alguien las cambie.' : 'Conversaciones nuevas que aún no tienen embudo.') : (embudo ? `${totalAbiertos} ${totalAbiertos === 1 ? 'caso abierto' : 'casos abiertos'} en este embudo.` : '')"
            >
                <button v-if="vista !== 'cola' && config?.embudo" type="button" class="inline-flex items-center gap-2 rounded-full border border-vino px-5 py-2 text-sm font-medium text-vino transition hover:bg-vino-subtle" @click="configurar()">
                    <Settings2 class="size-4" /> Configurar embudo
                </button>
                <Link v-else-if="vista === 'cola' && config" :href="route('crm.configuracion')" class="inline-flex items-center gap-2 rounded-full border border-vino px-5 py-2 text-sm font-medium text-vino transition hover:bg-vino-subtle">
                    <Settings2 class="size-4" /> Configurar la cola
                </Link>
            </Cabecera>
        </template>

        <div class="space-y-4">
            <AvisoFlash />
            <p v-if="aviso" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ aviso }}</p>

            <!-- Sin embudos -->
            <div v-if="!embudos.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center shadow-soft">
                <KanbanSquare class="mx-auto size-10 text-vino" />
                <h3 class="mt-3 font-display text-lg text-ink font-medium">Arma tu primer embudo</h3>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink/60">Un embudo son los pasos de tu proceso: ventas, soporte, tickets o el que uses. Empieza con una plantilla y luego la ajustas.</p>
                <div v-if="puede.configurar" class="mt-5 flex flex-wrap justify-center gap-2">
                    <button
                        v-for="p in [['ventas', 'Ventas'], ['soporte', 'Soporte'], ['tickets', 'Tickets']]"
                        :key="p[0]"
                        type="button"
                        :disabled="creandoEmbudo !== null"
                        class="flex items-center gap-2 rounded-xl border border-border bg-surface px-4 py-2 text-sm font-semibold text-ink hover:border-vino/40 disabled:opacity-50"
                        @click="crearEmbudo(p[0])"
                    >
                        <Loader2 v-if="creandoEmbudo === p[0]" class="size-4 animate-spin" /> {{ p[1] }}
                    </button>
                    <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-vino hover:underline" @click="nuevoEmbudo = true">Ver todas las opciones</button>
                </div>
                <p v-else class="mt-4 text-sm text-ink/50">Pide al administrador de la cuenta que cree uno.</p>
            </div>

            <template v-else>
                <!-- Embudos y filtros -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex max-w-full overflow-x-auto rounded-xl bg-surface p-0.5">
                        <button
                            v-if="colaTotal !== null"
                            type="button"
                            class="flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-semibold transition"
                            :class="vista === 'cola' ? 'bg-card text-ink shadow-sm' : 'text-ink/60 hover:text-ink'"
                            @click="ir({ embudo: 'cola', asignado: undefined, bandeja: undefined })"
                        >
                            <Inbox class="size-4" /> Cola de entrada
                            <span v-if="cuentaCola" class="rounded-full bg-amber-500 px-1.5 text-[11px] tabular-nums text-white">{{ cuentaCola }}</span>
                        </button>
                        <button
                            v-for="e in embudos"
                            :key="e.id"
                            type="button"
                            class="flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-semibold transition"
                            :class="vista !== 'cola' && embudo?.id === e.id ? 'bg-card text-ink shadow-sm' : 'text-ink/60 hover:text-ink'"
                            @click="ir({ embudo: e.id, bandeja: undefined })"
                        >
                            <span class="size-2 rounded-full" :class="color(e.color).dot"></span>{{ e.nombre }}
                        </button>
                    </div>
                    <button v-if="config" type="button" class="rounded-full p-2 text-ink/50 hover:bg-surface hover:text-vino" title="Nuevo embudo" @click="nuevoEmbudo = true">
                        <Plus class="size-5" />
                    </button>

                    <div class="ml-auto flex flex-wrap items-center gap-2">
                        <select
                            v-if="puede.todos && vista !== 'cola'"
                            :value="filtros.asignado || ''"
                            class="rounded-xl border-border bg-surface py-1.5 text-sm text-ink focus:border-vino focus:ring-vino/30"
                            @change="ir({ asignado: $event.target.value || undefined })"
                        >
                            <option value="">Todo el equipo</option>
                            <option value="yo">Mis casos</option>
                            <option value="sin">Sin responsable</option>
                            <option v-for="m in equipo" :key="m.id" :value="m.id">{{ m.nombre }}</option>
                        </select>
                        <div class="relative">
                            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink/40" />
                            <input v-model="q" type="search" placeholder="Caso, contacto o celular" class="w-56 rounded-xl border-border bg-surface py-1.5 pl-9 text-sm text-ink focus:border-vino focus:ring-vino/30" />
                        </div>
                        <button v-if="puede.gestionar && vista !== 'cola'" type="button" class="flex items-center gap-2 rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90" @click="abrirNuevo()">
                            <Plus class="size-4" /> Nuevo caso
                        </button>
                    </div>
                </div>

                <!-- Cola de entrada -->
                <template v-if="vista === 'cola'">
                    <p v-if="avisoOk" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">{{ avisoOk }}</p>
                    <div v-if="!colaActiva" class="flex flex-wrap items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                        La cola está desactivada: las conversaciones nuevas no entran como casos.
                        <Link v-if="puede.configurar" :href="route('crm.configuracion')" class="font-semibold underline">Activarla</Link>
                    </div>
                    <!-- Por identificar / Descartadas -->
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-b border-border">
                        <button
                            v-for="b in [['cola', 'Por identificar', cuentaCola, Inbox], ['descartadas', 'Descartadas', cuentaDescartadas, Archive]]"
                            :key="b[0]"
                            type="button"
                            class="-mb-px flex items-center gap-2 border-b-2 px-1 pb-2 text-sm font-medium transition"
                            :class="bandeja === b[0] ? 'border-vino text-ink' : 'border-transparent text-ink/50 hover:text-ink'"
                            @click="ir({ bandeja: b[0] === 'descartadas' ? 'descartadas' : undefined })"
                        >
                            <component :is="b[3]" class="size-4" /> {{ b[1] }}
                            <span v-if="b[2]" class="tabular-nums text-ink/40">{{ b[2] }}</span>
                        </button>
                        <p class="ml-auto pb-2 text-xs text-ink/50">
                            {{ bandeja === 'descartadas'
                                ? 'La IA las apartó por ser conversaciones personales. Devuélvelas a la cola o envíalas a un embudo si te equivocaste.'
                                : 'Se identifican solas por palabras clave o con IA; si no, elige tú a qué embudo va.' }}
                        </p>
                    </div>
                    <p v-if="!lista.length" class="rounded-2xl border border-dashed border-border bg-card py-12 text-center text-sm text-ink/50">
                        {{ bandeja === 'descartadas' ? 'No hay conversaciones descartadas.' : 'No hay casos esperando. 🎉' }}
                    </p>
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        <article v-for="c in lista" :key="c.id" class="flex flex-col rounded-2xl border border-border bg-card p-4 shadow-soft">
                            <button type="button" class="text-left" @click="abiertoId = c.id">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold tabular-nums text-ink/40">{{ c.codigo }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="(ESTADO_COLA[c.clasificacion?.estado] || ESTADO_COLA.pendiente)[1]">
                                        {{ (ESTADO_COLA[c.clasificacion?.estado] || ESTADO_COLA.pendiente)[0] }}
                                    </span>
                                </div>
                                <p v-if="!c.titulo.startsWith('Conversación con')" class="mt-1 font-semibold text-ink">{{ c.titulo }}</p>
                                <p v-if="c.descripcion" class="mt-0.5 text-sm text-ink/70">{{ c.descripcion }}</p>
                                <p class="mt-1 flex items-center gap-1.5 text-sm font-semibold text-ink/80">
                                    <UserRound class="size-4 text-ink/40" /> {{ c.contacto?.etiqueta || 'Contacto' }}
                                    <span class="ml-auto flex items-center gap-1 text-[11px] font-normal text-ink/40"><Clock class="size-3" />{{ hace(c.creado) }}</span>
                                </p>
                                <div class="mt-2 space-y-1">
                                    <p
                                        v-for="(m, i) in (c.clasificacion?.mensajes || []).slice(-3)"
                                        :key="i"
                                        class="line-clamp-2 rounded-lg bg-surface px-2.5 py-1.5 text-sm text-ink/80"
                                    >{{ m }}</p>
                                </div>
                                <p v-if="c.clasificacion?.motivo" class="mt-2 flex items-start gap-1 text-xs text-ink/50">
                                    <Sparkles class="mt-0.5 size-3 shrink-0" /> {{ c.clasificacion.motivo }}
                                </p>
                            </button>
                            <div v-if="puede.gestionar" class="mt-3 flex items-center gap-2 border-t border-border pt-3">
                                <span class="text-xs font-semibold text-ink/50">Enviar a</span>
                                <select
                                    class="flex-1 rounded-lg border-border bg-surface py-1 text-sm text-ink focus:border-vino focus:ring-vino/30"
                                    :disabled="enviando === c.id"
                                    @change="enviarA(c, $event.target.value)"
                                >
                                    <option value="">Elegir embudo…</option>
                                    <option v-for="e in embudos" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                                </select>
                                <Loader2 v-if="enviando === c.id" class="size-4 animate-spin text-ink/40" />
                                <button
                                    v-else-if="bandeja === 'descartadas'"
                                    type="button"
                                    class="flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium text-ink/60 hover:bg-surface hover:text-ink"
                                    title="Devolver a la cola"
                                    @click="cambiarBandeja(c, 'restaurar')"
                                ><Undo2 class="size-3.5" /> A la cola</button>
                                <button
                                    v-else
                                    type="button"
                                    class="flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium text-ink/60 hover:bg-surface hover:text-ink"
                                    title="Es una charla personal: pasa a Descartadas"
                                    @click="cambiarBandeja(c, 'descartar')"
                                ><Ban class="size-3.5" /> No es un caso</button>
                            </div>
                        </article>
                    </div>
                </template>

                <!-- Tablero -->
                <div v-else class="-mx-1 flex gap-3 overflow-x-auto px-1 pb-4" style="min-height: 60vh">
                    <section
                        v-for="col in columnas"
                        :key="col.id"
                        class="flex w-72 shrink-0 flex-col rounded-2xl border border-t-4 border-border bg-surface/60 transition"
                        :class="[color(col.color).borde, { 'ring-2 ring-vino/40': sobre === col.id }]"
                        @dragover.prevent="sobre = col.id"
                        @dragleave="sobre === col.id && (sobre = null)"
                        @drop.prevent="alSoltar(col)"
                    >
                        <header class="flex items-center justify-between gap-2 px-3 pb-2 pt-3">
                            <div class="min-w-0">
                                <p class="flex items-center gap-2 truncate text-sm font-bold text-ink">
                                    {{ col.nombre }}
                                    <span class="rounded-full bg-card px-2 py-0.5 text-xs font-semibold tabular-nums text-ink/60">{{ col.casos.length }}</span>
                                </p>
                                <p class="text-xs text-ink/50">
                                    <template v-if="col.total">{{ dinero(col.total) }}</template>
                                    <template v-if="col.tipo !== 'abierta'"><template v-if="col.total"> · </template>últimos {{ diasCerrados }} días</template>
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-0.5">
                                <button
                                    v-if="config?.embudo"
                                    type="button"
                                    class="flex items-center gap-0.5 rounded-lg p-1 transition hover:bg-card"
                                    :class="autoEtapa(col.id).mensajes || autoEtapa(col.id).criterio ? 'text-vino' : 'text-ink/40 hover:text-ink'"
                                    :title="autoEtapa(col.id).mensajes ? `${autoEtapa(col.id).mensajes} mensaje(s) automático(s) · configurar` : 'Mensajes automáticos e IA de esta etapa'"
                                    @click="configurar(false, 'automatizaciones', col.id)"
                                >
                                    <Zap class="size-4" :class="{ 'fill-current': autoEtapa(col.id).mensajes }" />
                                    <span v-if="autoEtapa(col.id).mensajes" class="text-[11px] font-semibold tabular-nums">{{ autoEtapa(col.id).mensajes }}</span>
                                </button>
                                <button v-if="puede.gestionar && col.tipo === 'abierta'" type="button" class="rounded-lg p-1 text-ink/40 hover:bg-card hover:text-ink" title="Nuevo caso en esta etapa" @click="abrirNuevo(col)">
                                    <Plus class="size-4" />
                                </button>
                            </div>
                        </header>

                        <div class="flex-1 space-y-2 overflow-y-auto px-2 pb-2">
                            <article
                                v-for="c in col.casos"
                                :key="c.id"
                                :draggable="trabaja(c)"
                                class="cursor-pointer rounded-xl border border-border bg-card p-3 shadow-sm transition hover:border-vino/40"
                                :class="{ 'opacity-40': arrastrando?.id === c.id }"
                                @dragstart="arrastrando = c"
                                @dragend="arrastrando = null; sobre = null"
                                @click="abiertoId = c.id"
                            >
                                <p class="text-[11px] font-bold tabular-nums text-ink/35">{{ c.codigo }}</p>
                                <p class="line-clamp-2 text-sm font-semibold text-ink">{{ c.titulo }}</p>
                                <p v-if="c.descripcion" class="mt-0.5 line-clamp-2 text-xs text-ink/60">{{ c.descripcion }}</p>
                                <p v-if="c.contacto" class="mt-0.5 flex items-center gap-1 truncate text-xs text-ink/50"><UserRound class="size-3" /> {{ c.contacto.etiqueta }}</p>
                                <!-- La IA sugiere otra etapa -->
                                <div
                                    v-if="c.ia?.sugerencia"
                                    class="mt-2 flex items-center gap-1.5 rounded-lg bg-vino-subtle/70 px-2 py-1.5 text-xs text-vino"
                                    :title="c.ia.sugerencia.motivo"
                                    @click.stop
                                >
                                    <Sparkles class="size-3.5 shrink-0" />
                                    <span class="min-w-0 flex-1 truncate">IA sugiere: <span class="font-medium">{{ c.ia.sugerencia.etapa }}</span></span>
                                    <template v-if="trabaja(c)">
                                        <Loader2 v-if="decidiendo === c.id" class="size-3.5 animate-spin" />
                                        <template v-else>
                                            <button type="button" class="rounded p-0.5 hover:bg-vino hover:text-vino-fg" title="Aceptar y mover" @click="aceptarSugerencia(c)"><Check class="size-3.5" /></button>
                                            <button type="button" class="rounded p-0.5 text-ink/40 hover:bg-card hover:text-ink" title="Descartar sugerencia" @click="descartarSugerencia(c)"><X class="size-3.5" /></button>
                                        </template>
                                    </template>
                                </div>
                                <!-- La IA sugiere derivarlo al responsable del embudo (coordinador de entrada) -->
                                <div
                                    v-else-if="c.ia?.derivar"
                                    class="mt-2 flex items-center gap-1.5 rounded-lg bg-vino-subtle/70 px-2 py-1.5 text-xs text-vino"
                                    :title="`Responsable de «${c.ia.derivar.embudo}»`"
                                    @click.stop
                                >
                                    <UserCheck class="size-3.5 shrink-0" />
                                    <span class="min-w-0 flex-1 truncate">Derivar a <span class="font-medium">{{ c.ia.derivar.nombre }}</span></span>
                                    <template v-if="puede.gestionar">
                                        <Loader2 v-if="decidiendo === c.id" class="size-3.5 animate-spin" />
                                        <template v-else>
                                            <button type="button" class="rounded p-0.5 hover:bg-vino hover:text-vino-fg" title="Derivar" @click="derivar(c)"><Check class="size-3.5" /></button>
                                            <button type="button" class="rounded p-0.5 text-ink/40 hover:bg-card hover:text-ink" title="Lo atiendo yo" @click="noDerivar(c)"><X class="size-3.5" /></button>
                                        </template>
                                    </template>
                                </div>
                                <p v-else-if="c.ia?.movido" class="mt-1.5 flex items-center gap-1 truncate text-[11px] text-ink/45" :title="c.ia.movido.motivo">
                                    <Sparkles class="size-3 shrink-0 text-vino" /> Movido por IA desde «{{ c.ia.movido.deNombre }}»
                                </p>
                                <!-- Reunión: la etapa pide agendarla, o la próxima ya agendada -->
                                <button
                                    v-if="c.reunion?.pendiente && trabaja(c)"
                                    type="button"
                                    class="mt-2 flex w-full items-center gap-1.5 rounded-lg bg-amber-50 px-2 py-1.5 text-left text-xs font-medium text-amber-800 hover:bg-amber-100 dark:bg-amber-500/10 dark:text-amber-200"
                                    @click.stop="reunionCaso = c"
                                ><CalendarPlus class="size-3.5 shrink-0" /> Agendar reunión</button>
                                <a
                                    v-else-if="c.reunion?.ultima?.futura"
                                    :href="c.reunion.ultima.enlace || undefined"
                                    target="_blank"
                                    rel="noopener"
                                    class="mt-1.5 flex items-center gap-1 truncate text-[11px] capitalize text-vino hover:underline"
                                    :title="c.reunion.ultima.enviado ? 'Enlace enviado al cliente' : 'Reunión agendada'"
                                    @click.stop
                                ><Video class="size-3 shrink-0" /> {{ fechaReunion(c.reunion.ultima.inicio) }}</a>
                                <div class="mt-2 flex items-center gap-2">
                                    <span v-if="c.valor" class="text-xs font-semibold tabular-nums text-ink">{{ dinero(c.valor) }}</span>
                                    <span v-if="c.prioridad" class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold" :class="PRIORIDADES[c.prioridad][1]">{{ PRIORIDADES[c.prioridad][0] }}</span>
                                    <span v-if="c.estado === 'abierto'" class="ml-auto flex items-center gap-1 text-[11px] text-ink/40" title="Tiempo en esta etapa"><Clock class="size-3" />{{ hace(c.etapaDesde) }}</span>
                                    <span
                                        v-if="c.asignado"
                                        class="flex size-6 shrink-0 items-center justify-center rounded-full text-[10px] font-bold text-white"
                                        :class="[colorAvatar(String(c.asignado.id)), { 'ml-auto': c.estado !== 'abierto' }]"
                                        :title="c.asignado.nombre"
                                    >{{ iniciales(c.asignado.nombre) }}</span>
                                </div>
                            </article>
                            <p v-if="!col.casos.length" class="rounded-xl border border-dashed border-border py-6 text-center text-xs text-ink/40">
                                {{ lista.some(trabaja) ? 'Arrastra casos aquí' : 'Sin casos' }}
                            </p>
                        </div>
                    </section>

                    <!-- Nueva etapa (columna) -->
                    <button
                        v-if="config?.embudo"
                        type="button"
                        class="flex w-60 shrink-0 flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-border text-sm text-ink/45 transition hover:border-vino/40 hover:bg-vino-subtle/40 hover:text-vino"
                        @click="configurar(true)"
                    >
                        <span class="flex size-9 items-center justify-center rounded-full border border-current"><Plus class="size-4" /></span>
                        Agregar etapa
                    </button>
                </div>
            </template>
        </div>

        <AgendarReunion :caso="reunionCaso" :etapa="etapaDe(reunionCaso)" :google="google" @cerrar="reunionCaso = null" @listo="alAgendar" />

        <DetalleCaso
            :caso-id="abiertoId"
            :google="google"
            :equipo="equipo"
            :puede-gestionar="puede.gestionar"
            :puede-ver-todos="puede.todos"
            @cerrar="abiertoId = null"
            @actualizado="alActualizarCola"
            @eliminado="alEliminar"
        />

        <!-- Nuevo caso -->
        <Modal :show="modal" max-width="lg" @close="modal = false">
            <form class="space-y-4 p-6" @submit.prevent="crear">
                <h3 class="text-lg text-ink font-medium">Nuevo caso en {{ embudo?.nombre }}</h3>

                <label class="block text-sm">
                    <span class="mb-1 block font-semibold text-ink">Título</span>
                    <input v-model="nuevo.titulo" required maxlength="150" placeholder="Ej: Cotización de página web" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                    <span v-if="errores.titulo" class="mt-1 block text-xs text-red-600">{{ errores.titulo[0] }}</span>
                </label>
                <label class="block text-sm">
                    <span class="mb-1 block font-semibold text-ink">Descripción <span class="font-normal text-ink/50">(qué pide el cliente)</span></span>
                    <textarea v-model="nuevo.descripcion" rows="2" maxlength="2000" class="w-full resize-none rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30"></textarea>
                </label>

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm">
                        <span class="mb-1 block font-semibold text-ink">Nombre del contacto</span>
                        <input v-model="nuevo.nombre" maxlength="255" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 block font-semibold text-ink">Celular (WhatsApp)</span>
                        <input v-model="nuevo.telefono" inputmode="tel" maxlength="25" class="w-full rounded-xl border-border bg-surface tabular-nums text-ink focus:border-vino focus:ring-vino/30" />
                        <span v-if="errores.telefono" class="mt-1 block text-xs text-red-600">{{ errores.telefono[0] }}</span>
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 block font-semibold text-ink">Etapa</span>
                        <select v-model="nuevo.id_etapa" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30">
                            <option v-for="e in etapas" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                        </select>
                    </label>
                    <label v-if="dispositivos.length" class="block text-sm">
                        <span class="mb-1 block font-semibold text-ink">Se atiende por</span>
                        <select v-model="nuevo.instancia" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30">
                            <option value="">Ningún número</option>
                            <option v-for="d in dispositivos" :key="d.instancia" :value="d.instancia">{{ d.nombre }}</option>
                        </select>
                    </label>
                    <label v-if="puede.todos" class="block text-sm">
                        <span class="mb-1 block font-semibold text-ink">Responsable</span>
                        <select v-model="nuevo.id_asignado" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30">
                            <option value="">Sin responsable</option>
                            <option v-for="m in equipo" :key="m.id" :value="m.id">{{ m.nombre }}</option>
                        </select>
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 block font-semibold text-ink">Valor (S/)</span>
                        <input v-model="nuevo.valor" type="number" min="0" step="0.01" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-ink/60 hover:bg-surface" @click="modal = false">Cancelar</button>
                    <button type="submit" :disabled="creando" class="flex items-center gap-2 rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90 disabled:opacity-50">
                        <Loader2 v-if="creando" class="size-4 animate-spin" /> Crear caso
                    </button>
                </div>
            </form>
        </Modal>

        <template v-if="config">
            <EditorEmbudo
                :show="editorAbierto"
                :embudo="config.embudo"
                :colores="config.colores"
                :tipos-campo="config.tiposCampo"
                :ia-disponible="config.iaDisponible"
                :equipo="equipo"
                :con-etapa-nueva="conEtapaNueva"
                :modo="modoEditor"
                :etapa-id="etapaEditor"
                @cerrar="editorAbierto = false"
            />
            <NuevoEmbudo :show="nuevoEmbudo" :plantillas="config.plantillas" @cerrar="nuevoEmbudo = false" />
        </template>
    </AuthenticatedLayout>
</template>
