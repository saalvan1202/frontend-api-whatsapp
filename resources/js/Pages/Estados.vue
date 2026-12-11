<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Type, Image as ImageIcon, Video, Mic, Upload, Link2, Users, ListChecks, Send, Loader2,
    CheckCircle2, AlertTriangle, X, RotateCcw, Smartphone, Clock, History, Palette, Info,
} from 'lucide-vue-next';

const props = defineProps({
    devices: { type: Array, default: () => [] },
    historial: { type: Array, default: () => [] },
    apiOnline: { type: Boolean, default: true },
    instanciaInicial: { type: String, default: null },
    maxMb: { type: Number, default: 16 },
});

const page = usePage();
const flash = computed(() => page.props.flash?.message);
// Resumen del último envío: { resultado: enviado|parcial|error, mensaje, total, enviados, fallidos, numerosFallidos, motivos }
const envio = computed(() => page.props.flash?.envio);
const verFallidos = ref(false);
const nf = new Intl.NumberFormat('es-PE');

// ── Catálogos ────────────────────────────────────────────────────────────────
const TIPOS = [
    { id: 'text', label: 'Texto', icon: Type },
    { id: 'image', label: 'Imagen', icon: ImageIcon },
    { id: 'video', label: 'Video', icon: Video },
    { id: 'audio', label: 'Audio', icon: Mic },
];
const ACCEPT = { image: '.jpg,.jpeg,.png,.webp', video: '.mp4,.3gp,.mov', audio: '.ogg,.opus' };
const FORMATOS = { image: 'JPG, PNG o WEBP', video: 'MP4, 3GP o MOV', audio: 'OGG/Opus (nota de voz)' };

// Fuentes que acepta la API (0-5). La vista previa usa tipografías parecidas.
const FUENTES = [
    { id: 0, label: 'Normal', css: "'IBM Plex Sans', system-ui, sans-serif" },
    { id: 1, label: 'Clásica', css: "Georgia, 'Times New Roman', serif" },
    { id: 2, label: 'Script', css: "'Dancing Script', cursive" },
    { id: 3, label: 'Manuscrita', css: "'Caveat', cursive" },
    { id: 4, label: 'Bebas', css: "'Bebas Neue', sans-serif" },
    { id: 5, label: 'Oswald', css: "'Oswald', sans-serif" },
];
const COLORES = [
    { hex: '#0E4F47', label: 'Verde pino' },
    { hex: '#0B2E2B', label: 'Abismo' },
    { hex: '#4FA640', label: 'Hoja viva' },
    { hex: '#7B1E2E', label: 'Vino' },
    { hex: '#1D4ED8', label: 'Azul' },
    { hex: '#0F766E', label: 'Verde azulado' },
    { hex: '#6D28D9', label: 'Morado' },
    { hex: '#B45309', label: 'Ámbar' },
    { hex: '#374151', label: 'Grafito' },
];
const MAX_TEXTO = 700;

// ── Dispositivos ─────────────────────────────────────────────────────────────
const conectados = computed(() => props.devices.filter((d) => d.estado === 'open'));
const desconectados = computed(() => props.devices.filter((d) => d.estado !== 'open'));
const inicial = conectados.value.find((d) => d.instancia === props.instanciaInicial) || conectados.value[0];
const deviceByInstancia = computed(() => Object.fromEntries(props.devices.map((d) => [d.instancia, d])));

// ── Formulario ───────────────────────────────────────────────────────────────
const form = useForm({
    instancia: inicial?.instancia ?? '',
    tipo: 'text',
    texto: '',
    color_fondo: '#0E4F47',
    fuente: 0,
    origen: 'archivo',
    archivo: null,
    media_url: '',
    previo_id: null,
    todos_contactos: true,
    destinatarios: [],
});
const numerosTexto = ref('');
const previo = ref(null); // estado del historial cuyo archivo se reutiliza

const dispositivo = computed(() => deviceByInstancia.value[form.instancia]);
const esMedia = computed(() => form.tipo !== 'text');

// Números escritos (uno por línea o separados por coma/espacio), solo dígitos.
const numeros = computed(() =>
    [...new Set(numerosTexto.value.split(/[\s,;]+/).map((n) => n.replace(/\D/g, '')).filter(Boolean))],
);
const numerosInvalidos = computed(() => numeros.value.filter((n) => n.length < 8 || n.length > 15));

// ── Archivo y vista previa ───────────────────────────────────────────────────
const previewUrl = ref(null);
const archivoInfo = ref(null);
const archivoError = ref('');
const avisoVideo = ref('');
const dragging = ref(false);
const fileInput = ref(null);

