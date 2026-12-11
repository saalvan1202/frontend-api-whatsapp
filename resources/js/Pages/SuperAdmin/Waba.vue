<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertTriangle, Building2, CheckCircle2, Clock, Eye, FileText, KeyRound, Pencil, Phone, Plus, RefreshCw, Search, Trash2, X, XCircle,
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
    cuentas: { type: Array, default: () => [] },
    categorias: { type: Array, default: () => [] },
});

const silencioso = { silent: true };
const seleccion = ref(props.cuentas[0]?.id || null);
const cuenta = computed(() => props.cuentas.find((c) => c.id === seleccion.value));
const tab = ref('numeros');

// ── Credenciales ──
const modalCuenta = ref(false);
const editando = ref(null);
const formCuenta = useForm({ nombre: '', waba_id: '', token: '', version: 'v23.0' });

const abrirCuenta = (c = null) => {
    editando.value = c;
    formCuenta.clearErrors();
    Object.assign(formCuenta, c ? { nombre: c.nombre, waba_id: c.waba_id, token: '', version: c.version } : { nombre: '', waba_id: '', token: '', version: 'v23.0' });
    modalCuenta.value = true;
};

const guardarCuenta = () => {
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            modalCuenta.value = false;
            if (!editando.value) seleccion.value = props.cuentas[props.cuentas.length - 1]?.id ?? seleccion.value;
            cargar();
        },
    };
    editando.value
        ? formCuenta.patch(route('super.waba.update', editando.value.id), opciones)
        : formCuenta.post(route('super.waba.store'), opciones);
};

const eliminarCuenta = (c) => {
    if (confirm(`¿Quitar la cuenta "${c.nombre}" del panel? En Meta no se borra nada.`)) {
        router.delete(route('super.waba.destroy', c.id), {
            preserveScroll: true,
            onSuccess: () => { seleccion.value = props.cuentas[0]?.id || null; },
        });
    }
};

// ── Datos de Meta ──
const info = ref(null);
const numeros = ref([]);
const plantillas = ref([]);
const cargando = ref(false);
const cargandoPlantillas = ref(false);
const error = ref('');

const cargar = async () => {
    if (!cuenta.value) return;
    const id = cuenta.value.id;
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('super.waba.datos', id), silencioso);
        if (seleccion.value !== id) return;
        info.value = data.cuenta;
        numeros.value = data.numeros;
    } catch (e) {
        info.value = null;
        numeros.value = [];
        error.value = e.response?.data?.message || 'No se pudo consultar a Meta.';
    } finally {
        cargando.value = false;
    }
    cargarPlantillas();
};

const cargarPlantillas = async () => {
    if (!cuenta.value) return;
    const id = cuenta.value.id;
    cargandoPlantillas.value = true;
    try {
        const { data } = await axios.get(route('super.waba.plantillas', id), silencioso);
        if (seleccion.value === id) plantillas.value = data.plantillas;
    } catch (e) {
        plantillas.value = [];
        error.value ||= e.response?.data?.message || 'No se pudieron cargar las plantillas.';
    } finally {
        cargandoPlantillas.value = false;
    }
};

watch(seleccion, () => { info.value = null; numeros.value = []; plantillas.value = []; cargar(); });
onMounted(cargar);

// ── Números ──
const CALIDAD = {
    GREEN: ['Alta', 'bg-emerald-50 text-emerald-700'],
    YELLOW: ['Media', 'bg-amber-50 text-amber-700'],
    RED: ['Baja', 'bg-red-50 text-red-700'],
    UNKNOWN: ['Sin datos', 'bg-surface text-ink/60'],
};
const LIMITES = { TIER_50: '50 / día', TIER_250: '250 / día', TIER_1K: '1 000 / día', TIER_10K: '10 000 / día', TIER_100K: '100 000 / día', TIER_UNLIMITED: 'Sin límite' };
const calidad = (q) => CALIDAD[q] || CALIDAD.UNKNOWN;

