<script setup>
// Panel CRM dentro del chat: casos del contacto y crear uno nuevo sin salir de la conversación.
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { KanbanSquare, Loader2, Plus } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import DetalleCaso from '../Crm/DetalleCaso.vue';
import { ESTADOS_CASO, color, dinero, errorDe } from '../Crm/util';

const props = defineProps({
    abierto: { type: Boolean, default: false },
    instancia: { type: String, required: true },
    chat: { type: Object, default: null }, // { jid, nombre }
});
const emit = defineEmits(['update:abierto']);

const yo = computed(() => usePage().props.auth.user?.id);

const visible = computed({
    get: () => props.abierto,
    set: (v) => emit('update:abierto', v),
});

const cargando = ref(false);
const error = ref('');
const datos = ref(null); // { contacto, casos, embudos, equipo, puedeGestionar, puedeVerTodos }

const cargar = async () => {
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('crm.chat', props.instancia), { params: { jid: props.chat.jid }, silent: true });
        datos.value = data;
        if (!data.casos.length && data.puedeGestionar) iniciarNuevo();
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        cargando.value = false;
    }
};

watch(() => [props.abierto, props.chat?.jid], ([a]) => {
    if (a && props.chat) {
        datos.value = null;
        creando.value = false;
        cargar();
    }
});

// ── Nuevo caso ──
const creando = ref(false);
const nuevo = ref({});
const guardando = ref(false);
const embudoNuevo = computed(() => datos.value?.embudos.find((e) => e.id === nuevo.value.id_embudo));

const iniciarNuevo = () => {
    const e = datos.value.embudos[0];
    nuevo.value = {
        id_embudo: e?.id,
        id_etapa: e?.etapas.find((x) => x.tipo === 'abierta')?.id,
        titulo: `Consulta de ${props.chat.nombre || 'cliente'}`.slice(0, 150),
        id_asignado: yo.value,
    };
    creando.value = true;
};

watch(() => nuevo.value.id_embudo, () => {
    if (embudoNuevo.value && !embudoNuevo.value.etapas.some((x) => x.id === nuevo.value.id_etapa)) {
        nuevo.value.id_etapa = embudoNuevo.value.etapas.find((x) => x.tipo === 'abierta')?.id;
    }
});

const crear = async () => {
    guardando.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route('crm.casos.store'), {
            ...nuevo.value,
            id_asignado: nuevo.value.id_asignado || null,
            instancia: props.instancia,
            jid: props.chat.jid,
            nombre: props.chat.nombre || null,
        });
        creando.value = false;
        await cargar();
        detalleId.value = data.caso.id;
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        guardando.value = false;
    }
};

// ── Detalle ──
const detalleId = ref(null);
const alActualizar = (c) => {
    const i = datos.value?.casos.findIndex((x) => x.id === c.id) ?? -1;
    if (i !== -1) cargar();
};
</script>

