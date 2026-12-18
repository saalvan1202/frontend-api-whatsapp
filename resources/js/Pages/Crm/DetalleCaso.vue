<script setup>
// Panel lateral con el detalle de un caso: etapa, responsable, datos, campos propios, historial y notas.
// Se usa en el tablero del CRM y en el chat.
import { computed, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    Archive, ArrowRightLeft, Ban, CalendarPlus, Check, CircleDot, History, Inbox, Loader2, MessageCircle, Pencil, Phone, Send, Sparkles, StickyNote, Tag, Trash2, Undo2, UserRound, Video, X,
} from 'lucide-vue-next';
import AgendarReunion from './AgendarReunion.vue';
import CambiarReunion from '@/Components/CambiarReunion.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { ESTADOS_CASO, PRIORIDADES, color, dinero, errorDe, fechaHora, hace } from './util';

const props = defineProps({
    casoId: { type: Number, default: null },
    equipo: { type: Array, default: () => [] },
    puedeGestionar: { type: Boolean, default: false },
    puedeVerTodos: { type: Boolean, default: false },
    enChat: { type: Boolean, default: false }, // dentro del chat: no se muestra "Abrir chat"
    google: { type: Boolean, default: false }, // Google conectado: se pueden agendar reuniones de Meet
});
const emit = defineEmits(['cerrar', 'actualizado', 'eliminado']);

const page = usePage();
const esAdmin = computed(() => page.props.auth.esAdmin);
const yo = computed(() => page.props.auth.user?.id);
// El responsable trabaja su caso (etapa, datos, sugerencias) aunque no gestione casos; reasignar, cambiar de embudo y la cola siguen siendo de quien gestiona.
const trabaja = computed(() => props.puedeGestionar || (!!caso.value?.asignado && caso.value.asignado.id === yo.value));

const abierto = computed({
    get: () => props.casoId !== null,
    set: (v) => { if (!v) emit('cerrar'); },
});

const cargando = ref(false);
const error = ref('');
const datos = ref(null); // { caso, embudo, etapas, eventos, otrosCasos }
const form = ref({ titulo: '', descripcion: '', valor: '', prioridad: '', campos: {} });
const guardando = ref(false);
const nota = ref('');
const enviandoNota = ref(false);

const caso = computed(() => datos.value?.caso);
const agendando = ref(false); // ventana de reunión de Google Meet
const avisoReunion = ref('');
const cambiando = ref(null); // reunión a la que se le cambia la fecha
const nombreContacto = ref(null); // texto mientras se cambia el nombre del contacto; null = no se edita
const guardandoNombre = ref(false);
const errorNombre = ref('');

const llenarForm = (c) => {
    form.value = {
        titulo: c.titulo,
        descripcion: c.descripcion ?? '',
        valor: c.valor ?? '',
        prioridad: c.prioridad ?? '',
        campos: { ...(c.campos || {}) },
    };
};

const cargar = async () => {
    if (!props.casoId) return;
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('crm.casos.show', props.casoId));
        datos.value = data;
        llenarForm(data.caso);
    } catch (e) {
        error.value = errorDe(e);
        datos.value = null;
    } finally {
        cargando.value = false;
    }
};

watch(() => props.casoId, (id) => {
    datos.value = null;
    avisoReunion.value = '';
    agendando.value = false;
    cambiando.value = null;
    nombreContacto.value = null;
    errorNombre.value = '';
    nota.value = '';
    if (id) cargar();
}, { immediate: true });

const cambiado = computed(() => {
    const c = caso.value;
    if (!c) return false;
    const campos = JSON.stringify(Object.fromEntries(Object.entries(form.value.campos).filter(([, v]) => v !== '' && v !== null)));
    return form.value.titulo !== c.titulo
        || (form.value.descripcion || '') !== (c.descripcion || '')
        || String(form.value.valor ?? '') !== String(c.valor ?? '')
        || (form.value.prioridad || null) !== (c.prioridad || null)
        || campos !== JSON.stringify(c.campos || {});
});

