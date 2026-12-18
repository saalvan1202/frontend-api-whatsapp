<script setup>
// Ficha de un contacto (panel lateral): datos editables, sus casos, sus reuniones, abrir el chat y crear un caso.
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { CalendarClock, KanbanSquare, Loader2, Mail, MessageCircle, Phone, Plus, UserRound, Video } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { ESTADOS_CASO, color, errorDe, fechaHora } from '../Crm/util';

const props = defineProps({
    contactoId: { type: Number, default: null },
    dispositivos: { type: Array, default: () => [] }, // [{instancia, nombre}] a los que el usuario tiene acceso
    embudos: { type: Array, default: () => [] }, // solo si puede crear casos
    puedeEditar: { type: Boolean, default: false },
});
const emit = defineEmits(['cerrar', 'guardado']);

const abierto = computed({
    get: () => props.contactoId !== null,
    set: (v) => { if (!v) emit('cerrar'); },
});

const datos = ref(null); // {contacto, casos, reuniones}
const cargando = ref(false);
const error = ref('');
const form = ref({ nombre: '', telefono: '', correo: '' });
const guardando = ref(false);
const aviso = ref('');

// Número por el que se abre el chat o se crea el caso: el de su último caso, si el usuario lo tiene; si no, el primero.
const instancia = ref('');
const nuevoCaso = ref(null); // {id_embudo, titulo} mientras se crea
const creando = ref(false);

const llenar = (d) => {
    datos.value = d;
    form.value = { nombre: d.contacto.nombre || '', telefono: d.contacto.telefono || '', correo: d.contacto.correo || '' };
    const mias = props.dispositivos.map((x) => x.instancia);
    instancia.value = d.contacto.instancias.find((i) => mias.includes(i)) || mias[0] || '';
};

const cargar = async () => {
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('contactos.show', props.contactoId), { silent: true });
        llenar(data);
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        cargando.value = false;
    }
};

watch(() => props.contactoId, (id) => {
    datos.value = null;
    aviso.value = '';
    nuevoCaso.value = null;
    if (id) cargar();
}, { immediate: true });

const c = computed(() => datos.value?.contacto);
const cambiado = computed(() => c.value && (
    form.value.nombre.trim() !== (c.value.nombre || '')
    || form.value.telefono.replace(/\D/g, '') !== (c.value.telefono || '')
    || form.value.correo.trim() !== (c.value.correo || '')
));

const guardar = async () => {
    if (guardando.value || !cambiado.value) return;
    guardando.value = true;
    error.value = '';
    aviso.value = '';
    try {
        const { data } = await axios.patch(route('contactos.update', c.value.id), form.value, { silent: true });
        llenar(data);
        aviso.value = 'Contacto guardado.';
        emit('guardado', data.contacto);
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        guardando.value = false;
    }
};

// El chat de un contacto conocido solo por número se abre con su jid de teléfono.
const jidChat = computed(() => c.value?.jid || (c.value?.telefono ? `${c.value.telefono}@s.whatsapp.net` : null));

const abrirNuevoCaso = () => {
    nuevoCaso.value = { id_embudo: props.embudos[0]?.id ?? null, titulo: `Conversación con ${c.value.etiqueta}` };
    error.value = '';
};

const crearCaso = async () => {
    if (creando.value || !nuevoCaso.value?.id_embudo) return;
    creando.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route('crm.casos.store'), {
            id_embudo: nuevoCaso.value.id_embudo,
            titulo: nuevoCaso.value.titulo,
            ...(instancia.value ? { instancia: instancia.value, jid: c.value.jid } : { telefono: c.value.telefono }),
        }, { silent: true });
        router.visit(route('crm', { embudo: data.caso.idEmbudo ?? nuevoCaso.value.id_embudo, caso: data.caso.id }));
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        creando.value = false;
    }
};