const perfil = ref(null);
const cargandoPerfil = ref(false);
const verPerfil = async (n) => {
    perfil.value = { numero: n, datos: null };
    cargandoPerfil.value = true;
    try {
        const { data } = await axios.get(route('super.waba.perfil', [cuenta.value.id, n.id]), silencioso);
        perfil.value = { numero: n, datos: data.perfil };
    } catch (e) {
        perfil.value = { numero: n, datos: null, error: e.response?.data?.message || 'No se pudo cargar el perfil.' };
    } finally {
        cargandoPerfil.value = false;
    }
};

// ── Plantillas ──
const ESTADOS = {
    APPROVED: ['Aprobada', 'bg-emerald-50 text-emerald-700', CheckCircle2],
    PENDING: ['En revisión', 'bg-amber-50 text-amber-700', Clock],
    REJECTED: ['Rechazada', 'bg-red-50 text-red-700', XCircle],
    PAUSED: ['Pausada', 'bg-amber-50 text-amber-700', AlertTriangle],
    DISABLED: ['Desactivada', 'bg-surface text-ink/60', XCircle],
};
const estadoPlantilla = (s) => ESTADOS[s] || [s, 'bg-surface text-ink/60', FileText];
const CATEGORIAS = { MARKETING: 'Marketing', UTILITY: 'Utilidad', AUTHENTICATION: 'Autenticación' };

const filtroEstado = ref('');
const busqueda = ref('');
const plantillasFiltradas = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    return plantillas.value.filter((p) => (!filtroEstado.value || p.status === filtroEstado.value) && (!q || p.name.includes(q)));
});
const conteoEstados = computed(() => plantillas.value.reduce((acc, p) => ({ ...acc, [p.status]: (acc[p.status] || 0) + 1 }), {}));

const verPlantilla = ref(null);
const componente = (p, tipo) => p?.components?.find((c) => c.type === tipo);

const eliminarPlantilla = async (p) => {
    if (!confirm(`¿Eliminar la plantilla "${p.name}" (${p.language})? Meta no deja volver a usar ese nombre por 30 días.`)) return;
    try {
        await axios.delete(route('super.waba.plantillas.destroy', cuenta.value.id), { data: { nombre: p.name, id: p.id }, ...silencioso });
        plantillas.value = plantillas.value.filter((x) => x.id !== p.id);
    } catch (e) {
        alert(e.response?.data?.message || 'No se pudo eliminar la plantilla.');
    }
};

// Nueva plantilla
const modalPlantilla = ref(false);
const vacia = () => ({
    nombre: '', idioma: 'es', categoria: 'UTILITY', encabezado: '', ejemploEncabezado: '', cuerpo: '', ejemplosCuerpo: [], pie: '',
    botones: [], seguridad: true, expiracion: 10, textoCopiar: 'Copiar código',
});
const nueva = ref(vacia());
const errores = ref({});
const creando = ref(false);

const variablesCuerpo = computed(() => {
    const m = [...(nueva.value.cuerpo || '').matchAll(/\{\{(\d+)\}\}/g)].map((x) => Number(x[1]));
    return m.length ? Math.max(...m) : 0;
});
watch(variablesCuerpo, (n) => {
    const e = nueva.value.ejemplosCuerpo;
    nueva.value.ejemplosCuerpo = Array.from({ length: n }, (_, i) => e[i] || '');
});

const agregarVariable = () => { nueva.value.cuerpo = `${nueva.value.cuerpo}{{${variablesCuerpo.value + 1}}}`; };
const agregarBoton = () => { if (nueva.value.botones.length < 10) nueva.value.botones.push({ tipo: 'QUICK_REPLY', texto: '', valor: '' }); };

// Vista previa con los ejemplos en lugar de las variables.
const V1 = "{{1}}";
const etiquetaVariable = computed(() => `{{${variablesCuerpo.value + 1}}}`);
const vistaEncabezado = computed(() => nueva.value.encabezado.replace(V1, nueva.value.ejemploEncabezado || V1));
const vistaCuerpo = computed(() => (nueva.value.cuerpo || '').replace(/\{\{(\d+)\}\}/g, (_, n) => nueva.value.ejemplosCuerpo[n - 1] || `{{${n}}}`));

