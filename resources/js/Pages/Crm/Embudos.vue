<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowLeft, ArrowUp, Headset, Inbox, KanbanSquare, Pencil, Plus, ShoppingBag, Sparkles, Ticket, Trash2, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import Modal from '@/Components/Modal.vue';
import { COLORES, TIPOS_CAMPO, TIPOS_ETAPA, color } from './util';

const props = defineProps({
    embudos: { type: Array, default: () => [] },
    plantillas: { type: Array, default: () => [] },
    colores: { type: Array, default: () => [] },
    tiposCampo: { type: Array, default: () => [] },
    ajustes: { type: Object, default: () => ({ cola_activa: false, ia_activa: false }) },
    iaDisponible: { type: Boolean, default: false },
});

// ── Cola de entrada ──
const ajustes = useForm({ ...props.ajustes });
const guardarAjustes = (campo, valor) => {
    ajustes[campo] = valor;
    if (campo === 'cola_activa' && !valor) ajustes.ia_activa = false;
    ajustes.patch(route('crm.ajustes'), { preserveScroll: true });
};

const ICONOS = { ventas: ShoppingBag, soporte: Headset, tickets: Ticket, otro: KanbanSquare };

// ── Nuevo embudo ──
const modalNuevo = ref(false);
const nuevo = useForm({ plantilla: 'ventas', nombre: '' });
const crear = () => {
    const antes = new Set(props.embudos.map((e) => e.id));
    nuevo.transform((d) => ({ ...d, plantilla: d.plantilla || null })).post(route('crm.embudos.store'), {
        preserveScroll: true,
        onSuccess: () => {
            modalNuevo.value = false;
            nuevo.reset();
            // Abre el editor del embudo recién creado para ajustarlo.
            const creado = props.embudos.find((e) => !antes.has(e.id));
            if (creado) editar(creado);
        },
    });
};

// ── Editor ──
const editando = ref(null);
const form = useForm({ nombre: '', prefijo: '', descripcion: '', color: 'vino', activo: true, etapas: [], campos: [], descripcionIa: '', palabrasTexto: '' });

const editar = (e) => {
    editando.value = e;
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
    const nueva = { id: null, nombre: '', color: 'azul', tipo: 'abierta', casos: 0 };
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
    })).put(route('crm.embudos.update', editando.value.id), {
        preserveScroll: true,
        onSuccess: () => { editando.value = null; },
    });
};

const eliminar = (e) => {
    if (confirm(`¿Eliminar el embudo «${e.nombre}»?`)) router.delete(route('crm.embudos.destroy', e.id), { preserveScroll: true });
};

// Errores de validación (incluye los de cada fila: etapas.0.nombre…).
const erroresEditor = computed(() => Object.values(form.errors));
</script>