const aplicar = (c) => {
    datos.value.caso = c;
    emit('actualizado', c);
    cargarHistorial();
};

// Reunión de Google Meet del caso.
// Cambia el nombre del contacto solo en nuestra base (WhatsApp no se toca).
const guardarNombre = async () => {
    const nombre = (nombreContacto.value || '').trim();
    if (!nombre || guardandoNombre.value) return;
    if (nombre === caso.value.contacto?.nombre) { nombreContacto.value = null; return; }
    guardandoNombre.value = true;
    errorNombre.value = '';
    try {
        const { data } = await axios.patch(route('crm.casos.contacto', caso.value.id), { nombre }, { silent: true });
        // El título automático "Conversación con …" cambia con el nombre (si no se estaba editando).
        if (form.value.titulo === caso.value.titulo) form.value.titulo = data.caso.titulo;
        nombreContacto.value = null;
        aplicar(data.caso);
    } catch (e) {
        errorNombre.value = errorDe(e);
    } finally {
        guardandoNombre.value = false;
    }
};

const alAgendar = (c, mensaje) => {
    agendando.value = false;
    avisoReunion.value = mensaje || '';
    aplicar(c);
};
const alCambiar = async (r, nota, mensaje) => {
    cambiando.value = null;
    avisoReunion.value = mensaje || '';
    await cargar();
    if (caso.value) emit('actualizado', caso.value);
};
const fechaReunion = (iso) => new Date(iso).toLocaleString('es-PE', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });

// El historial se recarga después de cada cambio (lo arma el servidor).
const cargarHistorial = async () => {
    try {
        const { data } = await axios.get(route('crm.casos.show', props.casoId), { silent: true });
        datos.value.eventos = data.eventos;
    } catch {
        // no importa: se verá al reabrir
    }
};

const guardar = async () => {
    guardando.value = true;
    error.value = '';
    try {
        const { data } = await axios.patch(route('crm.casos.update', caso.value.id), {
            titulo: form.value.titulo,
            descripcion: form.value.descripcion || null,
            valor: form.value.valor === '' ? null : form.value.valor,
            prioridad: form.value.prioridad || null,
            campos: form.value.campos,
        });
        aplicar(data.caso);
        llenarForm(data.caso);
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        guardando.value = false;
    }
};

const mover = async (etapa) => {
    if (!trabaja.value || etapa.id === caso.value.idEtapa) return;
    error.value = '';
    try {
        const { data } = await axios.post(route('crm.casos.mover', caso.value.id), { id_etapa: etapa.id });
        aplicar(data.caso);
    } catch (e) {
        error.value = errorDe(e);
    }
};

const asignar = async (id) => {
    error.value = '';
    try {
        const { data } = await axios.patch(route('crm.casos.update', caso.value.id), { id_asignado: id ? Number(id) : null });
        aplicar(data.caso);
    } catch (e) {
        error.value = errorDe(e);
    }
};

const agregarNota = async () => {
    const texto = nota.value.trim();
    if (!texto) return;
    enviandoNota.value = true;
    try {
        const { data } = await axios.post(route('crm.casos.nota', caso.value.id), { texto });
        datos.value.eventos.unshift(data.evento);
        nota.value = '';
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        enviandoNota.value = false;
    }
};

const eliminar = async () => {
    if (!confirm(`¿Eliminar el caso «${caso.value.titulo}»? Se borra con su historial.`)) return;
    try {
        await axios.delete(route('crm.casos.destroy', caso.value.id));
        emit('eliminado', caso.value.id);
        emit('cerrar');
    } catch (e) {
        error.value = errorDe(e);
    }
};

const etapaActual = computed(() => datos.value?.etapas.find((e) => e.id === caso.value?.idEtapa));
// En la cola de entrada: por identificar (cola) o descartado (charla personal).
const enCola = computed(() => ['cola', 'descartado'].includes(caso.value?.estado));
const descartado = computed(() => caso.value?.estado === 'descartado');