const abrirPlantilla = () => {
    nueva.value = vacia();
    errores.value = {};
    modalPlantilla.value = true;
};

const crearPlantilla = async () => {
    creando.value = true;
    errores.value = {};
    try {
        const { data } = await axios.post(route('super.waba.plantillas.store', cuenta.value.id), nueva.value, silencioso);
        modalPlantilla.value = false;
        alert(`Plantilla enviada a Meta. Estado: ${estadoPlantilla(data.resultado?.status)[0] || 'en revisión'}.`);
        cargarPlantillas();
    } catch (e) {
        errores.value = e.response?.data?.errors || {};
        if (!e.response?.data?.errors) errores.value = { general: e.response?.data?.message || 'Meta rechazó la plantilla.' };
    } finally {
        creando.value = false;
    }
};
const errorDe = (campo) => errores.value[campo]?.[0] || (typeof errores.value[campo] === 'string' ? errores.value[campo] : '');
</script>

<template>
    <Head title="WhatsApp Business" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Super admin · Meta" titulo="WhatsApp" acento="Business" descripcion="Cuentas de la API oficial: números, perfil y plantillas.">
                <PrimaryButton @click="abrirCuenta()"><Plus class="mr-1.5 size-4" /> Conectar cuenta</PrimaryButton>
            </Cabecera>
        </template>

        <div class="space-y-6">
            <AvisoFlash :claves="['error', 'token']" />

            <div v-if="!cuentas.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                <Building2 class="mx-auto size-10 text-ink/30" />
                <p class="mt-3 font-semibold text-ink">Conecta tu cuenta de WhatsApp Business</p>
                <p class="mx-auto mt-1 max-w-lg text-sm text-ink/60">
                    Necesitas el <b>ID de la cuenta de WhatsApp Business (WABA)</b> y un <b>token de acceso</b> de un usuario del sistema
                    con los permisos <code>whatsapp_business_management</code> y <code>whatsapp_business_messaging</code> (Meta Business → Configuración → Usuarios del sistema).
                </p>
                <PrimaryButton class="mt-4" @click="abrirCuenta()">Conectar cuenta</PrimaryButton>
            </div>

            <template v-else>
                <!-- Cuentas -->
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="c in cuentas"
                        :key="c.id"
                        type="button"
                        class="flex items-center gap-2 rounded-xl border px-3 py-2 text-left text-sm transition"
                        :class="seleccion === c.id ? 'border-vino bg-vino-subtle text-vino' : 'border-border bg-card text-ink/70 hover:bg-surface'"
                        @click="seleccion = c.id"
                    >
                        <Building2 class="size-4" />
                        <span>
                            <span class="block font-semibold">{{ c.nombre }}</span>
                            <span class="block text-[11px] tabular-nums opacity-70">WABA {{ c.waba_id }}</span>
                        </span>
                    </button>
                </div>

                <div v-if="cuenta" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <div class="flex flex-wrap items-start gap-4">
                        <div class="min-w-0 flex-1">
                            <p class="text-lg font-bold text-ink">{{ info?.name || cuenta.nombre }}</p>
                            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink/60">
                                <span>WABA <b class="tabular-nums text-ink/80">{{ cuenta.waba_id }}</b></span>
                                <span v-if="info?.currency">Moneda <b class="text-ink/80">{{ info.currency }}</b></span>
                                <span v-if="info?.account_review_status">Revisión <b class="text-ink/80">{{ info.account_review_status }}</b></span>
                                <span v-if="info?.message_template_namespace" class="truncate">Namespace <b class="text-ink/80">{{ info.message_template_namespace }}</b></span>
                                <span class="flex items-center gap-1"><KeyRound class="size-3" /> Token {{ cuenta.token }} · API {{ cuenta.version }}</span>
                            </div>
                        </div>
                        <div class="flex gap-1">
                            <button type="button" class="rounded-lg p-2 text-ink/60 hover:bg-surface hover:text-ink" title="Actualizar" @click="cargar">
                                <RefreshCw class="size-4" :class="{ 'animate-spin': cargando || cargandoPlantillas }" />
                            </button>
                            <button type="button" class="rounded-lg p-2 text-ink/60 hover:bg-surface hover:text-ink" title="Editar credenciales" @click="abrirCuenta(cuenta)"><Pencil class="size-4" /></button>
                            <button type="button" class="rounded-lg p-2 text-ink/60 hover:bg-red-50 hover:text-red-600" title="Quitar cuenta" @click="eliminarCuenta(cuenta)"><Trash2 class="size-4" /></button>
                        </div>
                    </div>

                    <div v-if="error" class="mt-4 flex items-center gap-2 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">
                        <AlertTriangle class="size-4 shrink-0" /> {{ error }}
                    </div>

                    <!-- Pestañas -->
                    <div class="mt-5 flex gap-1 border-b border-border">
                        <button
                            v-for="t in [['numeros', `Números (${numeros.length})`], ['plantillas', `Plantillas (${plantillas.length})`]]"
                            :key="t[0]"
                            type="button"
                            class="-mb-px border-b-2 px-4 py-2 text-sm font-semibold transition"
                            :class="tab === t[0] ? 'border-vino text-vino' : 'border-transparent text-ink/60 hover:text-ink'"
                            @click="tab = t[0]"
                        >{{ t[1] }}</button>
                    </div>

                    <!-- Números -->
                    <div v-if="tab === 'numeros'" class="pt-4">
                        <p v-if="cargando" class="py-8 text-center text-sm text-ink/50">Consultando a Meta…</p>
                        <p v-else-if="!numeros.length" class="py-8 text-center text-sm text-ink/50">No hay números vinculados a esta cuenta.</p>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full min-w-[720px] text-sm">
                                <thead class="bg-surface text-xs text-ink/60">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-semibold">Número</th>
                                        <th class="px-3 py-2 text-left font-semibold">Nombre visible</th>
                                        <th class="px-3 py-2 text-left font-semibold">Calidad</th>
                                        <th class="px-3 py-2 text-left font-semibold">Límite de mensajes</th>
                                        <th class="px-3 py-2 text-left font-semibold">Estado</th>
                                        <th class="px-3 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="n in numeros" :key="n.id" class="border-t border-border">
                                        <td class="px-3 py-2.5">
                                            <p class="flex items-center gap-1.5 font-semibold tabular-nums text-ink"><Phone class="size-3.5 text-ink/40" /> {{ n.display_phone_number }}</p>
                                            <p class="text-[11px] tabular-nums text-ink/40">ID {{ n.id }}</p>
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <p class="text-ink">{{ n.verified_name }}</p>
                                            <p v-if="n.name_status" class="text-[11px] text-ink/50">{{ n.name_status }}</p>
                                        </td>
                                        <td class="px-3 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="calidad(n.quality_rating)[1]">{{ calidad(n.quality_rating)[0] }}</span></td>
                                        <td class="px-3 py-2.5 text-ink/80">{{ LIMITES[n.messaging_limit_tier] || n.messaging_limit_tier || '—' }}</td>
                                        <td class="px-3 py-2.5 text-xs text-ink/70">
                                            {{ n.status || '—' }}
                                            <p class="text-[11px] text-ink/50">{{ n.platform_type }} · {{ n.code_verification_status }}</p>
                                        </td>
                                        <td class="px-3 py-2.5 text-right">
                                            <button type="button" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-vino hover:bg-vino-subtle" @click="verPerfil(n)">Ver perfil</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Plantillas -->
                    <div v-else class="space-y-3 pt-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative">
                                <Search class="absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-ink/40" />
                                <input v-model="busqueda" type="search" placeholder="Buscar plantilla" class="w-52 rounded-xl border-border bg-surface py-1.5 pl-8 text-sm text-ink focus:border-vino focus:ring-vino/30" />
                            </div>
                            <button
                                v-for="e in ['', 'APPROVED', 'PENDING', 'REJECTED']"
                                :key="e"
                                type="button"
                                class="rounded-full px-3 py-1 text-xs font-semibold transition"
                                :class="filtroEstado === e ? 'bg-vino text-white' : 'bg-surface text-ink/70 hover:bg-surface-2'"
                                @click="filtroEstado = e"
                            >{{ e ? `${estadoPlantilla(e)[0]} (${conteoEstados[e] || 0})` : 'Todas' }}</button>
                            <PrimaryButton class="ml-auto" @click="abrirPlantilla"><Plus class="mr-1.5 size-4" /> Nueva plantilla</PrimaryButton>
                        </div>

                        <p v-if="cargandoPlantillas && !plantillas.length" class="py-8 text-center text-sm text-ink/50">Cargando plantillas…</p>
                        <p v-else-if="!plantillasFiltradas.length" class="py-8 text-center text-sm text-ink/50">No hay plantillas{{ filtroEstado || busqueda ? ' con ese filtro' : '' }}.</p>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full min-w-[720px] text-sm">
                                <thead class="bg-surface text-xs text-ink/60">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-semibold">Nombre</th>
                                        <th class="px-3 py-2 text-left font-semibold">Categoría</th>
                                        <th class="px-3 py-2 text-left font-semibold">Idioma</th>
                                        <th class="px-3 py-2 text-left font-semibold">Estado</th>
                                        <th class="px-3 py-2 text-left font-semibold">Calidad</th>
                                        <th class="px-3 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="p in plantillasFiltradas" :key="p.id" class="border-t border-border">
                                        <td class="px-3 py-2.5">
                                            <p class="font-mono text-[13px] font-semibold text-ink">{{ p.name }}</p>
                                            <p class="max-w-xs truncate text-xs text-ink/50">{{ componente(p, 'BODY')?.text }}</p>
                                        </td>
                                        <td class="px-3 py-2.5 text-ink/80">{{ CATEGORIAS[p.category] || p.category }}</td>
                                        <td class="px-3 py-2.5 text-ink/80">{{ p.language }}</td>
                                        <td class="px-3 py-2.5">
                                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold" :class="estadoPlantilla(p.status)[1]">
                                                <component :is="estadoPlantilla(p.status)[2]" class="size-3.5" /> {{ estadoPlantilla(p.status)[0] }}
                                            </span>
                                            <p v-if="p.rejected_reason && p.rejected_reason !== 'NONE'" class="mt-0.5 text-[11px] text-red-600">{{ p.rejected_reason }}</p>
                                        </td>
                                        <td class="px-3 py-2.5 text-xs text-ink/70">{{ p.quality_score?.score ? calidad(p.quality_score.score)[0] : '—' }}</td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right">
                                            <button type="button" class="rounded-lg p-1.5 text-ink/60 hover:bg-surface hover:text-ink" title="Ver" @click="verPlantilla = p"><Eye class="size-4" /></button>
                                            <button type="button" class="rounded-lg p-1.5 text-ink/60 hover:bg-red-50 hover:text-red-600" title="Eliminar" @click="eliminarPlantilla(p)"><Trash2 class="size-4" /></button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Credenciales -->
        <Modal :show="modalCuenta" max-width="lg" @close="modalCuenta = false">
            <form class="space-y-4 p-6" @submit.prevent="guardarCuenta">
                <h3 class="text-lg text-ink font-medium">{{ editando ? 'Editar credenciales' : 'Conectar cuenta de WhatsApp Business' }}</h3>
                <p class="text-xs text-ink/60">Se verifican con Meta antes de guardar. El token se guarda cifrado y nunca se muestra completo.</p>
                <div>
                    <InputLabel for="w-nombre" value="Nombre (para identificarla aquí)" />
                    <TextInput id="w-nombre" v-model="formCuenta.nombre" class="mt-1 block w-full" required placeholder="Ej: Prime Code oficial" />
                    <InputError class="mt-1" :message="formCuenta.errors.nombre" />
                </div>
                <div class="grid gap-3 sm:grid-cols-[1fr_7rem]">
                    <div>
                        <InputLabel for="w-id" value="ID de la cuenta de WhatsApp Business" />
                        <TextInput id="w-id" v-model="formCuenta.waba_id" class="mt-1 block w-full tabular-nums" required inputmode="numeric" />
                        <InputError class="mt-1" :message="formCuenta.errors.waba_id" />
                    </div>
                    <div>
                        <InputLabel for="w-ver" value="Versión API" />
                        <TextInput id="w-ver" v-model="formCuenta.version" class="mt-1 block w-full" required />
                        <InputError class="mt-1" :message="formCuenta.errors.version" />
                    </div>
                </div>
                <div>
                    <InputLabel for="w-token" value="Token de acceso (usuario del sistema)" />
                    <TextInput id="w-token" v-model="formCuenta.token" type="password" class="mt-1 block w-full" autocomplete="off" :required="!editando" :placeholder="editando ? 'Vacío = mantener el actual' : 'EAAG…'" />
                    <InputError class="mt-1" :message="formCuenta.errors.token" />
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modalCuenta = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="formCuenta.processing">{{ formCuenta.processing ? 'Verificando con Meta…' : (editando ? 'Guardar' : 'Conectar') }}</PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- Perfil del número -->
        <Modal :show="!!perfil" max-width="md" @close="perfil = null">
            <div class="p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg text-ink font-medium">{{ perfil?.numero.verified_name }}</h3>
                        <p class="text-sm tabular-nums text-ink/60">{{ perfil?.numero.display_phone_number }}</p>
                    </div>
                    <button type="button" class="rounded-lg p-1 text-ink/50 hover:bg-surface" @click="perfil = null"><X class="size-5" /></button>
                </div>
                <p v-if="cargandoPerfil" class="py-6 text-center text-sm text-ink/50">Cargando perfil…</p>
                <p v-else-if="perfil?.error" class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ perfil.error }}</p>
                <div v-else-if="perfil?.datos" class="mt-4 space-y-3 text-sm">
                    <img v-if="perfil.datos.profile_picture_url" :src="perfil.datos.profile_picture_url" alt="" class="size-20 rounded-full object-cover" />
                    <p v-for="[k, t] in [['about', 'Info'], ['description', 'Descripción'], ['vertical', 'Categoría'], ['address', 'Dirección'], ['email', 'Correo']]" v-show="perfil.datos[k]" :key="k">
                        <span class="block text-xs font-semibold text-ink/50">{{ t }}</span>
                        <span class="text-ink">{{ perfil.datos[k] }}</span>
                    </p>
                    <p v-if="perfil.datos.websites?.length">
                        <span class="block text-xs font-semibold text-ink/50">Sitios web</span>
                        <a v-for="w in perfil.datos.websites" :key="w" :href="w" target="_blank" rel="noopener" class="block text-vino hover:underline">{{ w }}</a>
                    </p>
                </div>
            </div>
        </Modal>

        <!-- Ver plantilla -->
        <Modal :show="!!verPlantilla" max-width="md" @close="verPlantilla = null">
            <div class="p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-mono text-lg text-ink">{{ verPlantilla?.name }}</h3>
                        <p class="text-xs text-ink/60">{{ CATEGORIAS[verPlantilla?.category] }} · {{ verPlantilla?.language }} · {{ estadoPlantilla(verPlantilla?.status)[0] }}</p>
                    </div>
                    <button type="button" class="rounded-lg p-1 text-ink/50 hover:bg-surface" @click="verPlantilla = null"><X class="size-5" /></button>
                </div>
                <!-- Vista tipo WhatsApp -->
                <div class="mt-4 rounded-2xl bg-[#efeae2] p-4 dark:bg-[#0b141a]">
                    <div class="max-w-[85%] rounded-xl rounded-tl-none bg-white p-3 text-sm text-[#111b21] shadow-sm dark:bg-[#202c33] dark:text-[#e9edef]">
                        <p v-if="componente(verPlantilla, 'HEADER')?.text" class="mb-1 font-bold">{{ componente(verPlantilla, 'HEADER').text }}</p>
                        <p v-else-if="componente(verPlantilla, 'HEADER')" class="mb-1 text-xs italic opacity-60">[{{ componente(verPlantilla, 'HEADER').format }}]</p>
                        <p class="whitespace-pre-wrap">{{ componente(verPlantilla, 'BODY')?.text }}</p>
                        <p v-if="componente(verPlantilla, 'FOOTER')?.text" class="mt-1 text-xs opacity-60">{{ componente(verPlantilla, 'FOOTER').text }}</p>
                    </div>
                    <div v-if="componente(verPlantilla, 'BUTTONS')" class="mt-1 max-w-[85%] space-y-1">
                        <p v-for="(b, i) in componente(verPlantilla, 'BUTTONS').buttons" :key="i" class="rounded-xl bg-white py-2 text-center text-sm font-semibold text-sky-600 shadow-sm dark:bg-[#202c33]">{{ b.text }}</p>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Nueva plantilla -->
        <Modal :show="modalPlantilla" max-width="2xl" @close="modalPlantilla = false">
            <form class="grid gap-6 p-6 md:grid-cols-[1fr_15rem]" @submit.prevent="crearPlantilla">
                <div class="space-y-4">
                    <h3 class="text-lg text-ink font-medium">Nueva plantilla</h3>
                    <p v-if="errores.general" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ errores.general }}</p>

                    <div class="grid gap-3 sm:grid-cols-[1fr_6rem]">
                        <div>
                            <InputLabel for="t-nombre" value="Nombre" />
                            <TextInput id="t-nombre" v-model="nueva.nombre" class="mt-1 block w-full font-mono" required placeholder="recordatorio_cita" @input="nueva.nombre = nueva.nombre.toLowerCase().replace(/[^a-z0-9_]/g, '_')" />
                            <InputError class="mt-1" :message="errorDe('nombre')" />
                        </div>
                        <div>
                            <InputLabel for="t-idioma" value="Idioma" />
                            <TextInput id="t-idioma" v-model="nueva.idioma" class="mt-1 block w-full" required placeholder="es" />
                            <InputError class="mt-1" :message="errorDe('idioma')" />
                        </div>
                    </div>

                    <div class="flex gap-2">
                        <button
                            v-for="c in categorias"
                            :key="c"
                            type="button"
                            class="flex-1 rounded-xl border px-2 py-2 text-xs font-semibold transition"
                            :class="nueva.categoria === c ? 'border-vino bg-vino-subtle text-vino' : 'border-border text-ink/70 hover:bg-surface'"
                            @click="nueva.categoria = c"
                        >{{ CATEGORIAS[c] }}</button>
                    </div>

                    <!-- Autenticación: formato fijo de Meta -->
                    <template v-if="nueva.categoria === 'AUTHENTICATION'">
                        <p class="rounded-xl bg-sky-50 p-3 text-xs text-sky-900">Meta pone el texto ("<i>{código}</i> es tu código de verificación"). Tú eliges el aviso de seguridad, el vencimiento y el botón para copiar.</p>
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input v-model="nueva.seguridad" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" />
                            Agregar "Por tu seguridad, no lo compartas"
                        </label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <InputLabel for="t-exp" value="Vence en (minutos)" />
                                <TextInput id="t-exp" v-model="nueva.expiracion" type="number" min="1" max="90" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel for="t-copiar" value="Texto del botón" />
                                <TextInput id="t-copiar" v-model="nueva.textoCopiar" class="mt-1 block w-full" maxlength="25" />
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div>
                            <InputLabel for="t-head" value="Encabezado (opcional)" />
                            <TextInput id="t-head" v-model="nueva.encabezado" class="mt-1 block w-full" maxlength="60" placeholder="Ej: Recordatorio de tu cita" />
                            <TextInput v-if="nueva.encabezado.includes('{{1}}')" v-model="nueva.ejemploEncabezado" class="mt-2 block w-full" placeholder="Ejemplo para {{1}}" />
                            <InputError class="mt-1" :message="errorDe('ejemploEncabezado')" />
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <InputLabel for="t-body" value="Cuerpo" />
                                <button type="button" class="text-xs font-semibold text-vino hover:underline" @click="agregarVariable">+ Variable {{ etiquetaVariable }}</button>
                            </div>
                            <textarea id="t-body" v-model="nueva.cuerpo" rows="4" maxlength="1024" required class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" placeholder="Hola {{1}}, te recordamos tu cita el {{2}}."></textarea>
                            <InputError class="mt-1" :message="errorDe('cuerpo')" />
                            <div v-if="variablesCuerpo" class="mt-2 grid gap-2 sm:grid-cols-2">
                                <TextInput v-for="(_, i) in nueva.ejemplosCuerpo" :key="i" v-model="nueva.ejemplosCuerpo[i]" class="block w-full text-sm" :placeholder="`Ejemplo para {{${i + 1}}}`" />
                            </div>
                            <InputError class="mt-1" :message="errorDe('ejemplosCuerpo')" />
                        </div>
                        <div>
                            <InputLabel for="t-pie" value="Pie (opcional)" />
                            <TextInput id="t-pie" v-model="nueva.pie" class="mt-1 block w-full" maxlength="60" />
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <InputLabel value="Botones (opcional)" />
                                <button type="button" class="text-xs font-semibold text-vino hover:underline" @click="agregarBoton">+ Botón</button>
                            </div>
                            <div v-for="(b, i) in nueva.botones" :key="i" class="mt-2 flex gap-2">
                                <select v-model="b.tipo" class="rounded-xl border-border bg-surface text-xs text-ink focus:border-vino focus:ring-vino/30">
                                    <option value="QUICK_REPLY">Respuesta</option>
                                    <option value="URL">Enlace</option>
                                    <option value="PHONE_NUMBER">Llamar</option>
                                </select>
                                <TextInput v-model="b.texto" class="w-32 text-sm" maxlength="25" placeholder="Texto" required />
                                <TextInput v-if="b.tipo !== 'QUICK_REPLY'" v-model="b.valor" class="flex-1 text-sm" :placeholder="b.tipo === 'URL' ? 'https://…' : '+51999999999'" required />
                                <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-red-50 hover:text-red-600" @click="nueva.botones.splice(i, 1)"><X class="size-4" /></button>
                            </div>
                        </div>
                    </template>

                    <div class="flex justify-end gap-2 pt-2">
                        <SecondaryButton type="button" @click="modalPlantilla = false">Cancelar</SecondaryButton>
                        <PrimaryButton :disabled="creando">{{ creando ? 'Enviando a Meta…' : 'Enviar a revisión' }}</PrimaryButton>
                    </div>
                </div>

                <!-- Vista previa -->
                <div>
                    <p class="mb-2 text-xs font-semibold text-ink/50">Vista previa</p>
                    <div class="rounded-2xl bg-[#efeae2] p-3 dark:bg-[#0b141a]">
                        <div class="rounded-xl rounded-tl-none bg-white p-3 text-sm text-[#111b21] shadow-sm dark:bg-[#202c33] dark:text-[#e9edef]">
                            <template v-if="nueva.categoria === 'AUTHENTICATION'">
                                <p><b>123456</b> es tu código de verificación.<template v-if="nueva.seguridad"> Por tu seguridad, no lo compartas.</template></p>
                                <p v-if="nueva.expiracion" class="mt-1 text-xs opacity-60">Este código vence en {{ nueva.expiracion }} minutos.</p>
                            </template>
                            <template v-else>
                                <p v-if="nueva.encabezado" class="mb-1 font-bold">{{ vistaEncabezado }}</p>
                                <p class="whitespace-pre-wrap">{{ vistaCuerpo || 'Escribe el cuerpo…' }}</p>
                                <p v-if="nueva.pie" class="mt-1 text-xs opacity-60">{{ nueva.pie }}</p>
                            </template>
                        </div>
                        <div class="mt-1 space-y-1">
                            <p v-if="nueva.categoria === 'AUTHENTICATION'" class="rounded-xl bg-white py-2 text-center text-sm font-semibold text-sky-600 shadow-sm dark:bg-[#202c33]">{{ nueva.textoCopiar || 'Copiar código' }}</p>
                            <p v-for="(b, i) in nueva.categoria === 'AUTHENTICATION' ? [] : nueva.botones" :key="i" class="rounded-xl bg-white py-2 text-center text-sm font-semibold text-sky-600 shadow-sm dark:bg-[#202c33]">{{ b.texto || 'Botón' }}</p>
                        </div>
                    </div>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