<template>
    <Head title="Embudos" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Pipeline · Configuración" titulo="Tus" acento="embudos" descripcion="Los pasos de cada proceso de tu negocio: ventas, soporte, tickets o el que necesites.">
                <Link :href="route('crm')" class="inline-flex items-center gap-2 rounded-full border border-vino px-5 py-2 text-sm font-medium text-vino transition hover:bg-vino-subtle"><ArrowLeft class="size-4" /> Volver al tablero</Link>
            </Cabecera>
        </template>

        <div class="space-y-6">
            <AvisoFlash />

            <!-- Cola de entrada -->
            <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300"><Inbox class="size-5" /></span>
                    <div class="min-w-0 flex-1 space-y-3">
                        <div>
                            <h3 class="font-display text-lg text-ink font-medium">Cola de entrada</h3>
                            <p class="text-sm text-ink/60">
                                Cada conversación nueva por WhatsApp entra como caso <strong>sin identificar</strong>. Con los mensajes del cliente se decide a qué embudo va:
                                primero por <strong>palabras clave</strong> (gratis) y, si no alcanza, con <strong>IA</strong>. Lo que no se identifica sigue en la cola para que lo ubique tu equipo.
                            </p>
                        </div>
                        <label class="flex items-center gap-3 text-sm">
                            <input type="checkbox" :checked="ajustes.cola_activa" :disabled="ajustes.processing" class="rounded border-border text-vino focus:ring-vino/30" @change="guardarAjustes('cola_activa', $event.target.checked)" />
                            <span><strong class="text-ink">Crear un caso por cada conversación nueva</strong> <span class="text-ink/50">(si el contacto no tiene un caso abierto)</span></span>
                        </label>
                        <label class="flex items-center gap-3 text-sm" :class="{ 'opacity-50': !ajustes.cola_activa }">
                            <input type="checkbox" :checked="ajustes.ia_activa" :disabled="!ajustes.cola_activa || ajustes.processing" class="rounded border-border text-vino focus:ring-vino/30" @change="guardarAjustes('ia_activa', $event.target.checked)" />
                            <span class="flex items-center gap-1.5"><Sparkles class="size-4 text-vino" /><strong class="text-ink">Clasificar con IA</strong> <span class="text-ink/50">(Google Gemini, máximo 3 consultas por caso; los saludos no la usan)</span></span>
                        </label>
                        <p v-if="ajustes.ia_activa && !iaDisponible" class="rounded-xl bg-amber-50 p-2.5 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                            Falta configurar la clave de la IA en el servidor (GEMINI_API_KEY). Mientras tanto solo se usan las palabras clave.
                        </p>
                    </div>
                </div>
            </section>

            <div class="flex justify-end">
                <button type="button" class="flex items-center gap-2 rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90" @click="modalNuevo = true">
                    <Plus class="size-4" /> Nuevo embudo
                </button>
            </div>

            <p v-if="!embudos.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center text-sm text-ink/50">
                Aún no tienes embudos. Crea uno desde una plantilla (ventas, soporte o tickets) y adáptalo.
            </p>

            <div class="grid gap-4 lg:grid-cols-2">
                <article v-for="e in embudos" :key="e.id" class="rounded-2xl border border-border bg-card p-5 shadow-soft" :class="{ 'opacity-60': !e.activo }">
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl" :class="color(e.color).suave">
                            <component :is="ICONOS[e.tipo] || KanbanSquare" class="size-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <h3 class="flex flex-wrap items-center gap-2 font-display text-lg text-ink font-medium">
                                {{ e.nombre }}
                                <span class="rounded-md bg-surface px-1.5 py-0.5 text-[11px] font-bold tabular-nums text-ink/50" title="Prefijo del código de sus casos">{{ e.prefijo }}-0001</span>
                                <span v-if="!e.activo" class="rounded-full bg-ink/10 px-2 py-0.5 text-[11px] font-semibold text-ink/60">Desactivado</span>
                            </h3>
                            <p v-if="e.descripcion" class="text-sm text-ink/60">{{ e.descripcion }}</p>
                            <p class="mt-1 text-xs text-ink/40">{{ e.casosAbiertos }} casos abiertos · {{ e.campos.length }} campos propios</p>
                        </div>
                        <button type="button" class="rounded-lg p-2 text-ink/50 hover:bg-surface hover:text-ink" title="Editar" @click="editar(e)"><Pencil class="size-4" /></button>
                        <button v-if="!e.casosAbiertos" type="button" class="rounded-lg p-2 text-ink/40 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-500/10" title="Eliminar" @click="eliminar(e)"><Trash2 class="size-4" /></button>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-1.5">
                        <template v-for="(et, i) in e.etapas" :key="et.id">
                            <span class="flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold" :class="color(et.color).suave">
                                {{ et.nombre }}<span v-if="et.casos" class="tabular-nums opacity-70">{{ et.casos }}</span>
                            </span>
                            <span v-if="i < e.etapas.length - 1" class="text-ink/20">›</span>
                        </template>
                    </div>
                </article>
            </div>
        </div>

        <!-- Nuevo embudo -->
        <Modal :show="modalNuevo" max-width="2xl" @close="modalNuevo = false">
            <form class="space-y-5 p-6" @submit.prevent="crear">
                <h3 class="text-lg text-ink font-medium">Nuevo embudo</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <button
                        v-for="p in [...plantillas, { clave: '', nombre: 'En blanco', descripcion: 'Empieza con 3 etapas básicas y arma tu proceso.', etapas: ['Nuevo', 'En proceso', 'Terminado'] }]"
                        :key="p.clave"
                        type="button"
                        class="rounded-2xl border p-4 text-left transition"
                        :class="nuevo.plantilla === p.clave ? 'border-vino bg-vino-subtle/50 ring-2 ring-vino/20' : 'border-border hover:border-vino/40'"
                        @click="nuevo.plantilla = p.clave"
                    >
                        <p class="flex items-center gap-2 font-semibold text-ink">
                            <component :is="ICONOS[p.clave] || KanbanSquare" class="size-4 text-vino" /> {{ p.nombre }}
                        </p>
                        <p class="mt-1 text-xs text-ink/60">{{ p.descripcion }}</p>
                        <p class="mt-2 text-[11px] leading-relaxed text-ink/40">{{ p.etapas.join(' › ') }}</p>
                    </button>
                </div>
                <label class="block text-sm">
                    <span class="mb-1 block font-semibold text-ink">Nombre (opcional)</span>
                    <input v-model="nuevo.nombre" maxlength="80" placeholder="Ej: Ventas de cursos" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-ink/60 hover:bg-surface" @click="modalNuevo = false">Cancelar</button>
                    <button type="submit" :disabled="nuevo.processing" class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90 disabled:opacity-50">Crear y editar</button>
                </div>
            </form>
        </Modal>

        <!-- Editor -->
        <Modal :show="editando !== null" max-width="2xl" @close="editando = null">
            <form v-if="editando" class="space-y-6 p-6" @submit.prevent="guardar">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg text-ink font-medium">Editar embudo</h3>
                    <label class="flex items-center gap-2 text-sm text-ink/70">
                        <input v-model="form.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> Activo
                    </label>
                </div>

                <div v-if="erroresEditor.length" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">
                    <p v-for="(m, i) in erroresEditor" :key="i">{{ m }}</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
                    <div class="grid grid-cols-[1fr_6rem] gap-3">
                        <label class="block text-sm">
                            <span class="mb-1 block font-semibold text-ink">Nombre</span>
                            <input v-model="form.nombre" required maxlength="80" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                        </label>
                        <label class="block text-sm" title="Identifica el tipo de caso: VEN-0012">
                            <span class="mb-1 block font-semibold text-ink">Prefijo</span>
                            <input v-model="form.prefijo" required maxlength="6" class="w-full rounded-xl border-border bg-surface uppercase text-ink focus:border-vino focus:ring-vino/30" />
                        </label>
                    </div>
                    <div class="text-sm">
                        <span class="mb-1 block font-semibold text-ink">Color</span>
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
                        <span class="mb-1 block font-semibold text-ink">Descripción</span>
                        <input v-model="form.descripcion" maxlength="255" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                </div>

                <!-- Cómo entra -->
                <section class="space-y-3 rounded-xl border border-border bg-surface/40 p-4">
                    <div>
                        <p class="font-semibold text-ink">¿Qué casos entran a este embudo?</p>
                        <p class="text-xs text-ink/50">La cola de entrada usa esto para enviar aquí las conversaciones nuevas.</p>
                    </div>
                    <label class="block text-sm">
                        <span class="mb-1 block text-xs font-semibold text-ink/60">Palabras clave (separadas por coma) — si el cliente escribe una, entra aquí sin usar IA</span>
                        <input v-model="form.palabrasTexto" maxlength="1200" placeholder="precio, cotización, comprar, planes" class="w-full rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 flex items-center gap-1 text-xs font-semibold text-ink/60"><Sparkles class="size-3.5" /> Descripción para la IA</span>
                        <textarea v-model="form.descripcionIa" rows="2" maxlength="500" placeholder="Ej: El cliente quiere comprar, cotizar o pide información de planes o precios." class="w-full resize-none rounded-xl border-border bg-card text-sm text-ink focus:border-vino focus:ring-vino/30"></textarea>
                    </label>
                </section>

                <!-- Etapas -->
                <section>
                    <div class="mb-2 flex items-end justify-between">
                        <div>
                            <p class="font-semibold text-ink">Etapas</p>
                            <p class="text-xs text-ink/50">En orden. Las de tipo «Ganada», «Perdida» o «Terminada» cierran el caso.</p>
                        </div>
                        <button type="button" class="flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-vino hover:bg-vino-subtle" @click="agregarEtapa"><Plus class="size-4" /> Etapa</button>
                    </div>
                    <div class="space-y-2">
                        <div v-for="(et, i) in form.etapas" :key="et.id ?? `n${i}`" class="flex items-center gap-2 rounded-xl border border-border bg-surface/50 p-2">
                            <div class="flex flex-col">
                                <button type="button" class="text-ink/40 hover:text-ink disabled:opacity-20" :disabled="i === 0" title="Subir" @click="moverEtapa(i, -1)"><ArrowUp class="size-3.5" /></button>
                                <button type="button" class="text-ink/40 hover:text-ink disabled:opacity-20" :disabled="i === form.etapas.length - 1" title="Bajar" @click="moverEtapa(i, 1)"><ArrowDown class="size-3.5" /></button>
                            </div>
                            <select v-model="et.color" class="w-24 rounded-lg border-border bg-card py-1 text-xs text-ink focus:border-vino focus:ring-vino/30" title="Color">
                                <option v-for="c in colores" :key="c" :value="c">{{ c }}</option>
                            </select>
                            <span class="size-3 shrink-0 rounded-full" :class="color(et.color).dot"></span>
                            <input v-model="et.nombre" required maxlength="60" placeholder="Nombre de la etapa" class="min-w-0 flex-1 rounded-lg border-border bg-card py-1 text-sm text-ink focus:border-vino focus:ring-vino/30" />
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

                <!-- Campos propios -->
                <section>
                    <div class="mb-2 flex items-end justify-between">
                        <div>
                            <p class="font-semibold text-ink">Campos propios</p>
                            <p class="text-xs text-ink/50">Datos que quieres guardar en cada caso (presupuesto, producto, N.º de pedido…).</p>
                        </div>
                        <button type="button" class="flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-vino hover:bg-vino-subtle" @click="agregarCampo"><Plus class="size-4" /> Campo</button>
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

                <div class="flex justify-end gap-2 border-t border-border pt-4">
                    <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-ink/60 hover:bg-surface" @click="editando = null">Cancelar</button>
                    <button type="submit" :disabled="form.processing" class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino/90 disabled:opacity-50">Guardar embudo</button>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