const cambiandoBandeja = ref(false);
const cambiarBandeja = async (accion) => {
    cambiandoBandeja.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route(accion === 'descartar' ? 'crm.casos.descartar' : 'crm.casos.restaurar', caso.value.id));
        aplicar(data.caso);
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        cambiandoBandeja.value = false;
    }
};

// ── Avance con IA ──
const etapaSugerida = computed(() => datos.value?.etapas.find((e) => e.id === caso.value?.ia?.sugerencia?.id_etapa));
const etapaAnteriorIa = computed(() => datos.value?.etapas.find((e) => e.id === caso.value?.ia?.movido?.de));
const descartarSugerencia = async () => {
    error.value = '';
    try {
        const { data } = await axios.delete(route('crm.casos.sugerencia', caso.value.id));
        aplicar(data.caso);
    } catch (e) {
        error.value = errorDe(e);
    }
};

// Enviar a un embudo (desde la cola) o cambiarlo de embudo.
const ubicando = ref(false);
const ubicar = async (idEmbudo) => {
    if (!idEmbudo) return;
    ubicando.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route('crm.casos.ubicar', caso.value.id), { id_embudo: Number(idEmbudo) });
        emit('actualizado', data.caso);
        await cargar();
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        ubicando.value = false;
    }
};

// "¿Por qué está aquí?"
const ORIGENES = {
    ia: { icono: Sparkles, texto: 'Lo clasificó la IA' },
    palabra: { icono: Tag, texto: 'Entró por palabra clave' },
    manual: { icono: UserRound, texto: 'Lo ubicó una persona' },
};
const origen = computed(() => ORIGENES[caso.value?.clasificacion?.origen]);

const ICONOS = { creado: CircleDot, etapa: ArrowRightLeft, asignado: UserRound, campo: History, nota: StickyNote, automatizacion: Send, clasificado: Sparkles, sugerencia: Sparkles, reunion: Video };
</script>