function liberarPreview() {
    if (previewUrl.value?.startsWith('blob:')) URL.revokeObjectURL(previewUrl.value);
}
function limpiarMedia() {
    liberarPreview();
    previewUrl.value = null;
    archivoInfo.value = null;
    archivoError.value = '';
    avisoVideo.value = '';
    form.archivo = null;
    form.previo_id = null;
    previo.value = null;
    if (fileInput.value) fileInput.value.value = '';
}
onBeforeUnmount(liberarPreview);

function elegirArchivo(file) {
    if (!file) return;
    limpiarMedia();
    const ext = '.' + file.name.split('.').pop().toLowerCase();
    if (!ACCEPT[form.tipo].split(',').includes(ext)) {
        archivoError.value = `Formato no permitido para ${TIPOS.find((t) => t.id === form.tipo).label.toLowerCase()}. Usa ${FORMATOS[form.tipo]}.`;
        return;
    }
    if (file.size > props.maxMb * 1024 * 1024) {
        archivoError.value = `El archivo pesa ${(file.size / 1048576).toFixed(1)} MB; el máximo es ${props.maxMb} MB.`;
        return;
    }
    form.origen = 'archivo';
    form.archivo = file;
    archivoInfo.value = { nombre: file.name, mb: (file.size / 1048576).toFixed(1) };
    previewUrl.value = URL.createObjectURL(file);
}
function onDrop(e) {
    dragging.value = false;
    elegirArchivo(e.dataTransfer.files?.[0]);
}
function onVideoMeta(e) {
    const d = e.target.duration;
    avisoVideo.value = d > 60 ? `El video dura ${Math.round(d)} s. WhatsApp recorta los estados de más de 60 s.` : '';
}

// Cambiar de tipo descarta el archivo anterior.
watch(() => form.tipo, () => {
    limpiarMedia();
    form.media_url = '';
    form.clearErrors();
});
watch(() => form.origen, (o) => {
    if (o !== 'previo') { form.previo_id = null; previo.value = null; }
    if (o === 'url') { liberarPreview(); previewUrl.value = null; form.archivo = null; archivoInfo.value = null; }
});

const mediaPreview = computed(() => {
    if (form.origen === 'url') return /^https?:\/\//i.test(form.media_url) ? form.media_url : null;
    if (form.origen === 'previo') return previo.value?.media ?? null;
    return previewUrl.value;
});

// El texto del estado siempre sale en blanco: avisar si el fondo es muy claro.
const fondoClaro = computed(() => {
    const h = form.color_fondo.replace('#', '');
    if (h.length !== 6) return false;
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.4;
});
const fuenteCss = computed(() => FUENTES.find((f) => f.id === form.fuente)?.css);
const tamTexto = computed(() => {
    const n = form.texto.length;
    return n < 40 ? 'text-2xl' : n < 120 ? 'text-xl' : n < 300 ? 'text-base' : 'text-sm';
});

// ── Validación y envío ───────────────────────────────────────────────────────
const faltante = computed(() => {
    if (!form.instancia) return 'Elige un dispositivo conectado.';
    if (form.tipo === 'text' && !form.texto.trim()) return 'Escribe el texto del estado.';
    if (esMedia.value) {
        if (form.origen === 'archivo' && !form.archivo) return 'Sube un archivo.';
        if (form.origen === 'url' && !/^https?:\/\/.+/i.test(form.media_url)) return 'Pega una URL válida (https://…).';
        if (form.origen === 'previo' && !form.previo_id) return 'Elige el archivo a reutilizar.';
    }
    if (!form.todos_contactos) {
        if (!numeros.value.length) return 'Agrega al menos un número.';
        if (numerosInvalidos.value.length) return 'Revisa los números marcados.';
    }
    return null;
});

function publicar() {
    if (faltante.value) return;
    form
        .transform((d) => ({
            ...d,
            texto: d.tipo === 'audio' ? '' : d.texto,
            destinatarios: d.todos_contactos ? [] : numeros.value,
            archivo: d.origen === 'archivo' ? d.archivo : null,
        }))
        .post(route('estados.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (p) => {
                verFallidos.value = false;
                // Si falló, se conserva lo escrito para reintentar.
                if (p.props.flash?.envio?.resultado === 'error') return;
                form.reset('texto', 'media_url', 'archivo', 'previo_id');
                limpiarMedia();
            },
        });
}

