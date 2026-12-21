<script setup>
// Pestaña "Eventos" del agente: eventos (p. ej. Funcional L-S 9:00), inscritos por fecha, Excel y recordatorios.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import {
    BellRing, CalendarDays, Clock, Download, Loader2, Megaphone, Pencil, Plus, Trash2, UserPlus, Users, X,
} from 'lucide-vue-next';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Switch } from '@/Components/ui/switch';

const props = defineProps({
    agente: { type: Object, required: true },
    eventos: { type: Array, default: () => [] },
    recordatorios: { type: Array, default: () => [] },
    textoRecordatorio: { type: String, default: '' },
});

const campoClase = 'w-full rounded-lg border-input bg-card text-sm text-foreground shadow-sm placeholder:text-muted-foreground focus:border-primary focus:ring-primary';
const DIAS = [[1, 'L'], [2, 'M'], [3, 'X'], [4, 'J'], [5, 'V'], [6, 'S'], [7, 'D']];
const ANTES = [[15, '15 min'], [30, '30 min'], [60, '1 hora'], [90, '1 h 30'], [120, '2 horas'], [180, '3 horas'], [720, '12 horas'], [1440, '1 día']];
const DESTINOS = { inscritos: 'Inscritos del día', habituales: 'Habituales', ambos: 'Inscritos y habituales' };
const ESTADOS = {
    pendiente: ['Programado', 'bg-vino-subtle text-vino'],
    enviando: ['Enviando', 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-200'],
    enviado: ['Enviado', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-200'],
    cancelado: ['Cancelado', 'bg-surface text-ink/55'],
    vencido: ['No enviado', 'bg-surface text-ink/55'],
};
const ORIGENES = { automatico: 'Automático', panel: 'Panel', admin: 'Admin del bot' };
const fechaHora = (f) => (f ? new Date(f).toLocaleString('es-PE', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—');
const hoyLima = () => new Date().toLocaleDateString('en-CA', { timeZone: 'America/Lima' });

// ── Evento (crear / editar) ──
const modalEvento = ref(false);
// Se repite cada semana (días) o es de una sola fecha.
const unaVez = ref(false);
const editando = ref(null);
const form = useForm({
    nombre: '', descripcion: '', dias: [1, 2, 3, 4, 5, 6], fecha: '', hora: '09:00', duracion_minutos: 60, cupo: null, promocionar: true, activo: true,
    recordatorio: { activo: false, minutos_antes: 60, destinatarios: 'ambos', texto: '' },
});

const abrirEvento = (e = null) => {
    editando.value = e;
    form.clearErrors();
    form.nombre = e?.nombre || '';
    form.descripcion = e?.descripcion || '';
    form.dias = e ? [...e.dias] : [1, 2, 3, 4, 5, 6];
    form.fecha = e?.fecha || '';
    unaVez.value = !!e?.fecha;
    form.hora = e?.hora || '09:00';
    form.duracion_minutos = e?.duracion_minutos || 60;
    form.cupo = e?.cupo ?? null;
    form.promocionar = e ? e.promocionar : true;
    form.activo = e ? e.activo : true;
    form.recordatorio = e ? { ...e.recordatorio, texto: e.recordatorio.texto === props.textoRecordatorio ? '' : e.recordatorio.texto } : { activo: false, minutos_antes: 60, destinatarios: 'ambos', texto: '' };
    modalEvento.value = true;
};
const alternarDia = (d) => {
    const i = form.dias.indexOf(d);
    i >= 0 ? form.dias.splice(i, 1) : form.dias.push(d);
};
const guardarEvento = () => {
    const opciones = { preserveScroll: true, onSuccess: () => { modalEvento.value = false; } };
    const datos = (d) => ({ ...d, cupo: d.cupo || null, fecha: unaVez.value ? d.fecha : null, dias: unaVez.value ? null : d.dias });
    editando.value
        ? form.transform(datos).patch(route('agentes.eventos.update', [props.agente.id, editando.value.id]), opciones)
        : form.transform(datos).post(route('agentes.eventos.store', props.agente.id), opciones);
};
const eliminarEvento = (e) => {
    if (confirm(`¿Eliminar «${e.nombre}»? Se borran también sus inscripciones y recordatorios.`)) {
        router.delete(route('agentes.eventos.destroy', [props.agente.id, e.id]), { preserveScroll: true });
    }
};

// ── Inscritos ──
const modalInscritos = ref(false);
const eventoAbierto = ref(null);
const lista = ref(null);
const cargando = ref(false);
const nueva = ref({ nombre: '', telefono: '' });
const errorInscribir = ref('');
const guardandoInscripcion = ref(false);

const cargarInscritos = async (fecha = null) => {
    cargando.value = true;
    try {
        const { data } = await axios.get(route('agentes.eventos.inscritos', [props.agente.id, eventoAbierto.value.id]), { params: { fecha }, silent: true });
        lista.value = data;
    } finally {
        cargando.value = false;
    }
};
const abrirInscritos = (e, fecha = null) => {
    eventoAbierto.value = e;
    lista.value = null;
    nueva.value = { nombre: '', telefono: '' };
    errorInscribir.value = '';
    modalInscritos.value = true;
    cargarInscritos(fecha);
};
const inscribir = async () => {
    errorInscribir.value = '';
    guardandoInscripcion.value = true;
    try {
        await axios.post(route('agentes.eventos.inscribir', [props.agente.id, eventoAbierto.value.id]), { fecha: lista.value.fecha, ...nueva.value });
        nueva.value = { nombre: '', telefono: '' };
        await cargarInscritos(lista.value.fecha);
        router.reload({ only: ['eventos'], preserveScroll: true });
    } catch (e) {
        errorInscribir.value = e.response?.data?.error || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'No se pudo inscribir.';
    } finally {
        guardandoInscripcion.value = false;
    }
};
const quitar = async (i) => {
    if (!confirm(`¿Quitar a ${i.nombre}?`)) return;
    await axios.delete(route('agentes.inscripciones.destroy', [props.agente.id, i.id]));
    await cargarInscritos(lista.value.fecha);
    router.reload({ only: ['eventos'], preserveScroll: true });
};
const textoFecha = (f) => new Date(`${f}T12:00:00`).toLocaleDateString('es-PE', { weekday: 'short', day: 'numeric', month: 'short' });

// ── Excel ──
const excel = ref({ desde: '', hasta: '' });
const urlExcel = (evento = null) => route('agentes.inscripciones.excel', {
    agente: props.agente.id, ...(excel.value.desde ? { desde: excel.value.desde } : {}), ...(excel.value.hasta ? { hasta: excel.value.hasta } : {}), ...(evento ? { evento } : {}),
});

// ── Recordatorio manual ──
const modalRecordatorio = ref(false);
const recordatorio = useForm({ id_evento: '', fecha_evento: '', enviar_fecha: '', enviar_hora: '', texto: '', destinatarios: 'ambos' });
const eventoRecordatorio = computed(() => props.eventos.find((e) => e.id === recordatorio.id_evento));

const abrirRecordatorio = (e = null) => {
    recordatorio.clearErrors();
    recordatorio.reset();
    const evento = e || props.eventos[0];
    recordatorio.id_evento = evento?.id || '';
    elegirEvento();
    modalRecordatorio.value = true;
};
const elegirEvento = () => {
    const e = eventoRecordatorio.value;
    const fecha = e?.proximas?.[0]?.fecha || hoyLima();
    recordatorio.fecha_evento = fecha;
    recordatorio.enviar_fecha = fecha;
    // Por defecto, una hora antes del evento.
    const [h, m] = (e?.hora || '09:00').split(':').map(Number);
    const antes = Math.max(0, h * 60 + m - 60);
    recordatorio.enviar_hora = `${String(Math.floor(antes / 60)).padStart(2, '0')}:${String(antes % 60).padStart(2, '0')}`;
};
watch(() => recordatorio.fecha_evento, (f) => { if (f) recordatorio.enviar_fecha = f; });

const guardarRecordatorio = () => {
    recordatorio
        .transform((d) => ({ id_evento: d.id_evento, fecha_evento: d.fecha_evento, enviar_en: `${d.enviar_fecha} ${d.enviar_hora}`, texto: d.texto, destinatarios: d.destinatarios }))
        .post(route('agentes.recordatorios.store', props.agente.id), { preserveScroll: true, onSuccess: () => { modalRecordatorio.value = false; } });
};
const cancelarRecordatorio = (r) => {
    if (confirm('¿Cancelar este recordatorio?')) router.delete(route('agentes.recordatorios.destroy', [props.agente.id, r.id]), { preserveScroll: true });
};

// Mientras haya recordatorios enviándose, se refresca su avance.
let sondeo = null;
watch(() => props.recordatorios.some((r) => r.estado === 'enviando'), (hay) => {
    clearInterval(sondeo);
    if (hay) sondeo = setInterval(() => router.reload({ only: ['recordatorios'], preserveScroll: true }), 10000);
}, { immediate: true });
onBeforeUnmount(() => clearInterval(sondeo));
</script>

<template>
    <div class="space-y-5">
        <!-- ═════ Eventos ═════ -->
        <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-medium text-ink">Eventos</h3>
                    <p class="text-sm text-ink/60">Clases o actividades. El bot las menciona, inscribe a los clientes por día y les recuerda.</p>
                </div>
                <PrimaryButton type="button" @click="abrirEvento()"><Plus class="mr-1.5 size-4" /> Nuevo evento</PrimaryButton>
            </div>

            <div v-if="!eventos.length" class="mt-4 rounded-xl border border-dashed border-border p-8 text-center">
                <CalendarDays class="mx-auto size-9 text-ink/30" />
                <p class="mt-2 text-sm text-ink/60">Crea tu primer evento, por ejemplo «Funcional», de lunes a sábado a las 9:00.</p>
            </div>

            <div v-else class="mt-4 grid gap-3 xl:grid-cols-2">
                <div v-for="e in eventos" :key="e.id" class="rounded-xl border border-border p-4" :class="{ 'opacity-60': !e.activo }">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 font-medium text-ink">
                                {{ e.nombre }}
                                <span v-if="!e.activo" class="rounded-full bg-surface px-2 py-0.5 text-[11px] text-ink/55">Inactivo</span>
                                <span v-if="e.promocionar" class="flex items-center gap-1 rounded-full bg-vino-subtle px-2 py-0.5 text-[11px] text-vino"><Megaphone class="size-3" /> Lo promociona</span>
                            </p>
                            <p class="mt-0.5 flex items-center gap-1.5 text-sm text-ink/65"><Clock class="size-3.5" /> {{ e.diasTexto }} · {{ e.hora }} · {{ e.duracion_minutos }} min<template v-if="e.cupo"> · cupo {{ e.cupo }}</template></p>
                            <p v-if="e.recordatorio.activo" class="mt-0.5 flex items-center gap-1.5 text-xs text-ink/55">
                                <BellRing class="size-3.5" /> Recordatorio {{ ANTES.find((a) => a[0] === e.recordatorio.minutos_antes)?.[1] || e.recordatorio.minutos_antes + ' min' }} antes a {{ DESTINOS[e.recordatorio.destinatarios].toLowerCase() }}
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <button type="button" class="rounded-lg p-1.5 text-ink/55 hover:bg-surface hover:text-ink" title="Editar" @click="abrirEvento(e)"><Pencil class="size-4" /></button>
                            <button type="button" class="rounded-lg p-1.5 text-ink/55 hover:bg-red-50 hover:text-red-600" title="Eliminar" @click="eliminarEvento(e)"><Trash2 class="size-4" /></button>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            v-for="p in e.proximas"
                            :key="p.fecha"
                            type="button"
                            class="flex items-center gap-1.5 rounded-full border border-border px-3 py-1 text-xs text-ink/75 hover:border-vino hover:text-vino"
                            @click="abrirInscritos(e, p.fecha)"
                        >
                            <span class="capitalize">{{ p.texto }}</span>
                            <span class="flex items-center gap-0.5 font-medium"><Users class="size-3" /> {{ p.inscritos }}<template v-if="e.cupo">/{{ e.cupo }}</template></span>
                        </button>
                        <button type="button" class="rounded-full px-3 py-1 text-xs text-vino hover:underline" @click="abrirInscritos(e)">Ver inscritos</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- ═════ Recordatorios ═════ -->
        <section v-if="eventos.length" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-medium text-ink">Recordatorios</h3>
                    <p class="text-sm text-ink/60">Se envían de uno en uno, con unos segundos entre cada mensaje, para cuidar tu número.</p>
                </div>
                <SecondaryButton type="button" @click="abrirRecordatorio()"><BellRing class="mr-1.5 size-4" /> Programar recordatorio</SecondaryButton>
            </div>

            <p v-if="!recordatorios.length" class="mt-4 rounded-xl border border-dashed border-border p-5 text-center text-sm text-ink/50">Aún no hay recordatorios.</p>
            <div v-else class="mt-4 divide-y divide-border">
                <div v-for="r in recordatorios" :key="r.id" class="flex flex-wrap items-start gap-3 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-medium text-ink">{{ r.evento }}</span>
                            <span class="text-ink/55">del {{ r.fechaEvento }}</span>
                            <span class="rounded-full px-2 py-0.5 text-[11px]" :class="ESTADOS[r.estado]?.[1]">{{ ESTADOS[r.estado]?.[0] || r.estado }}</span>
                            <span class="text-[11px] text-ink/45">{{ ORIGENES[r.origen] || r.origen }}</span>
                        </p>
                        <p class="mt-0.5 text-xs text-ink/55">
                            {{ fechaHora(r.enviarEn) }} · {{ DESTINOS[r.destinatarios] }}
                            <template v-if="['enviando', 'enviado'].includes(r.estado)"> · {{ r.enviados }}/{{ r.total }} enviados<template v-if="r.fallidos"> ({{ r.fallidos }} sin enviar)</template></template>
                        </p>
                        <p class="mt-1 line-clamp-2 text-xs text-ink/65">{{ r.texto }}</p>
                    </div>
                    <button v-if="['pendiente', 'enviando'].includes(r.estado)" type="button" class="rounded-full border border-border px-3 py-1 text-xs text-ink/65 hover:border-red-300 hover:text-red-600" @click="cancelarRecordatorio(r)">Cancelar</button>
                </div>
            </div>
        </section>

        <!-- ═════ Excel ═════ -->
        <section v-if="eventos.length" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
            <h3 class="font-medium text-ink">Descargar inscritos</h3>
            <p class="text-sm text-ink/60">Excel con todas las inscripciones. Sin fechas: los últimos 30 días y los próximos 30.</p>
            <div class="mt-3 flex flex-wrap items-end gap-3">
                <div>
                    <InputLabel value="Desde" />
                    <input v-model="excel.desde" type="date" :class="campoClase" class="mt-1" />
                </div>
                <div>
                    <InputLabel value="Hasta" />
                    <input v-model="excel.hasta" type="date" :class="campoClase" class="mt-1" />
                </div>
                <a :href="urlExcel()" class="inline-flex items-center gap-1.5 rounded-full bg-vino px-4 py-2 text-sm text-vino-fg hover:opacity-90"><Download class="size-4" /> Descargar Excel</a>
            </div>
        </section>

        <!-- ═════ Modal: evento ═════ -->
        <Modal :show="modalEvento" max-width="2xl" @close="modalEvento = false">
            <form class="max-h-[88vh] space-y-4 overflow-y-auto p-6" @submit.prevent="guardarEvento">
                <h3 class="text-lg font-medium text-ink">{{ editando ? 'Editar evento' : 'Nuevo evento' }}</h3>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel value="Nombre" />
                        <TextInput v-model="form.nombre" class="mt-1 block w-full" required placeholder="Ej: Funcional" />
                        <InputError class="mt-1" :message="form.errors.nombre" />
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <InputLabel value="Hora" />
                            <input v-model="form.hora" type="time" required :class="campoClase" class="mt-1" />
                        </div>
                        <div>
                            <InputLabel value="Minutos" />
                            <input v-model.number="form.duracion_minutos" type="number" min="5" max="600" required :class="campoClase" class="mt-1" />
                        </div>
                        <div>
                            <InputLabel value="Cupo" />
                            <input v-model.number="form.cupo" type="number" min="1" placeholder="Libre" :class="campoClase" class="mt-1" />
                        </div>
                    </div>
                </div>
                <InputError :message="form.errors.hora || form.errors.duracion_minutos || form.errors.cupo" />

                <div>
                    <InputLabel value="¿Cuándo es?" />
                    <div class="mt-1.5 flex w-fit rounded-full bg-surface p-0.5 text-sm">
                        <button v-for="o in [[false, 'Cada semana'], [true, 'Una sola fecha']]" :key="o[1]" type="button" class="rounded-full px-3 py-1 transition" :class="unaVez === o[0] ? 'bg-vino text-vino-fg' : 'text-ink/60'" @click="unaVez = o[0]">{{ o[1] }}</button>
                    </div>
                    <input v-if="unaVez" v-model="form.fecha" type="date" required :class="campoClase" class="mt-2 max-w-xs" />
                    <div v-else class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="d in DIAS"
                            :key="d[0]"
                            type="button"
                            class="size-9 rounded-full border text-sm transition"
                            :class="form.dias.includes(d[0]) ? 'border-vino bg-vino text-vino-fg' : 'border-border text-ink/65 hover:border-vino'"
                            @click="alternarDia(d[0])"
                        >{{ d[1] }}</button>
                    </div>
                    <InputError class="mt-1" :message="form.errors.dias || form.errors.fecha" />
                </div>

                <div>
                    <InputLabel value="Descripción (el bot la usa para contarlo)" />
                    <textarea v-model="form.descripcion" rows="2" maxlength="1000" :class="campoClase" class="mt-1" placeholder="Ej: Clase grupal de alta intensidad, 45 min. Trae toalla y agua. Apta para todos los niveles."></textarea>
                </div>

                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    <label class="flex items-center gap-2 text-sm text-ink/80"><input v-model="form.promocionar" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> El bot lo menciona por iniciativa propia</label>
                    <label class="flex items-center gap-2 text-sm text-ink/80"><input v-model="form.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> Activo</label>
                </div>

                <div class="rounded-xl border border-border p-4">
                    <label class="flex items-center justify-between gap-3">
                        <span>
                            <span class="block text-sm font-medium text-ink">Recordatorio automático</span>
                            <span class="block text-xs text-ink/55">Antes de cada fecha, por WhatsApp.</span>
                        </span>
                        <Switch v-model="form.recordatorio.activo" />
                    </label>
                    <div v-if="form.recordatorio.activo" class="mt-3 space-y-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <InputLabel value="Cuándo" />
                                <select v-model.number="form.recordatorio.minutos_antes" :class="campoClase" class="mt-1">
                                    <option v-for="a in ANTES" :key="a[0]" :value="a[0]">{{ a[1] }} antes</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel value="A quiénes" />
                                <select v-model="form.recordatorio.destinatarios" :class="campoClase" class="mt-1">
                                    <option v-for="(n, k) in DESTINOS" :key="k" :value="k">{{ n }}</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <InputLabel value="Mensaje" />
                            <textarea v-model="form.recordatorio.texto" rows="2" maxlength="1000" :class="campoClase" class="mt-1" :placeholder="textoRecordatorio"></textarea>
                            <p class="mt-1 text-xs text-ink/50">Variables: {nombre} {evento} {hora} {fecha}. Se agrega solo «responde BAJA para no recibir más».</p>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-border pt-4">
                    <SecondaryButton type="button" @click="modalEvento = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">{{ editando ? 'Guardar' : 'Crear evento' }}</PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- ═════ Modal: inscritos ═════ -->
        <Modal :show="modalInscritos" max-width="2xl" @close="modalInscritos = false">
            <div class="max-h-[88vh] space-y-4 overflow-y-auto p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-medium text-ink">{{ eventoAbierto?.nombre }}</h3>
                        <p class="text-sm capitalize text-ink/60">{{ lista?.fechaTexto }} · {{ eventoAbierto?.hora }}</p>
                    </div>
                    <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-surface" @click="modalInscritos = false"><X class="size-4" /></button>
                </div>

                <div v-if="lista" class="flex flex-wrap gap-1.5">
                    <button
                        v-for="f in lista.fechas"
                        :key="f"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs capitalize transition"
                        :class="f === lista.fecha ? 'border-vino bg-vino text-vino-fg' : 'border-border text-ink/65 hover:border-vino'"
                        @click="cargarInscritos(f)"
                    >{{ textoFecha(f) }}</button>
                </div>

                <div v-if="cargando && !lista" class="py-8 text-center text-sm text-ink/50"><Loader2 class="mx-auto size-5 animate-spin" /></div>
                <template v-else-if="lista">
                    <div>
                        <p class="text-sm font-medium text-ink">Inscritos: {{ lista.inscritos.length }}<template v-if="eventoAbierto?.cupo"> de {{ eventoAbierto.cupo }}</template></p>
                        <ul class="mt-2 divide-y divide-border rounded-xl border border-border">
                            <li v-for="i in lista.inscritos" :key="i.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                                <span class="min-w-0 flex-1 truncate text-ink">{{ i.nombre }}</span>
                                <span class="text-xs text-ink/50">{{ i.telefono ? '+' + i.telefono : '' }}</span>
                                <span class="text-[11px] text-ink/40">{{ { bot: 'bot', manual: 'panel', admin: 'admin' }[i.origen] }}</span>
                                <button type="button" class="rounded p-1 text-ink/45 hover:text-red-600" title="Quitar" @click="quitar(i)"><Trash2 class="size-3.5" /></button>
                            </li>
                            <li v-if="!lista.inscritos.length" class="px-3 py-4 text-center text-sm text-ink/50">Nadie inscrito todavía.</li>
                        </ul>
                    </div>

                    <form class="rounded-xl bg-surface/70 p-3" @submit.prevent="inscribir">
                        <p class="mb-2 flex items-center gap-1.5 text-sm font-medium text-ink"><UserPlus class="size-4" /> Inscribir a alguien</p>
                        <div class="flex flex-wrap gap-2">
                            <TextInput v-model="nueva.nombre" class="min-w-[10rem] flex-1 text-sm" placeholder="Nombre" required />
                            <TextInput v-model="nueva.telefono" class="min-w-[10rem] flex-1 text-sm" placeholder="Celular (ej: 999 888 777)" required />
                            <PrimaryButton :disabled="guardandoInscripcion">Inscribir</PrimaryButton>
                        </div>
                        <InputError class="mt-1" :message="errorInscribir" />
                    </form>

                    <div>
                        <p class="text-sm font-medium text-ink">Habituales <span class="font-normal text-ink/50">(al menos {{ agente.habituales_minimo }} veces en 30 días)</span></p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span v-for="h in lista.habituales" :key="h.id_contacto" class="rounded-full bg-surface px-2.5 py-0.5 text-xs text-ink/70">{{ h.nombre }} · {{ h.veces }}</span>
                            <span v-if="!lista.habituales.length" class="text-xs text-ink/50">Aún no hay habituales.</span>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <a :href="urlExcel(eventoAbierto.id)" class="inline-flex items-center gap-1.5 text-sm text-vino hover:underline"><Download class="size-4" /> Excel de este evento</a>
                    </div>
                </template>
            </div>
        </Modal>

        <!-- ═════ Modal: recordatorio manual ═════ -->
        <Modal :show="modalRecordatorio" max-width="lg" @close="modalRecordatorio = false">
            <form class="space-y-4 p-6" @submit.prevent="guardarRecordatorio">
                <h3 class="text-lg font-medium text-ink">Programar recordatorio</h3>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <InputLabel value="Evento" />
                        <select v-model="recordatorio.id_evento" :class="campoClase" class="mt-1" required @change="elegirEvento">
                            <option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.nombre }} ({{ e.hora }})</option>
                        </select>
                    </div>
                    <div>
                        <InputLabel value="Fecha del evento" />
                        <input v-model="recordatorio.fecha_evento" type="date" required :class="campoClase" class="mt-1" />
                    </div>
                    <div>
                        <InputLabel value="Enviar el" />
                        <input v-model="recordatorio.enviar_fecha" type="date" required :class="campoClase" class="mt-1" />
                    </div>
                    <div>
                        <InputLabel value="A las" />
                        <input v-model="recordatorio.enviar_hora" type="time" required :class="campoClase" class="mt-1" />
                    </div>
                </div>
                <div>
                    <InputLabel value="A quiénes" />
                    <select v-model="recordatorio.destinatarios" :class="campoClase" class="mt-1">
                        <option v-for="(n, k) in DESTINOS" :key="k" :value="k">{{ n }}</option>
                    </select>
                </div>
                <div>
                    <InputLabel value="Mensaje" />
                    <textarea v-model="recordatorio.texto" rows="3" maxlength="1000" :class="campoClase" class="mt-1" :placeholder="eventoRecordatorio?.recordatorio?.texto || textoRecordatorio"></textarea>
                    <p class="mt-1 text-xs text-ink/50">Variables: {nombre} {evento} {hora} {fecha}. Vacío = el mensaje del evento.</p>
                </div>
                <InputError :message="recordatorio.errors.recordatorio || recordatorio.errors.enviar_en || recordatorio.errors.fecha_evento" />

                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modalRecordatorio = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="recordatorio.processing">Programar</PrimaryButton>
                </div>
            </form>
        </Modal>
    </div>
</template>