<template>
    <Sheet v-model:open="visible">
        <SheetContent side="right" class="flex w-full flex-col gap-0 border-border bg-card p-0 text-ink sm:max-w-md">
            <SheetHeader class="border-b border-border p-5 pr-12 text-left">
                <SheetTitle class="flex items-center gap-2 font-display text-lg font-bold text-ink"><KanbanSquare class="size-5 text-vino" /> CRM</SheetTitle>
                <SheetDescription class="truncate text-sm text-ink/60">
                    {{ chat?.nombre || 'Contacto' }}<template v-if="datos?.contacto?.telefono"> · +{{ datos.contacto.telefono }}</template>
                </SheetDescription>
            </SheetHeader>

            <div class="flex-1 space-y-4 overflow-y-auto p-5">
                <div v-if="cargando && !datos" class="flex justify-center py-10 text-ink/40"><Loader2 class="size-6 animate-spin" /></div>
                <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>

                <template v-if="datos">
                    <p v-if="!datos.embudos.length" class="rounded-xl border border-dashed border-border p-4 text-center text-sm text-ink/50">
                        Aún no hay embudos. {{ datos.puedeGestionar ? 'Créalos en CRM → Embudos.' : 'Pide al administrador que cree uno.' }}
                    </p>

                    <!-- Casos del contacto -->
                    <div v-if="datos.casos.length" class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink/40">Casos de este contacto</p>
                        <button
                            v-for="c in datos.casos"
                            :key="c.id"
                            type="button"
                            class="block w-full rounded-xl border border-border p-3 text-left transition hover:border-vino/40"
                            @click="detalleId = c.id"
                        >
                            <p class="flex items-start justify-between gap-2">
                                <span class="font-semibold text-ink"><span class="mr-1 text-xs tabular-nums text-ink/40">{{ c.codigo }}</span>{{ c.titulo }}</span>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="ESTADOS_CASO[c.estado][1]">{{ ESTADOS_CASO[c.estado][0] }}</span>
                            </p>
                            <p class="mt-1 flex items-center gap-2 text-xs text-ink/60">
                                {{ c.embudo || 'Cola de entrada' }}
                                <span v-if="c.etapa" class="flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold" :class="color(c.etapaColor).suave">{{ c.etapa }}</span>
                                <span v-else-if="c.clasificacion?.motivo" class="truncate text-ink/40">{{ c.clasificacion.motivo }}</span>
                                <span v-if="c.valor" class="ml-auto tabular-nums">{{ dinero(c.valor) }}</span>
                            </p>
                            <p v-if="c.descripcion" class="mt-1 line-clamp-2 text-xs text-ink/60">{{ c.descripcion }}</p>
                            <p v-if="c.asignado" class="mt-1 text-xs text-ink/40">Responsable: {{ c.asignado.nombre }}</p>
                        </button>
                    </div>
                    <p v-else-if="datos.embudos.length && !creando" class="text-sm text-ink/50">Este contacto aún no tiene casos.</p>

                    <!-- Nuevo caso -->
                    <template v-if="datos.puedeGestionar && datos.embudos.length">
                        <button v-if="!creando" type="button" class="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-vino/40 py-2.5 text-sm font-semibold text-vino hover:bg-vino-subtle/50" @click="iniciarNuevo">
                            <Plus class="size-4" /> Nuevo caso
                        </button>
                        <form v-else class="space-y-3 rounded-xl border border-border bg-surface/50 p-4" @submit.prevent="crear">
                            <p class="font-semibold text-ink">Nuevo caso</p>
                            <label class="block text-sm">
                                <span class="mb-1 block text-xs font-semibold text-ink/50">Título</span>
                                <input v-model="nuevo.titulo" required maxlength="150" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30" />
                            </label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block text-sm">
                                    <span class="mb-1 block text-xs font-semibold text-ink/50">Embudo</span>
                                    <select v-model="nuevo.id_embudo" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30">
                                        <option v-for="e in datos.embudos" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                                    </select>
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1 block text-xs font-semibold text-ink/50">Etapa</span>
                                    <select v-model="nuevo.id_etapa" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30">
                                        <option v-for="et in embudoNuevo?.etapas || []" :key="et.id" :value="et.id">{{ et.nombre }}</option>
                                    </select>
                                </label>
                            </div>
                            <label v-if="datos.puedeVerTodos" class="block text-sm">
                                <span class="mb-1 block text-xs font-semibold text-ink/50">Responsable (también atiende el chat)</span>
                                <select v-model="nuevo.id_asignado" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30">
                                    <option :value="null">Sin responsable</option>
                                    <option v-for="m in datos.equipo" :key="m.id" :value="m.id">{{ m.nombre }}</option>
                                </select>
                            </label>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="rounded-xl px-3 py-2 text-sm font-semibold text-ink/60 hover:bg-card" @click="creando = false">Cancelar</button>
                                <button type="submit" :disabled="guardando" class="flex items-center gap-2 rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90 disabled:opacity-50">
                                    <Loader2 v-if="guardando" class="size-4 animate-spin" /> Crear caso
                                </button>
                            </div>
                        </form>
                    </template>
                </template>
            </div>
        </SheetContent>
    </Sheet>

    <DetalleCaso
        :caso-id="detalleId"
        :equipo="datos?.equipo || []"
        :puede-gestionar="!!datos?.puedeGestionar"
        :puede-ver-todos="!!datos?.puedeVerTodos"
        en-chat
        @cerrar="detalleId = null"
        @actualizado="alActualizar"
        @eliminado="cargar"
    />
</template>