// ── Historial ────────────────────────────────────────────────────────────────
const fechaRel = (iso) => {
    const diff = (Date.now() - new Date(iso).getTime()) / 1000;
    if (diff < 60) return 'hace un momento';
    if (diff < 3600) return `hace ${Math.floor(diff / 60)} min`;
    if (diff < 86400) return `hace ${Math.floor(diff / 3600)} h`;
    return new Date(iso).toLocaleDateString('es-PE', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};
const nombreDevice = (inst) => deviceByInstancia.value[inst]?.nombre || 'Dispositivo eliminado';

function reutilizar(e) {
    form.tipo = e.tipo; // dispara el watch que limpia la media
    // Esperar al watch antes de cargar los datos.
    setTimeout(() => {
        form.texto = e.texto ?? '';
        if (e.tipo === 'text') {
            form.color_fondo = e.color_fondo ?? '#0E4F47';
            form.fuente = e.fuente ?? 0;
        } else if (e.archivo_propio) {
            form.origen = 'previo';
            form.previo_id = e.id;
            previo.value = e;
        } else if (e.media_url) {
            form.origen = 'url';
            form.media_url = e.media_url;
        }
        form.todos_contactos = e.todos_contactos;
        numerosTexto.value = (e.destinatarios || []).join('\n');
        if (deviceByInstancia.value[e.instancia]?.estado === 'open') form.instancia = e.instancia;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
}
</script>

<template>
    <Head title="Estados">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Caveat:wght@600&family=Dancing+Script:wght@600&family=Oswald:wght@600&display=swap" />
    </Head>

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="API WhatsApp" titulo="Publica" acento="estados" descripcion="Texto, imagen, video o audio que verán tus contactos durante 24 horas." />
        </template>

        <div class="space-y-6">
            <!-- Avisos -->
            <div v-if="flash" class="flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                <CheckCircle2 class="size-5 shrink-0" /> {{ flash }}
            </div>
            <!-- Resultado del último envío -->
            <div v-if="envio" role="status"
                 :class="['rounded-2xl border p-4 text-sm',
                          envio.resultado === 'enviado' ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200'
                          : envio.resultado === 'parcial' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200'
                          : 'border-destructive/30 bg-destructive/10 text-destructive']">
                <div class="flex items-start gap-3">
                    <CheckCircle2 v-if="envio.resultado === 'enviado'" class="size-5 shrink-0 mt-0.5" />
                    <AlertTriangle v-else class="size-5 shrink-0 mt-0.5" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">
                            <template v-if="envio.resultado === 'enviado'">
                                Estado publicado<template v-if="envio.enviados != null"> · enviado a {{ nf.format(envio.enviados) }} {{ envio.enviados === 1 ? 'contacto' : 'contactos' }}</template>
                            </template>
                            <template v-else-if="envio.resultado === 'parcial'">
                                Enviado a {{ nf.format(envio.enviados ?? 0) }} de {{ nf.format(envio.total ?? 0) }} contactos
                            </template>
                            <template v-else>No se pudo publicar el estado</template>
                        </p>
                        <p v-if="envio.mensaje && envio.resultado !== 'enviado'" class="mt-0.5 break-words">{{ envio.mensaje }}</p>
                        <ul v-if="envio.motivos?.length" class="mt-2 list-disc space-y-0.5 pl-5 text-xs">
                            <li v-for="(m, i) in envio.motivos" :key="i" class="break-words">{{ m }}</li>
                        </ul>
                        <div v-if="envio.numerosFallidos?.length" class="mt-2">
                            <button type="button" @click="verFallidos = !verFallidos" class="text-xs font-semibold underline underline-offset-2">
                                {{ verFallidos ? 'Ocultar' : 'Ver' }} {{ envio.numerosFallidos.length }} {{ envio.numerosFallidos.length === 1 ? 'número fallido' : 'números fallidos' }}
                            </button>
                            <div v-if="verFallidos" class="mt-2 flex max-h-32 flex-wrap gap-1.5 overflow-y-auto">
                                <span v-for="n in envio.numerosFallidos" :key="n" class="rounded-full bg-black/5 px-2 py-0.5 font-mono text-xs dark:bg-white/10">{{ n }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div v-if="!apiOnline" class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                <AlertTriangle class="size-5 shrink-0 mt-0.5" /> No se pudo consultar la API de WhatsApp. Intenta de nuevo en unos segundos.
            </div>

            <!-- Sin dispositivos conectados -->
            <div v-if="apiOnline && !conectados.length" class="rounded-2xl bg-card border border-border/60 shadow-soft p-10 text-center">
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-surface-2">
                    <Smartphone class="size-7 text-ink/50" />
                </div>
                <h3 class="mt-4 font-display text-lg text-ink font-medium">Necesitas un dispositivo conectado</h3>
                <p class="mt-1 text-sm text-ink/60">Los estados se publican desde un WhatsApp vinculado. Conecta uno escaneando el código QR.</p>
                <Link :href="route('dispositivos')" class="mt-5 inline-flex items-center gap-2 rounded-full bg-celeste px-4 py-2 text-sm font-semibold text-cacao hover:bg-celeste-hover transition-colors">
                    Ir a Dispositivos
                </Link>
            </div>

            <!-- ═══ Editor + vista previa ═══ -->
            <div v-else-if="conectados.length" class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_360px] gap-6">
                <form @submit.prevent="publicar" class="space-y-5">
                    <!-- 1. Dispositivo -->
                    <section class="rounded-2xl bg-card border border-border/60 shadow-soft p-5">
                        <h3 class="flex items-center gap-2 font-display text-ink font-medium"><span class="paso">1</span> Dispositivo</h3>
                        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label v-for="d in conectados" :key="d.instancia"
                                   :class="['flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition',
                                            form.instancia === d.instancia ? 'border-vino bg-vino-subtle ring-1 ring-vino' : 'border-border hover:bg-surface']">
                                <input type="radio" class="sr-only" :value="d.instancia" v-model="form.instancia" />
                                <img v-if="d.foto" :src="d.foto" alt="" class="size-10 rounded-full object-cover" referrerpolicy="no-referrer" />
                                <div v-else class="flex size-10 items-center justify-center rounded-full bg-surface-2 font-display font-bold text-ink/70">
                                    {{ (d.nombre || '?').charAt(0).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink">{{ d.nombre || 'Sin nombre' }}</p>
                                    <p class="truncate text-xs text-ink/55">{{ d.numero ? `+${d.numero}` : d.instancia }}</p>
                                </div>
                                <CheckCircle2 v-if="form.instancia === d.instancia" class="ml-auto size-5 shrink-0 text-vino" />
                            </label>
                        </div>
                        <p v-if="desconectados.length" class="mt-3 text-xs text-ink/50">
                            {{ desconectados.length }} {{ desconectados.length === 1 ? 'dispositivo desconectado no aparece' : 'dispositivos desconectados no aparecen' }}.
                            <Link :href="route('dispositivos')" class="font-semibold text-vino hover:underline">Conectar</Link>
                        </p>
                        <p v-if="form.errors.instancia" class="mt-2 text-sm text-destructive">{{ form.errors.instancia }}</p>
                    </section>

                    <!-- 2. Contenido -->
                    <section class="rounded-2xl bg-card border border-border/60 shadow-soft p-5">
                        <h3 class="flex items-center gap-2 font-display text-ink font-medium"><span class="paso">2</span> Contenido</h3>

                        <div class="mt-4 grid grid-cols-4 gap-2 rounded-xl bg-surface p-1" role="tablist" aria-label="Tipo de estado">
                            <button v-for="t in TIPOS" :key="t.id" type="button" role="tab" :aria-selected="form.tipo === t.id"
                                    @click="form.tipo = t.id"
                                    :class="['flex items-center justify-center gap-2 rounded-lg px-2 py-2 text-sm font-semibold transition',
                                             form.tipo === t.id ? 'bg-card text-vino shadow-sm' : 'text-ink/60 hover:text-ink']">
                                <component :is="t.icon" class="size-4" /> <span class="hidden sm:inline">{{ t.label }}</span>
                            </button>
                        </div>

                        <!-- Texto -->
                        <div v-if="form.tipo === 'text'" class="mt-5 space-y-5">
                            <div>
                                <label for="texto" class="text-sm font-semibold text-ink/80">Texto</label>
                                <textarea id="texto" v-model="form.texto" rows="4" :maxlength="MAX_TEXTO"
                                          placeholder="Escribe tu estado…"
                                          class="mt-1.5 block w-full rounded-lg border-input bg-card text-ink placeholder:text-ink/40 focus:border-primary focus:ring-primary resize-y"></textarea>
                                <div class="mt-1 flex justify-between text-xs">
                                    <span class="text-destructive">{{ form.errors.texto }}</span>
                                    <span :class="form.texto.length > MAX_TEXTO - 50 ? 'text-amber-600' : 'text-ink/45'">{{ form.texto.length }} / {{ MAX_TEXTO }}</span>
                                </div>
                            </div>

                            <div>
                                <p class="flex items-center gap-1.5 text-sm font-semibold text-ink/80"><Palette class="size-4" /> Color de fondo</p>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <button v-for="c in COLORES" :key="c.hex" type="button" @click="form.color_fondo = c.hex"
                                            :title="c.label" :aria-label="c.label"
                                            :class="['size-9 rounded-full ring-offset-2 ring-offset-card transition',
                                                     form.color_fondo.toUpperCase() === c.hex ? 'ring-2 ring-ink' : 'hover:scale-110']"
                                            :style="{ background: c.hex }"></button>
                                    <label class="relative flex size-9 cursor-pointer items-center justify-center rounded-full border-2 border-dashed border-border text-ink/50 hover:text-ink" title="Color personalizado">
                                        <input type="color" v-model="form.color_fondo" class="absolute inset-0 size-full cursor-pointer opacity-0" aria-label="Color personalizado" />
                                        <span class="text-lg leading-none">+</span>
                                    </label>
                                    <code class="ml-1 rounded bg-surface px-2 py-1 text-xs text-ink/70">{{ form.color_fondo.toUpperCase() }}</code>
                                </div>
                                <p v-if="fondoClaro" class="mt-2 flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-300">
                                    <AlertTriangle class="size-3.5" /> WhatsApp muestra el texto en blanco; con este fondo puede leerse mal.
                                </p>
                            </div>

                            <div>
                                <p class="text-sm font-semibold text-ink/80">Fuente</p>
                                <div class="mt-2 grid grid-cols-3 sm:grid-cols-6 gap-2">
                                    <button v-for="f in FUENTES" :key="f.id" type="button" @click="form.fuente = f.id"
                                            :class="['rounded-lg border px-2 py-2.5 text-center transition',
                                                     form.fuente === f.id ? 'border-vino bg-vino-subtle text-vino ring-1 ring-vino' : 'border-border text-ink/75 hover:bg-surface']">
                                        <span class="block text-lg leading-none" :style="{ fontFamily: f.css }">Aa</span>
                                        <span class="mt-1 block text-[11px] font-medium">{{ f.label }}</span>
                                    </button>
                                </div>
                                <p class="mt-1.5 text-[11px] text-ink/45">La vista previa de la fuente es aproximada: WhatsApp usa su propia tipografía.</p>
                            </div>
                        </div>

                        <!-- Imagen / video / audio -->
                        <div v-else class="mt-5 space-y-5">
                            <div class="inline-flex rounded-lg bg-surface p-1 text-sm">
                                <button type="button" @click="form.origen = 'archivo'"
                                        :class="['flex items-center gap-1.5 rounded-md px-3 py-1.5 font-semibold transition', form.origen !== 'url' ? 'bg-card text-ink shadow-sm' : 'text-ink/60']">
                                    <Upload class="size-4" /> Subir archivo
                                </button>
                                <button type="button" @click="form.origen = 'url'"
                                        :class="['flex items-center gap-1.5 rounded-md px-3 py-1.5 font-semibold transition', form.origen === 'url' ? 'bg-card text-ink shadow-sm' : 'text-ink/60']">
                                    <Link2 class="size-4" /> Desde URL
                                </button>
                            </div>

                            <!-- Archivo reutilizado -->
                            <div v-if="form.origen === 'previo' && previo" class="flex items-center gap-3 rounded-xl border border-border bg-surface p-3 text-sm">
                                <RotateCcw class="size-4 text-vino" />
                                <span class="text-ink/80">Reutilizando el archivo del estado del {{ fechaRel(previo.creado) }}</span>
                                <button type="button" @click="limpiarMedia(); form.origen = 'archivo'" class="ml-auto text-ink/50 hover:text-ink" aria-label="Quitar"><X class="size-4" /></button>
                            </div>

                            <!-- Zona de carga -->
                            <div v-else-if="form.origen === 'archivo'">
                                <div v-if="!archivoInfo"
                                     @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="onDrop"
                                     @click="fileInput?.click()"
                                     :class="['flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-10 text-center transition',
                                              dragging ? 'border-vino bg-vino-subtle' : 'border-border hover:border-ink/30 hover:bg-surface']">
                                    <Upload class="size-8 text-ink/40" />
                                    <p class="mt-3 text-sm font-semibold text-ink">Arrastra el archivo aquí o <span class="text-vino">haz clic para elegirlo</span></p>
                                    <p class="mt-1 text-xs text-ink/50">{{ FORMATOS[form.tipo] }} · máximo {{ maxMb }} MB</p>
                                </div>
                                <div v-else class="flex items-center gap-3 rounded-xl border border-border bg-surface p-3">
                                    <component :is="TIPOS.find((t) => t.id === form.tipo).icon" class="size-5 text-vino" />
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-ink">{{ archivoInfo.nombre }}</p>
                                        <p class="text-xs text-ink/55">{{ archivoInfo.mb }} MB</p>
                                    </div>
                                    <button type="button" @click="limpiarMedia" class="ml-auto rounded-md p-1.5 text-ink/50 hover:bg-surface-2 hover:text-ink" aria-label="Quitar archivo"><X class="size-4" /></button>
                                </div>
                                <input ref="fileInput" type="file" class="hidden" :accept="ACCEPT[form.tipo]" @change="elegirArchivo($event.target.files[0])" />
                                <p v-if="archivoError || form.errors.archivo" class="mt-2 text-sm text-destructive">{{ archivoError || form.errors.archivo }}</p>
                                <p v-if="avisoVideo" class="mt-2 flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-300"><AlertTriangle class="size-3.5" /> {{ avisoVideo }}</p>
                            </div>

                            <!-- URL -->
                            <div v-else>
                                <label for="media_url" class="text-sm font-semibold text-ink/80">URL pública del archivo</label>
                                <input id="media_url" type="url" v-model="form.media_url" placeholder="https://ejemplo.com/archivo"
                                       class="mt-1.5 block w-full rounded-lg border-input bg-card text-ink placeholder:text-ink/40 focus:border-primary focus:ring-primary" />
                                <p class="mt-1 text-xs text-ink/50">Debe ser un enlace directo al archivo ({{ FORMATOS[form.tipo] }}), accesible sin iniciar sesión.</p>
                                <p v-if="form.errors.media_url" class="mt-1 text-sm text-destructive">{{ form.errors.media_url }}</p>
                            </div>

                            <div v-if="form.tipo !== 'audio'">
                                <label for="caption" class="text-sm font-semibold text-ink/80">Pie de foto <span class="font-normal text-ink/45">(opcional)</span></label>
                                <textarea id="caption" v-model="form.texto" rows="2" :maxlength="MAX_TEXTO" placeholder="Agrega una descripción…"
                                          class="mt-1.5 block w-full rounded-lg border-input bg-card text-ink placeholder:text-ink/40 focus:border-primary focus:ring-primary resize-y"></textarea>
                            </div>
                            <p v-else class="flex items-start gap-2 rounded-lg bg-surface p-3 text-xs text-ink/65">
                                <Info class="size-4 shrink-0" /> El audio se publica como nota de voz. La API no convierte formatos, por eso solo acepta OGG/Opus.
                            </p>
                        </div>
                    </section>

                    <!-- 3. Audiencia -->
                    <section class="rounded-2xl bg-card border border-border/60 shadow-soft p-5">
                        <h3 class="flex items-center gap-2 font-display text-ink font-medium"><span class="paso">3</span> ¿Quién lo verá?</h3>
                        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label :class="['flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition', form.todos_contactos ? 'border-vino bg-vino-subtle ring-1 ring-vino' : 'border-border hover:bg-surface']">
                                <input type="radio" class="sr-only" :value="true" v-model="form.todos_contactos" />
                                <Users class="size-5 shrink-0 text-vino" />
                                <span>
                                    <span class="block text-sm font-semibold text-ink">Todos mis contactos</span>
                                    <span class="block text-xs text-ink/55">
                                        {{ dispositivo?.contactos != null ? `${dispositivo.contactos.toLocaleString('es-PE')} contactos sincronizados` : 'Los contactos del dispositivo' }}
                                    </span>
                                </span>
                            </label>
                            <label :class="['flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition', !form.todos_contactos ? 'border-vino bg-vino-subtle ring-1 ring-vino' : 'border-border hover:bg-surface']">
                                <input type="radio" class="sr-only" :value="false" v-model="form.todos_contactos" />
                                <ListChecks class="size-5 shrink-0 text-vino" />
                                <span>
                                    <span class="block text-sm font-semibold text-ink">Números específicos</span>
                                    <span class="block text-xs text-ink/55">Solo los números que indiques</span>
                                </span>
                            </label>
                        </div>

                        <div v-if="!form.todos_contactos" class="mt-4">
                            <label for="numeros" class="text-sm font-semibold text-ink/80">Números con código de país</label>
                            <textarea id="numeros" v-model="numerosTexto" rows="3" placeholder="51987654321&#10;51912345678"
                                      class="mt-1.5 block w-full rounded-lg border-input bg-card font-mono text-sm text-ink placeholder:text-ink/40 focus:border-primary focus:ring-primary"></textarea>
                            <p class="mt-1 text-xs text-ink/50">Uno por línea o separados por comas. {{ numeros.length }} {{ numeros.length === 1 ? 'número' : 'números' }}.</p>
                            <div v-if="numerosInvalidos.length" class="mt-2 flex flex-wrap gap-1.5">
                                <span v-for="n in numerosInvalidos" :key="n" class="rounded-full bg-destructive/10 px-2 py-0.5 font-mono text-xs text-destructive">{{ n }}</span>
                                <span class="text-xs text-destructive">deben tener entre 8 y 15 dígitos</span>
                            </div>
                            <p v-if="form.errors.destinatarios" class="mt-1 text-sm text-destructive">{{ form.errors.destinatarios }}</p>
                        </div>
                        <p class="mt-3 text-xs text-ink/50">Solo podrán verlo quienes también tengan guardado el número del dispositivo.</p>
                    </section>

                    <!-- Publicar -->
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <p v-if="faltante" class="text-sm text-ink/55">{{ faltante }}</p>
                        <button type="submit" :disabled="!!faltante || form.processing"
                                class="inline-flex items-center gap-2 rounded-full bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground shadow-cta hover:bg-primary/90 transition disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none">
                            <Loader2 v-if="form.processing" class="size-4 animate-spin" />
                            <Send v-else class="size-4" />
                            {{ form.processing ? 'Publicando…' : 'Publicar estado' }}
                        </button>
                    </div>
                    <p v-if="form.processing" class="text-right text-xs text-ink/55">
                        Publicando… con muchos contactos puede tardar unos minutos. No cierres esta página.
                    </p>
                    <div v-if="form.progress" class="h-1.5 w-full overflow-hidden rounded-full bg-surface-2">
                        <div class="h-full bg-vino transition-all" :style="{ width: `${form.progress.percentage}%` }"></div>
                    </div>
                </form>

                <!-- Vista previa tipo celular -->
                <aside class="xl:sticky xl:top-0 self-start">
                    <p class="antetitulo mb-3 !text-ink/50">Vista previa</p>
                    <div class="mx-auto w-full max-w-[320px] rounded-[2.2rem] border-[10px] border-cacao bg-cacao shadow-navy dark:border-black dark:bg-black">
                        <div class="relative aspect-[9/16] overflow-hidden rounded-[1.6rem]"
                             :style="{ background: form.tipo === 'text' ? form.color_fondo : '#000' }">
                            <!-- barra superior -->
                            <div class="absolute inset-x-0 top-0 z-10 bg-gradient-to-b from-black/50 to-transparent px-3 pb-6 pt-2.5">
                                <div class="h-0.5 rounded-full bg-white/40"><div class="h-full w-1/3 rounded-full bg-white"></div></div>
                                <div class="mt-2.5 flex items-center gap-2">
                                    <img v-if="dispositivo?.foto" :src="dispositivo.foto" alt="" class="size-8 rounded-full object-cover" referrerpolicy="no-referrer" />
                                    <div v-else class="size-8 rounded-full bg-white/30"></div>
                                    <div class="leading-tight">
                                        <p class="text-xs font-semibold text-white">{{ dispositivo?.nombre || 'Mi estado' }}</p>
                                        <p class="text-[10px] text-white/70">ahora</p>
                                    </div>
                                </div>
                            </div>

                            <!-- texto -->
                            <div v-if="form.tipo === 'text'" class="flex h-full items-center justify-center p-6">
                                <p :class="['whitespace-pre-wrap break-words text-center text-white', tamTexto]" :style="{ fontFamily: fuenteCss }">
                                    {{ form.texto || 'Tu texto aparecerá aquí' }}
                                </p>
                            </div>

                            <!-- imagen -->
                            <template v-else-if="form.tipo === 'image'">
                                <img v-if="mediaPreview" :src="mediaPreview" alt="Vista previa" class="h-full w-full object-contain" />
                                <div v-else class="flex h-full flex-col items-center justify-center gap-2 text-white/50"><ImageIcon class="size-10" /><span class="text-xs">Sin imagen</span></div>
                            </template>

                            <!-- video -->
                            <template v-else-if="form.tipo === 'video'">
                                <video v-if="mediaPreview" :src="mediaPreview" class="h-full w-full object-contain" autoplay muted loop playsinline @loadedmetadata="onVideoMeta"></video>
                                <div v-else class="flex h-full flex-col items-center justify-center gap-2 text-white/50"><Video class="size-10" /><span class="text-xs">Sin video</span></div>
                            </template>

                            <!-- audio -->
                            <div v-else class="flex h-full flex-col items-center justify-center gap-4 bg-gradient-to-br from-vino-claro to-cacao p-6">
                                <div class="flex size-20 items-center justify-center rounded-full bg-white/15"><Mic class="size-10 text-white" /></div>
                                <audio v-if="mediaPreview" :src="mediaPreview" controls class="w-full"></audio>
                                <span v-else class="text-xs text-white/70">Sin audio</span>
                            </div>

                            <!-- pie de foto -->
                            <div v-if="(form.tipo === 'image' || form.tipo === 'video') && form.texto"
                                 class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-4 pb-5 pt-10">
                                <p class="whitespace-pre-wrap break-words text-center text-sm text-white">{{ form.texto }}</p>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>

            <!-- ═══ Historial ═══ -->
            <section class="rounded-2xl bg-card border border-border/60 shadow-soft">
                <div class="flex items-center gap-2 px-5 pt-5">
                    <History class="size-5 text-vino" />
                    <h3 class="font-display text-lg text-ink font-medium">Publicados recientemente</h3>
                </div>
                <p v-if="!historial.length" class="px-5 pb-6 pt-2 text-sm text-ink/55">Todavía no has publicado estados.</p>
                <ul v-else class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="e in historial" :key="e.id" class="flex gap-3 rounded-xl border border-border/60 p-3">
                        <!-- miniatura -->
                        <div class="relative h-24 w-16 shrink-0 overflow-hidden rounded-lg"
                             :style="{ background: e.tipo === 'text' ? e.color_fondo : '#0B2E2B' }">
                            <p v-if="e.tipo === 'text'" class="line-clamp-5 p-1.5 text-center text-[8px] leading-tight text-white">{{ e.texto }}</p>
                            <img v-else-if="e.tipo === 'image' && e.media" :src="e.media" alt="" class="h-full w-full object-cover" />
                            <div v-else class="flex h-full items-center justify-center text-white/70">
                                <component :is="e.tipo === 'video' ? Video : e.tipo === 'audio' ? Mic : ImageIcon" class="size-6" />
                            </div>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span v-if="e.resultado === 'error'" class="badge bg-destructive/10 text-destructive ring-destructive/25"><AlertTriangle class="size-3" /> Error</span>
                                <span v-else-if="e.resultado === 'parcial'" class="badge bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30" :title="e.activo ? 'Publicado parcialmente, aún visible' : 'Publicado parcialmente, expirado'"><AlertTriangle class="size-3" /> Parcial</span>
                                <span v-else-if="e.activo" class="badge bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30"><Clock class="size-3" /> Activo</span>
                                <span v-else class="badge bg-surface text-ink/60 ring-border">Expirado</span>
                                <span class="text-[11px] text-ink/45">{{ fechaRel(e.creado) }}</span>
                            </div>
                            <p class="mt-1.5 truncate text-sm font-semibold text-ink">{{ nombreDevice(e.instancia) }}</p>
                            <p class="truncate text-xs text-ink/55">
                                {{ TIPOS.find((t) => t.id === e.tipo)?.label }} ·
                                {{ e.todos_contactos ? 'Todos los contactos' : `${e.destinatarios.length} números` }}
                            </p>
                            <p v-if="e.total != null" class="text-xs text-ink/55">
                                Enviado a {{ nf.format(e.enviados ?? 0) }} de {{ nf.format(e.total) }}<template v-if="e.fallidos"> · {{ nf.format(e.fallidos) }} fallidos</template>
                            </p>
                            <p v-if="e.resultado !== 'enviado' && e.error" :class="['mt-1 line-clamp-2 text-[11px]', e.resultado === 'error' ? 'text-destructive' : 'text-amber-700 dark:text-amber-300']" :title="[e.error, ...(e.motivos || [])].join(' · ')">{{ e.error }}</p>
                            <button type="button" @click="reutilizar(e)" class="mt-1.5 inline-flex items-center gap-1 text-xs font-semibold text-vino hover:underline">
                                <RotateCcw class="size-3.5" /> Reutilizar
                            </button>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.paso {
    @apply flex size-6 items-center justify-center rounded-full bg-vino text-xs font-bold text-white;
}
.badge {
    @apply inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1;
}
</style>
