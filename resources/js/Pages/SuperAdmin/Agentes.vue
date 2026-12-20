<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Bot, Building2, CheckCircle2, ChevronDown, ChevronLeft, ChevronRight, ChevronUp, FileText, MessageSquare, Pause, Pencil, Play,
    Plus, Search, Smartphone, Trash2, X,
} from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    vista: { type: String, default: 'plantillas' },
    plantillas: { type: Array, default: () => [] },
    empresas: { type: Array, default: () => [] },
    paginacion: { type: Object, default: () => ({}) },
    filtros: { type: Object, default: () => ({}) },
    resumen: { type: Object, default: () => ({}) },
    cuentas: { type: Array, default: () => [] },
    asignadosPorCuenta: { type: Object, default: () => ({}) },
    capacidades: { type: Array, default: () => [] },
});

const nf = new Intl.NumberFormat('es-PE');
const fecha = (f) => (f ? new Date(f).toLocaleString('es-PE', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—');
const campoClase = 'w-full rounded-lg border-input bg-card text-sm text-foreground shadow-sm placeholder:text-muted-foreground focus:border-primary focus:ring-primary';

const irA = (vista, extra = {}) => router.get(route('super.agentes'), { vista, ...extra }, { preserveState: true, preserveScroll: true, replace: true });

// ── Búsqueda de empresas ──
const q = ref(props.filtros.q || '');
let espera = null;
watch(q, (v) => {
    clearTimeout(espera);
    espera = setTimeout(() => irA('empresas', v ? { q: v } : {}), 350);
});

// ── Plantilla (crear / editar) ──
const modalPlantilla = ref(false);
const editando = ref(null);
const form = useForm({ nombre: '', descripcion: '', instrucciones: '', campos: [], capacidades: [], activo: true });

const SUGERIDOS = [
    { etiqueta: 'Horario de atención', tipo: 'texto', ayuda: 'Ej: Lunes a sábado de 6:00 a 22:00', requerido: true },
    { etiqueta: 'Dirección', tipo: 'texto', ayuda: 'Dirección y referencia', requerido: false },
    { etiqueta: 'Precios y planes', tipo: 'largo', ayuda: 'Cada plan con su precio', requerido: true },
    { etiqueta: 'Servicios', tipo: 'largo', ayuda: 'Qué ofrece el negocio', requerido: false },
    { etiqueta: 'Métodos de pago', tipo: 'texto', ayuda: 'Ej: Yape, Plin, tarjeta, efectivo', requerido: false },
    { etiqueta: 'Preguntas frecuentes', tipo: 'largo', ayuda: 'Pregunta y respuesta', requerido: false },
];

const abrirPlantilla = (p = null) => {
    editando.value = p;
    form.clearErrors();
    form.nombre = p?.nombre || '';
    form.descripcion = p?.descripcion || '';
    form.instrucciones = p?.instrucciones || '';
    form.campos = (p?.campos || []).map((c) => ({ ...c }));
    form.activo = p ? p.activo : true;
    form.capacidades = [...(p?.capacidades || [])];
    modalPlantilla.value = true;
};

const agregarCampo = (base = null) => {
    form.campos.push(base ? { clave: '', ...base } : { clave: '', etiqueta: '', tipo: 'texto', ayuda: '', requerido: false });
};
const sugeridosLibres = computed(() => SUGERIDOS.filter((s) => !form.campos.some((c) => c.etiqueta.trim().toLowerCase() === s.etiqueta.toLowerCase())));

const moverCampo = (i, d) => {
    const j = i + d;
    if (j < 0 || j >= form.campos.length) return;
    const [c] = form.campos.splice(i, 1);
    form.campos.splice(j, 0, c);
};

const guardarPlantilla = () => {
    const opciones = { preserveScroll: true, onSuccess: () => { modalPlantilla.value = false; } };
    editando.value
        ? form.patch(route('super.agentes.update', editando.value.id), opciones)
        : form.post(route('super.agentes.store'), opciones);
};

const eliminarPlantilla = (p) => {
    const aviso = p.empresas
        ? `«${p.nombre}» lo tienen ${p.empresas} empresa(s). Se les quitará junto con su personalización y documentos. ¿Eliminar?`
        : `¿Eliminar «${p.nombre}»?`;
    if (confirm(aviso)) router.delete(route('super.agentes.destroy', p.id), { preserveScroll: true });
};

// ── Asignar ──
const modalAsignar = ref(false);
const asignar = useForm({ id_agente: '', id_cuenta: '' });
const filtroCuenta = ref('');
const fijo = ref(null); // 'agente' | 'cuenta': qué viene elegido desde la tarjeta

const abrirAsignar = ({ agente = null, cuenta = null } = {}) => {
    asignar.clearErrors();
    asignar.id_agente = agente?.id || '';
    asignar.id_cuenta = cuenta?.id || '';
    fijo.value = agente ? 'agente' : cuenta ? 'cuenta' : null;
    filtroCuenta.value = '';
    modalAsignar.value = true;
};

const yaAsignado = (cuentaId, agenteId) => (props.asignadosPorCuenta[cuentaId] || []).includes(agenteId);

const cuentasFiltradas = computed(() => {
    const t = filtroCuenta.value.trim().toLowerCase();
    return props.cuentas.filter((c) => !t || c.nombre.toLowerCase().includes(t) || (c.email || '').toLowerCase().includes(t)).slice(0, 60);
});
const plantillasDisponibles = computed(() => props.plantillas.filter((p) => !asignar.id_cuenta || !yaAsignado(asignar.id_cuenta, p.id)));
const cuentaElegida = computed(() => props.cuentas.find((c) => c.id === asignar.id_cuenta));
const plantillaElegida = computed(() => props.plantillas.find((p) => p.id === asignar.id_agente));

const confirmarAsignar = () => {
    asignar.post(route('super.agentes.asignar'), { preserveScroll: true, onSuccess: () => { modalAsignar.value = false; } });
};

// ── Agente de una empresa ──
const habilitar = (a, valor) => router.patch(route('super.agentes.habilitar', a.id), { habilitado: valor }, { preserveScroll: true });
const quitar = (a, empresa) => {
    if (confirm(`¿Quitar «${a.nombre}» a ${empresa.nombre}? Se borra su personalización y sus documentos.`)) {
        router.delete(route('super.agentes.quitar', a.id), { preserveScroll: true });
    }
};

const estadoAgente = (a) => {
    if (!a.habilitado) return ['Pausado por ti', 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-200'];
    if (a.funcionando) return ['Respondiendo', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-200'];
    if (a.faltantes.length || !a.numeros) return ['Por configurar', 'bg-surface text-ink/60'];
    return ['Apagado por la empresa', 'bg-surface text-ink/60'];
};
</script>

<template>
    <Head title="Agentes de IA" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Super admin" titulo="Agentes" acento="de IA" descripcion="Crea agentes con sus instrucciones base y asígnalos a las empresas. Cada empresa los personaliza con sus datos; esa personalización es solo suya.">
                <div class="flex rounded-full bg-card p-1 shadow-soft">
                    <button
                        v-for="t in [['plantillas', 'Agentes', Bot], ['empresas', 'Por empresa', Building2]]"
                        :key="t[0]"
                        type="button"
                        class="flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium transition"
                        :class="vista === t[0] ? 'bg-vino text-vino-fg' : 'text-ink/60 hover:text-ink'"
                        @click="irA(t[0])"
                    ><component :is="t[2]" class="size-4" /> {{ t[1] }}</button>
                </div>
                <PrimaryButton @click="abrirPlantilla()"><Plus class="mr-1.5 size-4" /> Nuevo agente</PrimaryButton>
            </Cabecera>
        </template>

        <div class="space-y-6">
            <AvisoFlash />

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div v-for="t in [
                    ['Agentes creados', resumen.plantillas, Bot],
                    ['Asignados a empresas', resumen.asignados, Building2],
                    ['Respondiendo ahora', resumen.funcionando, CheckCircle2],
                    ['Respuestas enviadas', resumen.respuestas, MessageSquare],
                ]" :key="t[0]" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <p class="flex items-center gap-2 text-sm text-ink/60"><component :is="t[2]" class="size-4" /> {{ t[0] }}</p>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ nf.format(t[1] || 0) }}</p>
                </div>
            </div>

            <!-- ═════ Agentes (plantillas) ═════ -->
            <template v-if="vista === 'plantillas'">
                <div v-if="!plantillas.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                    <Bot class="mx-auto size-10 text-ink/30" />
                    <p class="mt-3 font-semibold text-ink">Aún no hay agentes</p>
                    <p class="mt-1 text-sm text-ink/60">Crea por ejemplo «Bot atención gym» con sus instrucciones base y los datos que cada gimnasio debe llenar.</p>
                    <PrimaryButton class="mt-4" @click="abrirPlantilla()">Crear el primer agente</PrimaryButton>
                </div>

                <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div v-for="p in plantillas" :key="p.id" class="flex flex-col rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <div class="flex items-start gap-3">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-vino-subtle text-vino"><Bot class="size-5" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-lg font-medium text-ink">{{ p.nombre }}</p>
                                <p v-if="p.descripcion" class="line-clamp-2 text-sm text-ink/60">{{ p.descripcion }}</p>
                            </div>
                            <span v-if="!p.activo" class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700 dark:bg-amber-500/15 dark:text-amber-200">Inactivo</span>
                        </div>

                        <div class="mt-4 flex flex-1 flex-wrap content-start gap-1.5">
                            <span v-for="c in p.campos" :key="c.clave" class="rounded-full bg-surface px-2.5 py-0.5 text-xs text-ink/70">
                                {{ c.etiqueta }}<span v-if="c.requerido" class="text-vino">*</span>
                            </span>
                            <span v-if="!p.campos.length" class="text-xs text-ink/50">Sin campos para la empresa</span>
                            <span
                                v-for="c in p.capacidades"
                                :key="c"
                                class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs text-vino"
                            >{{ capacidades.find((x) => x.clave === c)?.nombre || c }}</span>
                        </div>

                        <div class="mt-4 flex items-center justify-between gap-2 border-t border-border pt-3">
                            <button type="button" class="flex items-center gap-1.5 text-sm text-ink/60 hover:text-vino" @click="irA('empresas')">
                                <Building2 class="size-4" /> {{ p.empresas }} {{ p.empresas === 1 ? 'empresa' : 'empresas' }}
                            </button>
                            <div class="flex gap-1">
                                <button type="button" class="rounded-lg p-1.5 text-ink/60 hover:bg-surface hover:text-ink" title="Editar" @click="abrirPlantilla(p)"><Pencil class="size-4" /></button>
                                <button type="button" class="rounded-lg p-1.5 text-ink/60 hover:bg-red-50 hover:text-red-600" title="Eliminar" @click="eliminarPlantilla(p)"><Trash2 class="size-4" /></button>
                                <button type="button" class="ml-1 flex items-center gap-1 rounded-full bg-vino px-3 py-1 text-sm text-vino-fg hover:opacity-90" @click="abrirAsignar({ agente: p })">
                                    <Plus class="size-3.5" /> Asignar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- ═════ Por empresa ═════ -->
            <template v-else>
                <div class="relative max-w-md">
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink/40" />
                    <TextInput v-model="q" class="block w-full pl-9 text-sm" placeholder="Buscar empresa por nombre o correo" />
                </div>

                <div v-if="!empresas.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center text-sm text-ink/60">
                    No hay empresas{{ filtros.q ? ' con esa búsqueda' : '' }}.
                </div>

                <div v-else class="space-y-3">
                    <div v-for="e in empresas" :key="e.id" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="flex items-center gap-2 truncate font-medium text-ink">
                                    {{ e.nombre }}
                                    <span v-if="!e.activa" class="rounded-full bg-surface px-2 py-0.5 text-xs text-ink/50">Desactivada</span>
                                </p>
                                <p class="truncate text-xs text-ink/50">{{ e.email }}</p>
                            </div>
                            <button type="button" class="flex items-center gap-1 rounded-full border border-border px-3 py-1 text-sm text-ink/70 hover:border-vino hover:text-vino" @click="abrirAsignar({ cuenta: e })">
                                <Plus class="size-3.5" /> Asignar agente
                            </button>
                        </div>

                        <p v-if="!e.agentes.length" class="mt-3 text-sm text-ink/45">Sin agentes asignados.</p>
                        <div v-else class="mt-4 grid gap-2 lg:grid-cols-2">
                            <div v-for="a in e.agentes" :key="a.id" class="flex items-start gap-3 rounded-xl border border-border p-3">
                                <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-vino-subtle text-vino"><Bot class="size-4" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-2 text-sm">
                                        <span class="font-medium text-ink">{{ a.nombre }}</span>
                                        <span v-if="a.nombre !== a.plantilla" class="text-xs text-ink/45">({{ a.plantilla }})</span>
                                        <span class="rounded-full px-2 py-0.5 text-[11px]" :class="estadoAgente(a)[1]">{{ estadoAgente(a)[0] }}</span>
                                    </p>
                                    <p class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-ink/55">
                                        <span class="flex items-center gap-1"><Smartphone class="size-3.5" /> {{ a.numeros }} {{ a.numeros === 1 ? 'número' : 'números' }}</span>
                                        <span class="flex items-center gap-1"><FileText class="size-3.5" /> {{ a.documentos }} docs</span>
                                        <span class="flex items-center gap-1"><MessageSquare class="size-3.5" /> {{ nf.format(a.respuestas) }} respuestas</span>
                                        <span v-if="a.ultimaRespuesta">última {{ fecha(a.ultimaRespuesta) }}</span>
                                    </p>
                                    <p v-if="a.faltantes.length" class="mt-1 text-xs text-amber-700 dark:text-amber-300">Falta: {{ a.faltantes.join(', ') }}</p>
                                </div>
                                <div class="flex shrink-0 gap-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-ink/60 hover:bg-surface hover:text-ink"
                                        :title="a.habilitado ? 'Pausar (la empresa no podrá usarlo)' : 'Volver a habilitar'"
                                        @click="habilitar(a, !a.habilitado)"
                                    ><Pause v-if="a.habilitado" class="size-4" /><Play v-else class="size-4" /></button>
                                    <button type="button" class="rounded-lg p-1.5 text-ink/60 hover:bg-red-50 hover:text-red-600" title="Quitar a la empresa" @click="quitar(a, e)"><Trash2 class="size-4" /></button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="paginacion.ultima > 1" class="flex items-center justify-center gap-3 pt-2 text-sm text-ink/60">
                        <button type="button" class="rounded-full p-1.5 hover:bg-card disabled:opacity-30" :disabled="paginacion.actual <= 1" @click="irA('empresas', { q: filtros.q || undefined, page: paginacion.actual - 1 })"><ChevronLeft class="size-4" /></button>
                        Página {{ paginacion.actual }} de {{ paginacion.ultima }}
                        <button type="button" class="rounded-full p-1.5 hover:bg-card disabled:opacity-30" :disabled="paginacion.actual >= paginacion.ultima" @click="irA('empresas', { q: filtros.q || undefined, page: paginacion.actual + 1 })"><ChevronRight class="size-4" /></button>
                    </div>
                </div>
            </template>
        </div>

        <!-- ═════ Modal: agente (plantilla) ═════ -->
        <Modal :show="modalPlantilla" max-width="3xl" @close="modalPlantilla = false">
            <form class="max-h-[88vh] space-y-5 overflow-y-auto p-6" @submit.prevent="guardarPlantilla">
                <div>
                    <h3 class="text-lg font-medium text-ink">{{ editando ? 'Editar agente' : 'Nuevo agente' }}</h3>
                    <p class="text-sm text-ink/60">Las instrucciones base son tuyas: la empresa no las ve. Ella llena los campos, elige el tono y sube sus documentos.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="nombre" value="Nombre" />
                        <TextInput id="nombre" v-model="form.nombre" class="mt-1 block w-full" required placeholder="Ej: Bot atención gym" />
                        <InputError class="mt-1" :message="form.errors.nombre" />
                    </div>
                    <div>
                        <InputLabel for="descripcion" value="Descripción (la ve la empresa)" />
                        <TextInput id="descripcion" v-model="form.descripcion" class="mt-1 block w-full" placeholder="Ej: Responde dudas de planes, horarios y clases" />
                        <InputError class="mt-1" :message="form.errors.descripcion" />
                    </div>
                </div>

                <div>
                    <InputLabel for="instrucciones" value="Instrucciones base" />
                    <textarea
                        id="instrucciones"
                        v-model="form.instrucciones"
                        rows="9"
                        :class="campoClase"
                        class="mt-1 font-mono text-[13px] leading-relaxed"
                        required
                        placeholder="Ej: Atiendes a personas interesadas en el gimnasio. Tu objetivo es resolver sus dudas sobre planes, horarios y clases, y animarlas a visitar el local para una clase de prueba. Pregunta su objetivo (bajar de peso, ganar masa…) para recomendar un plan…"
                    ></textarea>
                    <p class="mt-1 text-xs text-ink/50">Ya se agregan solas las reglas de seguridad, el formato de WhatsApp, el tono que elija la empresa, sus datos y sus documentos.</p>
                    <InputError class="mt-1" :message="form.errors.instrucciones" />
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <InputLabel value="Campos que llena la empresa" />
                        <button type="button" class="flex items-center gap-1 text-sm text-vino hover:underline" @click="agregarCampo()"><Plus class="size-3.5" /> Agregar campo</button>
                    </div>
                    <div v-if="sugeridosLibres.length" class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-ink/55">
                        Sugeridos:
                        <button v-for="s in sugeridosLibres" :key="s.etiqueta" type="button" class="rounded-full border border-border px-2.5 py-0.5 text-ink/70 hover:border-vino hover:text-vino" @click="agregarCampo(s)">+ {{ s.etiqueta }}</button>
                    </div>
                    <p class="mt-1 text-xs text-ink/50">El nombre del negocio se pide siempre; no hace falta agregarlo.</p>

                    <div class="mt-3 space-y-2">
                        <div v-for="(c, i) in form.campos" :key="i" class="flex items-start gap-2 rounded-xl border border-border p-3">
                            <div class="flex flex-col text-ink/35">
                                <button type="button" class="rounded p-0.5 hover:text-ink disabled:opacity-30" title="Subir" :disabled="i === 0" @click="moverCampo(i, -1)"><ChevronUp class="size-4" /></button>
                                <button type="button" class="rounded p-0.5 hover:text-ink disabled:opacity-30" title="Bajar" :disabled="i === form.campos.length - 1" @click="moverCampo(i, 1)"><ChevronDown class="size-4" /></button>
                            </div>
                            <div class="grid flex-1 gap-2 sm:grid-cols-[1fr_9rem]">
                                <TextInput v-model="c.etiqueta" class="block w-full text-sm" placeholder="Nombre del campo (ej: Horario de atención)" />
                                <select v-model="c.tipo" :class="campoClase">
                                    <option value="texto">Texto corto</option>
                                    <option value="largo">Texto largo</option>
                                </select>
                                <TextInput v-model="c.ayuda" class="block w-full text-sm sm:col-span-2" placeholder="Ayuda o ejemplo para la empresa (opcional)" />
                                <label class="flex items-center gap-2 text-sm text-ink/70">
                                    <input v-model="c.requerido" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" /> Obligatorio para activar
                                </label>
                                <InputError :message="form.errors[`campos.${i}.etiqueta`]" />
                            </div>
                            <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-red-50 hover:text-red-600" title="Quitar" @click="form.campos.splice(i, 1)"><X class="size-4" /></button>
                        </div>
                        <p v-if="!form.campos.length" class="rounded-xl border border-dashed border-border p-4 text-center text-sm text-ink/50">Sin campos: la empresa solo pondrá el nombre del negocio, sus indicaciones y documentos.</p>
                    </div>
                </div>

                <div>
                    <InputLabel value="Funciones extra" />
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="c in capacidades"
                            :key="c.clave"
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition"
                            :class="form.capacidades.includes(c.clave) ? 'border-vino/50 bg-vino-subtle/60' : 'border-border hover:bg-surface'"
                        >
                            <input v-model="form.capacidades" type="checkbox" :value="c.clave" class="mt-0.5 rounded border-border text-vino focus:ring-vino/30" />
                            <span>
                                <span class="block text-sm font-medium text-ink">{{ c.nombre }}</span>
                                <span class="block text-xs text-ink/60">{{ c.descripcion }}</span>
                            </span>
                        </label>
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-ink/80">
                    <input v-model="form.activo" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" />
                    Activo (si lo desactivas, deja de responder en todas las empresas)
                </label>

                <div class="flex justify-end gap-2 border-t border-border pt-4">
                    <SecondaryButton type="button" @click="modalPlantilla = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">{{ editando ? 'Guardar' : 'Crear agente' }}</PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- ═════ Modal: asignar ═════ -->
        <Modal :show="modalAsignar" max-width="lg" @close="modalAsignar = false">
            <form class="space-y-4 p-6" @submit.prevent="confirmarAsignar">
                <div>
                    <h3 class="text-lg font-medium text-ink">Asignar agente</h3>
                    <p class="text-sm text-ink/60">La empresa recibe su propia copia, apagada, para personalizarla y activarla.</p>
                </div>

                <div>
                    <InputLabel value="Agente" />
                    <p v-if="fijo === 'agente'" class="mt-1 rounded-lg bg-surface px-3 py-2 text-sm text-ink">{{ plantillaElegida?.nombre }}</p>
                    <select v-else v-model="asignar.id_agente" :class="campoClase" class="mt-1" required>
                        <option value="" disabled>Elige un agente</option>
                        <option v-for="p in plantillasDisponibles" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                    </select>
                    <p v-if="fijo !== 'agente' && !plantillasDisponibles.length" class="mt-1 text-xs text-ink/50">Esta empresa ya tiene todos los agentes.</p>
                    <InputError class="mt-1" :message="asignar.errors.id_agente" />
                </div>

                <div>
                    <InputLabel value="Empresa" />
                    <p v-if="fijo === 'cuenta'" class="mt-1 rounded-lg bg-surface px-3 py-2 text-sm text-ink">{{ cuentaElegida?.nombre }}</p>
                    <template v-else>
                        <TextInput v-model="filtroCuenta" class="mt-1 block w-full text-sm" placeholder="Buscar empresa" />
                        <div class="mt-2 max-h-56 space-y-1 overflow-y-auto rounded-xl border border-border p-1">
                            <button
                                v-for="c in cuentasFiltradas"
                                :key="c.id"
                                type="button"
                                class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm disabled:cursor-not-allowed disabled:opacity-45"
                                :class="asignar.id_cuenta === c.id ? 'bg-vino-subtle text-vino' : 'hover:bg-surface text-ink'"
                                :disabled="asignar.id_agente && yaAsignado(c.id, asignar.id_agente)"
                                @click="asignar.id_cuenta = c.id"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate">{{ c.nombre }}</span>
                                    <span class="block truncate text-xs text-ink/50">{{ c.email }}</span>
                                </span>
                                <span v-if="asignar.id_agente && yaAsignado(c.id, asignar.id_agente)" class="shrink-0 text-xs">Ya lo tiene</span>
                            </button>
                            <p v-if="!cuentasFiltradas.length" class="p-3 text-center text-sm text-ink/50">Sin resultados.</p>
                        </div>
                    </template>
                    <InputError class="mt-1" :message="asignar.errors.id_cuenta || asignar.errors.error" />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modalAsignar = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="asignar.processing || !asignar.id_agente || !asignar.id_cuenta">Asignar</PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