const enlaceCaso = (k) => route('crm', { embudo: k.idEmbudo ?? 'cola', caso: k.id });
const fechaReunion = (iso) => new Date(iso).toLocaleString('es-PE', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
</script>

<template>
    <Sheet v-model:open="abierto">
        <SheetContent side="right" class="flex w-full flex-col gap-0 overflow-hidden border-border bg-card p-0 text-ink sm:max-w-lg">
            <div v-if="cargando && !datos" class="flex flex-1 items-center justify-center text-ink/50"><Loader2 class="size-6 animate-spin" /></div>
            <div v-else-if="!datos" class="flex flex-1 items-center justify-center p-6 text-center text-sm text-red-600">{{ error || 'No se pudo abrir el contacto.' }}</div>

            <template v-else>
                <SheetHeader class="space-y-3 border-b border-border p-5 pr-12 text-left">
                    <div class="flex items-center gap-3">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-vino-subtle text-lg font-semibold text-vino">
                            <template v-if="c.nombre">{{ c.nombre.trim().charAt(0).toUpperCase() }}</template>
                            <UserRound v-else class="size-5" />
                        </span>
                        <div class="min-w-0">
                            <SheetTitle class="truncate text-xl font-medium text-ink">{{ c.nombre || 'Sin nombre' }}</SheetTitle>
                            <SheetDescription class="text-sm text-ink/55">
                                {{ c.telefono ? `+${c.telefono}` : 'Sin número conocido' }}<template v-if="c.creado"> · desde {{ fechaHora(c.creado) }}</template>
                            </SheetDescription>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-if="dispositivos.length > 1"
                            v-model="instancia"
                            class="rounded-full border-border bg-surface py-1.5 pl-3 pr-8 text-xs font-semibold text-ink focus:border-vino focus:ring-vino/30"
                            title="Número de WhatsApp"
                        >
                            <option v-for="d in dispositivos" :key="d.instancia" :value="d.instancia">{{ d.nombre }}</option>
                        </select>
                        <Link
                            v-if="instancia && jidChat"
                            :href="route('chat', { instancia, jid: jidChat })"
                            class="flex items-center gap-1.5 rounded-full bg-vino px-3.5 py-1.5 text-xs font-semibold text-vino-fg hover:bg-vino-hover"
                        ><MessageCircle class="size-4" /> Abrir chat</Link>
                        <button
                            v-if="embudos.length && !nuevoCaso"
                            type="button"
                            class="flex items-center gap-1.5 rounded-full border border-border px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-surface"
                            @click="abrirNuevoCaso"
                        ><Plus class="size-4" /> Crear caso</button>
                    </div>

                    <!-- Nuevo caso -->
                    <form v-if="nuevoCaso" class="space-y-2 rounded-xl border border-border bg-surface/60 p-3" @submit.prevent="crearCaso">
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink/50">Nuevo caso</p>
                        <div class="flex flex-wrap gap-2">
                            <select v-model.number="nuevoCaso.id_embudo" required class="rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30">
                                <option v-for="e in embudos" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                            </select>
                            <input v-model="nuevoCaso.titulo" required maxlength="150" placeholder="Título del caso" class="min-w-0 flex-1 rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30" />
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="rounded-full px-3 py-1.5 text-xs font-semibold text-ink/60 hover:bg-card" @click="nuevoCaso = null">Cancelar</button>
                            <button type="submit" class="rounded-full bg-vino px-3.5 py-1.5 text-xs font-semibold text-vino-fg hover:bg-vino-hover disabled:opacity-50" :disabled="creando">
                                {{ creando ? 'Creando…' : 'Crear y abrir' }}
                            </button>
                        </div>
                    </form>
                </SheetHeader>

                <div class="flex-1 space-y-6 overflow-y-auto p-5">
                    <p v-if="aviso" class="rounded-xl bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200">{{ aviso }}</p>
                    <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-200">{{ error }}</p>

                    <!-- Datos -->
                    <form class="space-y-3" @submit.prevent="guardar">
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink/40">Datos</p>
                        <label class="block text-sm">
                            <span class="flex items-center gap-1.5 font-medium text-ink"><UserRound class="size-4 text-ink/50" /> Nombre</span>
                            <input v-model="form.nombre" :disabled="!puedeEditar" maxlength="120" placeholder="Sin nombre" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30 disabled:opacity-70" />
                            <span class="mt-1 block text-xs text-ink/45">Solo cambia en Hilead; en WhatsApp sigue igual.{{ c.nombreEditado ? ' Puesto por tu equipo.' : '' }}</span>
                        </label>
                        <label class="block text-sm">
                            <span class="flex items-center gap-1.5 font-medium text-ink"><Phone class="size-4 text-ink/50" /> Celular</span>
                            <input v-model="form.telefono" :disabled="!puedeEditar" inputmode="tel" maxlength="25" placeholder="51 999 999 999" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm tabular-nums text-ink focus:border-vino focus:ring-vino/30 disabled:opacity-70" />
                        </label>
                        <label class="block text-sm">
                            <span class="flex items-center gap-1.5 font-medium text-ink"><Mail class="size-4 text-ink/50" /> Correo</span>
                            <input v-model="form.correo" :disabled="!puedeEditar" type="email" maxlength="150" placeholder="cliente@correo.com" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30 disabled:opacity-70" />
                        </label>
                        <div v-if="puedeEditar" class="flex justify-end">
                            <button type="submit" class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-vino-fg hover:bg-vino-hover disabled:opacity-40" :disabled="guardando || !cambiado">
                                {{ guardando ? 'Guardando…' : 'Guardar cambios' }}
                            </button>
                        </div>
                    </form>

                    <!-- Casos -->
                    <section class="space-y-2">
                        <p class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-ink/40"><KanbanSquare class="size-3.5" /> Casos</p>
                        <p v-if="!datos.casos.length" class="text-sm text-ink/50">{{ c.totalCasos ? 'Tiene casos de otras personas del equipo.' : 'Aún no tiene casos.' }}</p>
                        <Link
                            v-for="k in datos.casos"
                            :key="k.id"
                            :href="enlaceCaso(k)"
                            class="block rounded-xl border border-border p-3 transition hover:border-vino/40 hover:bg-surface/60"
                        >
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-bold tabular-nums text-ink/60">{{ k.codigo }}</span>
                                <span class="rounded-full px-2 py-0.5 font-semibold" :class="ESTADOS_CASO[k.estado]?.[1]">{{ ESTADOS_CASO[k.estado]?.[0] || k.estado }}</span>
                                <span v-if="k.etapa" class="flex items-center gap-1 text-ink/60"><span class="size-1.5 rounded-full" :class="color(k.etapa.color).dot" /> {{ k.etapa.nombre }}</span>
                                <span class="ml-auto text-ink/40">{{ fechaHora(k.creado) }}</span>
                            </div>
                            <p class="mt-1 truncate text-sm font-medium text-ink">{{ k.titulo }}</p>
                            <p class="text-xs text-ink/50">{{ k.embudo || 'Cola de entrada' }}<template v-if="k.asignado"> · {{ k.asignado }}</template></p>
                        </Link>
                    </section>

                    <!-- Reuniones -->
                    <section v-if="datos.reuniones.length" class="space-y-2">
                        <p class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-ink/40"><CalendarClock class="size-3.5" /> Reuniones</p>
                        <a
                            v-for="r in datos.reuniones"
                            :key="r.id"
                            :href="r.enlace || r.enlaceCalendario || undefined"
                            target="_blank"
                            rel="noopener"
                            class="flex items-center gap-2 rounded-xl border border-border p-3 text-sm transition hover:bg-surface/60"
                            :class="!r.futura && 'opacity-60'"
                        >
                            <Video class="size-4 shrink-0 text-vino" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-ink">{{ r.titulo }}</span>
                                <span class="text-xs text-ink/55">{{ fechaReunion(r.inicio) }}{{ r.futura ? '' : ' · pasada' }}{{ r.enviado ? ' · enlace enviado' : '' }}</span>
                            </span>
                        </a>
                    </section>
                </div>
            </template>
        </SheetContent>
    </Sheet>
</template>
