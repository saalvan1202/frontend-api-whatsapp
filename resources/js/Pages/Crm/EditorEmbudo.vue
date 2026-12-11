<script setup>
// Editor de un embudo (nombre, prefijo, color, cómo entra, etapas y campos). Se abre desde su tablero.
import { computed, nextTick, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, Sparkles, Trash2, X } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';
import { COLORES, TIPOS_CAMPO, TIPOS_ETAPA, color } from './util';

const props = defineProps({
    show: { type: Boolean, default: false },
    embudo: { type: Object, default: null },
    colores: { type: Array, default: () => [] },
    tiposCampo: { type: Array, default: () => [] },
    // Abre con una etapa nueva lista para escribir (la columna "+ Agregar etapa" del tablero).
    conEtapaNueva: { type: Boolean, default: false },
});
const emit = defineEmits(['cerrar']);

const form = useForm({ nombre: '', prefijo: '', descripcion: '', color: 'vino', activo: true, etapas: [], campos: [], descripcionIa: '', palabrasTexto: '' });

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
    form.etapas = e.etapas.map((x) => ({ ...x }));
    form.campos = (e.campos || []).map((c) => ({ ...c, opcionesTexto: (c.opciones || []).join(', ') }));
    if (props.conEtapaNueva) {
        agregarEtapa();
        nextTick(() => document.querySelector('[data-etapa-nueva]')?.focus());
    }
};
watch(() => props.show, (v) => { if (v) cargar(); }, { immediate: true });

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
    const nueva = { id: null, nombre: '', color: 'azul', tipo: 'abierta', casos: 0, nueva: true };
    const arr = [...form.etapas];
    arr.splice(i === -1 ? arr.length : i, 0, nueva);
    form.etapas = arr;
};
const quitarEtapa = (i) => { form.etapas = form.etapas.filter((_, k) => k !== i); };

const agregarCampo = () => { form.campos = [...form.campos, { clave: null, nombre: '', tipo: 'texto', opcionesTexto: '' }]; };
const quitarCampo = (i) => { form.campos = form.campos.filter((_, k) => k !== i); };

const guardar = () => {
    form.transform(({ descripcionIa, palabrasTexto, ...d }) => ({
        ...d,
        entrada: { descripcion: descripcionIa, palabras: palabrasTexto.split(',').map((p) => p.trim()).filter(Boolean) },
        etapas: d.etapas.map(({ id, nombre, color: c, tipo }) => ({ id, nombre, color: c, tipo })),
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
                    <p class="antetitulo mb-1.5">Configurar embudo</p>
                    <h3 class="text-2xl font-normal text-ink">{{ embudo.nombre }}</h3>
                </div>
                <label class="flex items-center gap-2 pt-1 text-sm text-ink/70">
                    <input v-model="form.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> Activo
                </label>
            </div>

            <div v-if="errores.length" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">
                <p v-for="(m, i) in errores" :key="i">{{ m }}</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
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
                <div class="mb-2 flex items-end justify-between">
                    <div>
                        <p class="font-medium text-ink">Etapas</p>
                        <p class="text-xs text-ink/50">Las columnas del tablero, en orden. Las de tipo «Ganada», «Perdida» o «Terminada» cierran el caso.</p>
                    </div>
                    <button type="button" class="flex items-center gap-1 rounded-full px-3 py-1 text-sm font-medium text-vino hover:bg-vino-subtle" @click="agregarEtapa"><Plus class="size-4" /> Etapa</button>
                </div>
                <div class="space-y-2">
                    <div
                        v-for="(et, i) in form.etapas"
                        :key="et.id ?? `n${i}`"
                        class="flex items-center gap-2 rounded-xl border bg-surface/50 p-2"
                        :class="et.nueva ? 'border-vino/50 ring-2 ring-vino/15' : 'border-border'"
                    >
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
                        <button
                            type="button"
                            class="rounded-lg p-1 text-ink/40 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30"
                            :disabled="et.casos > 0 || form.etapas.length <= 2"
                            :title="et.casos ? 'Tiene casos: muévelos antes de quitarla' : 'Quitar'"
                            @click="quitarEtapa(i)"
                        ><X class="size-4" /></button>
                    </div>
                </div>
            </section>

            <!-- Cómo entra -->
            <section class="space-y-3 rounded-xl border border-border bg-surface/40 p-4">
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
            </section>

            <!-- Campos propios -->
            <section>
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
                    v-if="!embudo.casosAbiertos"
                    type="button"
                    class="flex items-center gap-1.5 rounded-full px-3 py-2 text-sm text-ink/50 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-500/10"
                    @click="eliminar"
                ><Trash2 class="size-4" /> Eliminar embudo</button>
                <span v-else class="text-xs text-ink/40">Tiene casos abiertos: desactívalo para ocultarlo.</span>
                <div class="ml-auto flex gap-2">
                    <button type="button" class="rounded-full px-4 py-2 text-sm font-medium text-ink/60 hover:bg-surface" @click="emit('cerrar')">Cancelar</button>
                    <button type="submit" :disabled="form.processing" class="rounded-full bg-vino px-5 py-2 text-sm font-medium text-vino-fg hover:bg-vino-hover disabled:opacity-50">Guardar embudo</button>
                </div>
            </div>
        </form>
    </Modal>
</template>