<template>
    <Sheet v-model:open="abierto">
        <SheetContent side="right" class="flex w-full flex-col gap-0 overflow-hidden border-border bg-card p-0 text-ink sm:max-w-xl">
            <div v-if="cargando && !datos" class="flex flex-1 items-center justify-center text-ink/50"><Loader2 class="size-6 animate-spin" /></div>

            <template v-else-if="datos">
                <SheetHeader class="space-y-2 border-b border-border p-5 pr-12 text-left">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-bold tabular-nums text-ink/60">{{ caso.codigo }}</span>
                        <span class="font-semibold text-ink/50">· {{ datos.embudo?.nombre || 'Cola de entrada' }}</span>
                        <span class="rounded-full px-2 py-0.5 font-semibold" :class="ESTADOS_CASO[caso.estado][1]">{{ ESTADOS_CASO[caso.estado][0] }}</span>
                        <span v-if="caso.estado === 'abierto'" class="text-ink/40">· {{ hace(caso.etapaDesde) }} en «{{ etapaActual?.nombre }}»</span>
                    </div>
                    <SheetTitle class="sr-only">{{ caso.titulo }}</SheetTitle>
                    <input
                        v-model="form.titulo"
                        :disabled="!trabaja"
                        maxlength="150"
                        class="w-full rounded-lg border-transparent bg-transparent px-1 py-0.5 font-display text-xl font-bold text-ink hover:border-border focus:border-vino focus:ring-vino/30 disabled:hover:border-transparent"
                    />
                    <SheetDescription as="div" class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-ink/60">
                        <form v-if="caso.contacto && nombreContacto !== null" class="flex items-center gap-1" @submit.prevent="guardarNombre">
                            <UserRound class="size-4" />
                            <input
                                v-model="nombreContacto"
                                maxlength="120"
                                required
                                placeholder="Nombre del contacto"
                                class="w-48 rounded-lg border-border bg-surface px-2 py-0.5 text-sm text-ink focus:border-vino focus:ring-vino/30"
                                @keydown.esc.stop.prevent="nombreContacto = null"
                            />
                            <button type="submit" class="rounded-full p-1 text-vino hover:bg-surface disabled:opacity-50" :disabled="guardandoNombre" title="Guardar nombre"><Check class="size-4" /></button>
                            <button type="button" class="rounded-full p-1 text-ink/50 hover:bg-surface" title="Cancelar" @click="nombreContacto = null"><X class="size-4" /></button>
                        </form>
                        <span v-else-if="caso.contacto" class="group flex items-center gap-1">
                            <UserRound class="size-4" /> {{ caso.contacto.nombre || 'Sin nombre' }}
                            <button
                                v-if="trabaja"
                                type="button"
                                class="rounded p-0.5 text-ink/40 hover:text-vino"
                                title="Cambiar el nombre del contacto"
                                @click="nombreContacto = caso.contacto.nombre || ''; errorNombre = ''"
                            ><Pencil class="size-3.5" /></button>
                        </span>
                        <span v-if="caso.contacto?.telefono" class="flex items-center gap-1 tabular-nums"><Phone class="size-4" /> +{{ caso.contacto.telefono }}</span>
                        <Link
                            v-if="!enChat && caso.instancia && caso.contacto"
                            :href="route('chat', { instancia: caso.instancia, jid: caso.contacto.jid })"
                            class="flex items-center gap-1 font-semibold text-vino hover:underline"
                        ><MessageCircle class="size-4" /> Abrir chat</Link>
                        <button
                            v-if="google && trabaja && caso.estado === 'abierto'"
                            type="button"
                            class="flex items-center gap-1 font-semibold hover:underline"
                            :class="caso.reunion?.pendiente ? 'text-amber-700 dark:text-amber-300' : 'text-vino'"
                            @click="agendando = true"
                        ><CalendarPlus class="size-4" /> Agendar reunión</button>
                    </SheetDescription>
                    <p v-if="errorNombre" class="text-xs text-red-600 dark:text-red-300">{{ errorNombre }}</p>
                    <p v-if="avisoReunion" class="rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200">{{ avisoReunion }}</p>
                    <div v-if="caso.reunion?.ultima?.futura" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <a
                            :href="caso.reunion.ultima.enlace || undefined"
                            target="_blank"
                            rel="noopener"
                            class="flex items-center gap-1.5 text-sm text-vino hover:underline"
                        ><Video class="size-4" /> Reunión el {{ fechaReunion(caso.reunion.ultima.inicio) }}{{ caso.reunion.ultima.enviado ? ' · enlace enviado' : '' }}</a>
                        <button
                            v-if="google && trabaja"
                            type="button"
                            class="text-xs font-semibold text-ink/55 hover:text-vino hover:underline"
                            @click="cambiando = caso.reunion.ultima"
                        >Cambiar fecha</button>
                    </div>
                </SheetHeader>

                <div class="flex-1 space-y-6 overflow-y-auto p-5">
                    <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>

                    <!-- En cola: qué escribió y a qué embudo va -->
                    <section
                        v-if="enCola"
                        class="space-y-3 rounded-2xl border p-4"
                        :class="descartado ? 'border-border bg-surface/60' : 'border-amber-200 bg-amber-50/60 dark:border-amber-500/30 dark:bg-amber-500/10'"
                    >
                        <div class="flex items-center gap-2">
                            <p v-if="descartado" class="flex items-center gap-2 font-semibold text-ink/70"><Archive class="size-4" /> Descartado: no es un caso</p>
                            <p v-else class="flex items-center gap-2 font-semibold text-amber-800 dark:text-amber-200"><Inbox class="size-4" /> En cola de entrada</p>
                            <button
                                v-if="puedeGestionar"
                                type="button"
                                :disabled="cambiandoBandeja"
                                class="ml-auto flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium text-ink/60 hover:bg-card hover:text-ink disabled:opacity-50"
                                @click="cambiarBandeja(descartado ? 'restaurar' : 'descartar')"
                            >
                                <template v-if="descartado"><Undo2 class="size-3.5" /> Devolver a la cola</template>
                                <template v-else><Ban class="size-3.5" /> No es un caso</template>
                            </button>
                        </div>
                        <p v-if="caso.clasificacion?.motivo" class="flex items-start gap-1.5 text-sm text-ink/70"><Sparkles class="mt-0.5 size-3.5 shrink-0" /> {{ caso.clasificacion.motivo }}</p>
                        <div v-if="caso.clasificacion?.mensajes?.length" class="space-y-1">
                            <p v-for="(m, i) in caso.clasificacion.mensajes" :key="i" class="rounded-lg bg-card px-2.5 py-1.5 text-sm text-ink/80">{{ m }}</p>
                        </div>
                        <label v-if="puedeGestionar" class="flex items-center gap-2 text-sm">
                            <span class="font-semibold text-ink">Enviar a</span>
                            <select :disabled="ubicando" class="flex-1 rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30" @change="ubicar($event.target.value)">
                                <option value="">Elegir embudo…</option>
                                <option v-for="e in datos.embudos" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                            </select>
                            <Loader2 v-if="ubicando" class="size-4 animate-spin text-ink/40" />
                        </label>
                    </section>

                    <!-- Por qué está aquí -->
                    <section v-if="!enCola && origen" class="rounded-2xl border border-border bg-surface/50 p-4">
                        <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-ink/40">¿Por qué está en {{ datos.embudo?.nombre }}?</p>
                        <p class="flex items-center gap-1.5 text-sm font-semibold text-ink">
                            <component :is="origen.icono" class="size-4 text-vino" /> {{ origen.texto }}
                            <span v-if="caso.clasificacion.en" class="font-normal text-ink/40">· {{ fechaHora(caso.clasificacion.en) }}</span>
                        </p>
                        <p v-if="caso.clasificacion.motivo" class="mt-1 text-sm text-ink/70">{{ caso.clasificacion.motivo }}</p>
                        <details v-if="caso.clasificacion.mensajes?.length" class="mt-2 text-sm">
                            <summary class="cursor-pointer text-xs font-semibold text-ink/50 hover:text-ink">Mensajes del cliente que se usaron ({{ caso.clasificacion.mensajes.length }})</summary>
                            <div class="mt-2 space-y-1">
                                <p v-for="(m, i) in caso.clasificacion.mensajes" :key="i" class="rounded-lg bg-card px-2.5 py-1.5 text-ink/80">{{ m }}</p>
                            </div>
                        </details>
                    </section>

                    <!-- Avance con IA: etapa sugerida o último movimiento (deshacer) -->
                    <section v-if="!enCola && caso.ia?.sugerencia" class="rounded-2xl border border-vino/30 bg-vino-subtle/50 p-4">
                        <p class="flex items-center gap-1.5 text-sm font-medium text-vino"><Sparkles class="size-4" /> La IA sugiere pasar a «{{ caso.ia.sugerencia.etapa }}»</p>
                        <p v-if="caso.ia.sugerencia.motivo" class="mt-1 text-sm text-ink/70">{{ caso.ia.sugerencia.motivo }}</p>
                        <p class="mt-1 text-xs text-ink/45">Seguridad {{ Math.round(caso.ia.sugerencia.confianza * 100) }} % · {{ fechaHora(caso.ia.sugerencia.en) }}</p>
                        <div v-if="trabaja" class="mt-3 flex gap-2">
                            <button v-if="etapaSugerida" type="button" class="flex items-center gap-1.5 rounded-full bg-vino px-4 py-1.5 text-sm font-medium text-vino-fg hover:bg-vino-hover" @click="mover(etapaSugerida)">
                                <Check class="size-4" /> Aceptar
                            </button>
                            <button type="button" class="flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium text-ink/60 hover:bg-card hover:text-ink" @click="descartarSugerencia">
                                <X class="size-4" /> Descartar
                            </button>
                        </div>
                    </section>
                    <section v-else-if="!enCola && caso.ia?.movido" class="flex items-start gap-3 rounded-2xl border border-border bg-surface/50 p-4">
                        <Sparkles class="mt-0.5 size-4 shrink-0 text-vino" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-ink">La IA lo movió de «{{ caso.ia.movido.deNombre }}» a «{{ caso.ia.movido.aNombre }}»</p>
                            <p v-if="caso.ia.movido.motivo" class="mt-0.5 text-sm text-ink/70">{{ caso.ia.movido.motivo }}</p>
                            <p class="mt-0.5 text-xs text-ink/45">{{ fechaHora(caso.ia.movido.en) }}</p>
                        </div>
                        <button
                            v-if="trabaja && etapaAnteriorIa"
                            type="button"
                            class="flex shrink-0 items-center gap-1 rounded-full px-3 py-1 text-xs font-medium text-ink/60 hover:bg-card hover:text-ink"
                            @click="mover(etapaAnteriorIa)"
                        ><Undo2 class="size-3.5" /> Deshacer</button>
                    </section>

                    <!-- Etapas -->
                    <section v-if="!enCola">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink/40">Etapa</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="e in datos.etapas"
                                :key="e.id"
                                type="button"
                                :disabled="!trabaja"
                                class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition disabled:cursor-default"
                                :class="e.id === caso.idEtapa ? [color(e.color).suave, 'border-transparent ring-2 ring-vino/30'] : 'border-border text-ink/60 hover:border-vino/40 hover:text-ink'"
                                @click="mover(e)"
                            >
                                <span class="size-2 rounded-full" :class="color(e.color).dot"></span>{{ e.nombre }}
                            </button>
                        </div>
                    </section>

                    <label v-if="!enCola && puedeGestionar && datos.embudos.length > 1" class="flex items-center gap-2 text-xs text-ink/50">
                        Cambiar de embudo
                        <select :disabled="ubicando" class="rounded-lg border-border bg-surface py-1 text-xs text-ink focus:border-vino focus:ring-vino/30" @change="ubicar($event.target.value)">
                            <option value="">—</option>
                            <option v-for="e in datos.embudos.filter((x) => x.id !== datos.embudo?.id)" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                        </select>
                    </label>

                    <!-- Datos -->
                    <section class="grid gap-4 sm:grid-cols-3">
                        <label class="block text-sm sm:col-span-3">
                            <span class="mb-1 block text-xs font-semibold text-ink/50">Descripción: qué pide el cliente</span>
                            <textarea
                                v-model="form.descripcion"
                                rows="3"
                                maxlength="2000"
                                :disabled="!trabaja"
                                placeholder="Se completa sola cuando la IA clasifica el caso. También puedes escribirla."
                                class="w-full resize-y rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30"
                            ></textarea>
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1 block text-xs font-semibold text-ink/50">Responsable</span>
                            <select
                                :value="caso.asignado?.id || ''"
                                :disabled="!puedeGestionar"
                                class="w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30"
                                @change="asignar($event.target.value)"
                            >
                                <option v-if="puedeVerTodos" value="">Sin responsable</option>
                                <option v-for="m in (puedeVerTodos ? equipo : equipo.filter((x) => x.id === yo || x.id === caso.asignado?.id))" :key="m.id" :value="m.id">{{ m.nombre }}</option>
                            </select>
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1 block text-xs font-semibold text-ink/50">Valor (S/)</span>
                            <input v-model="form.valor" type="number" min="0" step="0.01" :disabled="!trabaja" class="w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1 block text-xs font-semibold text-ink/50">Prioridad</span>
                            <select v-model="form.prioridad" :disabled="!trabaja" class="w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30">
                                <option value="">—</option>
                                <option v-for="(p, k) in PRIORIDADES" :key="k" :value="k">{{ p[0] }}</option>
                            </select>
                        </label>

                        <label v-for="c in (datos.embudo?.campos || [])" :key="c.clave" class="block text-sm" :class="{ 'sm:col-span-3': c.tipo === 'texto' }">
                            <span class="mb-1 block text-xs font-semibold text-ink/50">{{ c.nombre }}</span>
                            <select v-if="c.tipo === 'opcion'" v-model="form.campos[c.clave]" :disabled="!trabaja" class="w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30">
                                <option :value="undefined">—</option>
                                <option v-for="o in c.opciones" :key="o" :value="o">{{ o }}</option>
                            </select>
                            <input
                                v-else
                                v-model="form.campos[c.clave]"
                                :type="c.tipo === 'numero' ? 'number' : c.tipo === 'fecha' ? 'date' : 'text'"
                                :disabled="!trabaja"
                                class="w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30"
                            />
                        </label>
                    </section>

                    <div v-if="cambiado" class="flex items-center justify-end gap-2">
                        <button type="button" class="rounded-xl px-3 py-2 text-sm font-semibold text-ink/60 hover:bg-surface" @click="llenarForm(caso)">Descartar</button>
                        <button type="button" :disabled="guardando || !form.titulo.trim()" class="flex items-center gap-2 rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90 disabled:opacity-50" @click="guardar">
                            <Loader2 v-if="guardando" class="size-4 animate-spin" /> Guardar cambios
                        </button>
                    </div>

                    <!-- Otros casos del mismo contacto -->
                    <section v-if="datos.otrosCasos.length">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink/40">Otros casos de este contacto</p>
                        <div class="divide-y divide-border rounded-xl border border-border">
                            <div v-for="o in datos.otrosCasos" :key="o.id" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                <span class="truncate text-ink">{{ o.titulo }}</span>
                                <span class="shrink-0 text-xs text-ink/50">{{ o.embudo }} · {{ o.etapa }}</span>
                            </div>
                        </div>
                    </section>

                    <!-- Historial y notas -->
                    <section>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink/40">Historial</p>
                        <form class="mb-4 flex gap-2" @submit.prevent="agregarNota">
                            <textarea
                                v-model="nota"
                                rows="2"
                                maxlength="1000"
                                placeholder="Escribe una nota interna (el cliente no la ve)…"
                                class="flex-1 resize-none rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30"
                                @keydown.enter.exact.prevent="agregarNota"
                            ></textarea>
                            <button type="submit" :disabled="!nota.trim() || enviandoNota" class="self-end rounded-xl bg-vino p-2.5 text-white hover:bg-vino/90 disabled:opacity-40" title="Agregar nota">
                                <Send class="size-4" />
                            </button>
                        </form>
                        <ol class="space-y-3">
                            <li v-for="ev in datos.eventos" :key="ev.id" class="flex gap-3 text-sm">
                                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full" :class="ev.tipo === 'nota' ? 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-surface text-ink/50'">
                                    <component :is="ICONOS[ev.tipo] || History" class="size-3.5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-ink" :class="{ 'whitespace-pre-line rounded-xl bg-amber-50/60 p-2 dark:bg-amber-500/10': ev.tipo === 'nota' }">{{ ev.texto }}</p>
                                    <p class="mt-0.5 text-xs text-ink/40">{{ ev.autor }} · {{ fechaHora(ev.fecha) }}</p>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>

                <div class="flex items-center justify-between border-t border-border px-5 py-3 text-xs text-ink/40">
                    <span>Creado {{ fechaHora(caso.creado) }}<template v-if="caso.valor"> · {{ dinero(caso.valor) }}</template></span>
                    <button v-if="esAdmin" type="button" class="flex items-center gap-1 rounded-lg px-2 py-1 text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10" @click="eliminar">
                        <Trash2 class="size-3.5" /> Eliminar
                    </button>
                </div>
            </template>

            <div v-else-if="error" class="flex flex-1 items-center justify-center p-6 text-sm text-red-600">{{ error }}</div>
        </SheetContent>
    </Sheet>

    <CambiarReunion :reunion="cambiando" @cerrar="cambiando = null" @listo="alCambiar" />
    <AgendarReunion :caso="agendando ? caso : null" :etapa="etapaActual" :google="google" @cerrar="agendando = false" @listo="alAgendar" />
</template>
