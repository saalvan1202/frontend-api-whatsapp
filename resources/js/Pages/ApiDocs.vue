<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref, computed, reactive } from 'vue';
import {
    MessageSquare, Video, Mic, Smile, Copy, CheckCheck, Play,
    ChevronRight, Terminal, Info, AlertCircle, BookOpen, Zap,
    Settings, Hash, FileText, Send, Loader2, X, CheckCircle2, Globe,
} from 'lucide-vue-next';

const props = defineProps({
    instances:  { type: Array,  default: () => [] },
    apiBaseUrl: { type: String, default: '' },
});

// ─── Active section ────────────────────────────────────────────────────────────
const activeSection = ref('overview');
const sections = [
    { id: 'overview',    label: 'Introducción',      icon: BookOpen },
    { id: 'sendText',    label: 'Enviar Texto',       icon: MessageSquare },
    { id: 'sendMedia',   label: 'Enviar Media',       icon: Video },
    { id: 'sendAudio',   label: 'Enviar Audio',       icon: Mic },
    { id: 'sendSticker', label: 'Enviar Sticker',     icon: Smile },
    { id: 'attributes',  label: 'Atributos Comunes',  icon: Settings },
];

// ─── Copy to clipboard ─────────────────────────────────────────────────────────
const copiedKey = ref(null);
function copyCode(key, text) {
    navigator.clipboard.writeText(text).then(() => {
        copiedKey.value = key;
        setTimeout(() => { copiedKey.value = null; }, 2000);
    });
}

// ─── Live Tester ───────────────────────────────────────────────────────────────
const testerOpen    = ref(false);
const testerLoading = ref(false);
const testerResponse = ref(null);
const testerError    = ref(null);

const tester = reactive({
    endpoint: 'sendText',
    instanceName: '',
    number: '',
    text: 'Hola, este es un mensaje de prueba desde la documentación.',
    linkPreview: false,
    mediatype: 'image',
    media: 'https://upload.wikimedia.org/wikipedia/commons/thumb/4/47/PNG_transparency_demonstration_1.png/240px-PNG_transparency_demonstration_1.png',
    caption: '',
    fileName: '',
    audio: 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3',
    sticker: 'https://www.gstatic.com/webp/gallery/1.webp',
    delay: 0,
});

const endpointOptions = [
    { value: 'sendText',           label: 'POST /message/sendText/:instanceName' },
    { value: 'sendMedia',          label: 'POST /message/sendMedia/:instanceName' },
    { value: 'sendWhatsAppAudio',  label: 'POST /message/sendWhatsAppAudio/:instanceName' },
    { value: 'sendSticker',        label: 'POST /message/sendSticker/:instanceName' },
];
const mediatypeOptions = ['image', 'video', 'document', 'audio'];

const testerBody = computed(() => {
    const base = { number: tester.number };
    if (tester.delay > 0) base.delay = Number(tester.delay);
    switch (tester.endpoint) {
        case 'sendText': return { ...base, text: tester.text, ...(tester.linkPreview ? { linkPreview: true } : {}) };
        case 'sendMedia': {
            const m = { ...base, mediatype: tester.mediatype, media: tester.media };
            if (tester.caption) m.caption = tester.caption;
            if (tester.mediatype === 'document' && tester.fileName) m.fileName = tester.fileName;
            return m;
        }
        case 'sendWhatsAppAudio': return { ...base, audio: tester.audio };
        case 'sendSticker':       return { ...base, sticker: tester.sticker };
        default: return base;
    }
});

const testerCurl = computed(() => {
    const inst = tester.instanceName || '{instanceName}';
    const url  = `${props.apiBaseUrl || 'https://api-whatsapp.prime-code.net'}/message/${tester.endpoint}/${inst}`;
    const body = JSON.stringify(testerBody.value, null, 2);
    return `curl -X POST "${url}" \\\n  -H "Content-Type: application/json" \\\n  -H "apikey: TU_API_KEY" \\\n  -d '${body}'`;
});

// La petición pasa por el backend (POST /api-docs/probar), que agrega la API key:
// así la clave nunca llega al navegador.
async function runTest() {
    if (!tester.instanceName || !tester.number) {
        testerError.value = 'Completa instanceName y number para enviar la petición.';
        return;
    }
    testerLoading.value = true;
    testerResponse.value = null;
    testerError.value = null;
    try {
        const { data } = await window.axios.post(route('api-docs.probar'), {
            endpoint: tester.endpoint,
            instanceName: tester.instanceName,
            body: testerBody.value,
        });
        testerResponse.value = data;
    } catch (e) {
        const errores = e.response?.data?.errors;
        testerError.value = errores
            ? Object.values(errores).flat().join(' ')
            : (e.response?.status === 429 ? 'Demasiadas pruebas seguidas. Espera un minuto.' : (e.response?.data?.message || e.message));
    } finally {
        testerLoading.value = false;
    }
}

// ─── Code examples ─────────────────────────────────────────────────────────────
const examples = {
    sendText: {
        minimal: `{\n  "number": "5219991234567",\n  "text": "Hola, este es un mensaje de texto"\n}`,
        full:    `{\n  "number": "5219991234567",\n  "text": "Hola @5219998887766, ¿cómo estás?",\n  "linkPreview": true,\n  "mentioned": ["5219998887766"],\n  "delay": 1000,\n  "quoted": {\n    "key": { "id": "3EB0A123456789ABCDEF" }\n  }\n}`,
    },
    sendMedia: {
        image:    `{\n  "number": "5219991234567",\n  "mediatype": "image",\n  "media": "https://example.com/imagen.jpg",\n  "caption": "Esta es la imagen de muestra"\n}`,
        video:    `{\n  "number": "5219991234567",\n  "mediatype": "video",\n  "media": "https://example.com/video.mp4",\n  "caption": "Video de prueba"\n}`,
        document: `{\n  "number": "5219991234567",\n  "mediatype": "document",\n  "media": "https://example.com/reporte.pdf",\n  "fileName": "reporte-mensual.pdf",\n  "caption": "Reporte adjunto"\n}`,
        base64:   `{\n  "number": "5219991234567",\n  "mediatype": "document",\n  "media": "data:application/pdf;base64,JVBERi0xLjQ...",\n  "mimetype": "application/pdf",\n  "fileName": "archivo.pdf"\n}`,
    },
    sendAudio: {
        url:    `{\n  "number": "5219991234567",\n  "audio": "https://example.com/audio.mp3"\n}`,
        base64: `{\n  "number": "5219991234567",\n  "audio": "data:audio/mpeg;base64,SUQzBAAAAAAA...",\n  "delay": 500\n}`,
    },
    sendSticker: {
        minimal: `{\n  "number": "5219991234567",\n  "sticker": "https://example.com/sticker.webp"\n}`,
        quoted:  `{\n  "number": "5219991234567",\n  "sticker": "https://example.com/sticker.webp",\n  "quoted": {\n    "key": { "id": "3EB0A123456789ABCDEF" }\n  }\n}`,
    },
};

// ─── Shared attr rows ──────────────────────────────────────────────────────────
const textParams = [
    { field: 'number',     type: 'string',   req: true,  desc: 'Número del destinatario con código de país, sin + ni espacios.' },
    { field: 'text',       type: 'string',   req: true,  desc: 'Contenido del mensaje. Soporta emojis y menciones con @.' },
    { field: 'linkPreview',type: 'boolean',  req: false, desc: 'Activa la previsualización automática de URLs en el mensaje.' },
    { field: 'mentioned',  type: 'string[]', req: false, desc: 'Lista de números a mencionar en el mensaje (sin @).' },
    { field: 'delay',      type: 'number',   req: false, desc: 'Delay en ms antes de enviar (simula escritura humana).' },
    { field: 'quoted',     type: 'object',   req: false, desc: 'Referencia al mensaje que se cita. Ver estructura quoted.' },
    { field: 'everyOne',   type: 'boolean',  req: false, desc: 'Menciona a todos en el grupo (@everyone).' },
];
const mediaParams = [
    { field: 'number',    type: 'string',   req: true,  desc: 'Número del destinatario con código de país.' },
    { field: 'mediatype', type: 'string',   req: true,  desc: 'Tipo de media: image | video | document | audio' },
    { field: 'media',     type: 'string',   req: true,  desc: 'URL pública del archivo o string en base64.' },
    { field: 'mimetype',  type: 'string',   req: false, desc: 'MIME type del archivo. Recomendado para base64.' },
    { field: 'fileName',  type: 'string',   req: false, desc: 'Nombre del archivo. Obligatorio si mediatype=document con base64.' },
    { field: 'caption',   type: 'string',   req: false, desc: 'Descripción o pie de foto/video. No aplica para audio.' },
    { field: 'delay',     type: 'number',   req: false, desc: 'Delay en ms antes de enviar.' },
    { field: 'quoted',    type: 'object',   req: false, desc: 'Mensaje citado. Ver estructura quoted.' },
    { field: 'mentioned', type: 'string[]', req: false, desc: 'Lista de números mencionados en el caption.' },
];
const audioParams = [
    { field: 'number',    type: 'string',   req: true,  desc: 'Número del destinatario con código de país.' },
    { field: 'audio',     type: 'string',   req: true,  desc: 'URL pública del audio, base64, o campo file en multipart.' },
    { field: 'delay',     type: 'number',   req: false, desc: 'Delay en ms antes de enviar.' },
    { field: 'quoted',    type: 'object',   req: false, desc: 'Mensaje citado.' },
    { field: 'mentioned', type: 'string[]', req: false, desc: 'Números mencionados.' },
];
const stickerParams = [
    { field: 'number',    type: 'string',   req: true,  desc: 'Número del destinatario con código de país.' },
    { field: 'sticker',   type: 'string',   req: true,  desc: 'URL pública del archivo .webp o base64.' },
    { field: 'delay',     type: 'number',   req: false, desc: 'Delay en ms antes de enviar.' },
    { field: 'quoted',    type: 'object',   req: false, desc: 'Mensaje citado.' },
    { field: 'mentioned', type: 'string[]', req: false, desc: 'Números mencionados.' },
];

const quotedExample = `{
  "quoted": {
    "key": {
      "id": "3EB0A123456789ABCDEF",
      "fromMe": false,
      "remoteJid": "5219991234567@s.whatsapp.net"
    }
  }
}`;
</script>

<template>
    <Head title="Documentación API — WhatsApp" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-[#0B2E2B] flex items-center justify-center">
                    <BookOpen class="w-4 h-4 text-[#8DBE6E]" />
                </div>
                <h2 class="text-xl text-slate-900 tracking-[-0.01em] font-medium">Documentación API</h2>
                <span class="px-2 py-0.5 text-xs font-bold bg-vino/10 text-vino rounded-full border border-vino/20">v1.0</span>
            </div>
        </template>

        <div class="flex gap-6 min-h-[calc(100vh-9rem)] relative pb-10">

            <!-- ══════════════ SIDEBAR ══════════════ -->
            <aside class="w-60 shrink-0 sticky top-[4.5rem] self-start h-fit hidden lg:block">
                <nav class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100 bg-[#0B2E2B]">
                        <span class="text-[11px] font-medium text-[#8DBE6E] uppercase tracking-[0.32em]">Endpoints</span>
                    </div>
                    <div class="p-2">
                        <button
                            v-for="s in sections" :key="s.id"
                            @click="activeSection = s.id"
                            :class="['w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all duration-150 text-left',
                                activeSection === s.id ? 'bg-[#0B2E2B] text-white shadow-sm' : 'text-slate-600 hover:bg-gray-50 hover:text-slate-900']"
                        >
                            <component :is="s.icon" :class="['w-4 h-4 shrink-0', activeSection === s.id ? 'text-[#8DBE6E]' : 'text-slate-400']" />
                            <span>{{ s.label }}</span>
                            <ChevronRight v-if="activeSection === s.id" class="w-3 h-3 ml-auto text-[#8DBE6E]" />
                        </button>
                    </div>
                    <div class="px-3 pb-3">
                        <button @click="testerOpen = !testerOpen"
                            class="w-full flex items-center justify-center gap-2 px-3 py-2.5 rounded-full text-sm font-bold text-cacao bg-celeste hover:bg-celeste-hover transition-all shadow-md shadow-celeste/20">
                            <Play class="w-4 h-4" /> Probar Ahora
                        </button>
                    </div>
                </nav>
                <div class="mt-4 bg-white rounded-2xl border border-gray-200 shadow-sm p-4">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Base URL</p>
                    <div class="flex items-center gap-2 bg-[#0B2E2B] rounded-lg px-3 py-2">
                        <Globe class="w-3.5 h-3.5 text-[#8DBE6E] shrink-0" />
                        <code class="text-[10px] text-green-400 font-mono break-all">https://api-whatsapp.prime-code.net</code>
                    </div>
                </div>
            </aside>

            <!-- ══════════════ MAIN CONTENT ══════════════ -->
            <main class="flex-1 min-w-0 space-y-6">

                <!-- Live Tester Panel -->
                <div v-if="testerOpen" class="bg-[#0B2E2B] rounded-2xl border border-white/10 shadow-2xl overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-white/10 bg-white/5">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-lg bg-[#8DBE6E]/20 flex items-center justify-center">
                                <Terminal class="w-4 h-4 text-[#8DBE6E]" />
                            </div>
                            <h3 class="text-white font-medium">Probador de API en Vivo</h3>
                        </div>
                        <button @click="testerOpen = false" class="p-1.5 rounded-lg hover:bg-white/10 text-gray-400 hover:text-white transition-colors">
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                    <div class="p-6 grid lg:grid-cols-2 gap-6">
                        <!-- Form -->
                        <div class="space-y-4">
                            <p class="text-[11px] font-medium text-[#8DBE6E] uppercase tracking-[0.32em]">Configurar Petición</p>
                            <div>
                                <label class="block text-xs font-semibold text-gray-400 mb-1.5">Endpoint</label>
                                <select v-model="tester.endpoint" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono focus:border-[#8DBE6E]/60 focus:outline-none transition-colors">
                                    <option v-for="opt in endpointOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-400 mb-1.5">instanceName <span class="text-red-400">*</span></label>
                                <input v-model="tester.instanceName" list="mis-instancias" placeholder="Elige uno de tus dispositivos" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                                <datalist id="mis-instancias">
                                    <option v-for="i in instances" :key="i.instancia" :value="i.instancia">{{ i.nombre }}</option>
                                </datalist>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-400 mb-1.5">number <span class="text-red-400">*</span></label>
                                <input v-model="tester.number" placeholder="5219991234567" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                            </div>

                            <template v-if="tester.endpoint === 'sendText'">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">text <span class="text-red-400">*</span></label>
                                    <textarea v-model="tester.text" rows="3" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors resize-none" />
                                </div>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" v-model="tester.linkPreview" class="accent-[#8DBE6E] w-4 h-4" />
                                    <span class="text-sm text-gray-300">linkPreview</span>
                                </label>
                            </template>

                            <template v-if="tester.endpoint === 'sendMedia'">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">mediatype <span class="text-red-400">*</span></label>
                                    <select v-model="tester.mediatype" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono focus:border-[#8DBE6E]/60 focus:outline-none transition-colors">
                                        <option v-for="mt in mediatypeOptions" :key="mt" :value="mt">{{ mt }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">media (URL o base64) <span class="text-red-400">*</span></label>
                                    <input v-model="tester.media" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">caption</label>
                                    <input v-model="tester.caption" placeholder="Descripción opcional" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                                </div>
                                <div v-if="tester.mediatype === 'document'">
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">fileName</label>
                                    <input v-model="tester.fileName" placeholder="archivo.pdf" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                                </div>
                            </template>

                            <template v-if="tester.endpoint === 'sendWhatsAppAudio'">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">audio (URL o base64) <span class="text-red-400">*</span></label>
                                    <input v-model="tester.audio" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                                </div>
                            </template>

                            <template v-if="tester.endpoint === 'sendSticker'">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-400 mb-1.5">sticker (URL o base64) <span class="text-red-400">*</span></label>
                                    <input v-model="tester.sticker" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono placeholder-gray-600 focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                                </div>
                            </template>

                            <div>
                                <label class="block text-xs font-semibold text-gray-400 mb-1.5">delay (ms)</label>
                                <input type="number" v-model="tester.delay" min="0" class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2.5 text-sm text-white font-mono focus:border-[#8DBE6E]/60 focus:outline-none transition-colors" />
                            </div>

                            <button @click="runTest" :disabled="testerLoading"
                                class="w-full flex items-center justify-center gap-2 py-3 rounded-xl font-bold text-cacao bg-celeste hover:bg-celeste-hover transition-all shadow-lg shadow-celeste/20 disabled:opacity-50 disabled:cursor-not-allowed">
                                <Loader2 v-if="testerLoading" class="w-4 h-4 animate-spin" />
                                <Send v-else class="w-4 h-4" />
                                {{ testerLoading ? 'Enviando...' : 'Enviar Petición' }}
                            </button>
                        </div>

                        <!-- cURL + Response -->
                        <div class="space-y-4">
                            <p class="text-[11px] font-medium text-[#8DBE6E] uppercase tracking-[0.32em]">Vista Previa / Respuesta</p>
                            <div class="relative">
                                <div class="flex items-center justify-between bg-white/5 px-4 py-2 rounded-t-xl border border-white/10 border-b-0">
                                    <span class="text-xs font-semibold text-gray-400 font-mono">cURL</span>
                                    <button @click="copyCode('curl', testerCurl)" class="flex items-center gap-1.5 text-xs text-gray-400 hover:text-white transition-colors">
                                        <CheckCheck v-if="copiedKey === 'curl'" class="w-3.5 h-3.5 text-green-400" />
                                        <Copy v-else class="w-3.5 h-3.5" />
                                        {{ copiedKey === 'curl' ? 'Copiado' : 'Copiar' }}
                                    </button>
                                </div>
                                <pre class="bg-black/40 border border-white/10 rounded-b-xl p-4 text-xs text-green-400 font-mono overflow-x-auto whitespace-pre-wrap leading-relaxed">{{ testerCurl }}</pre>
                            </div>
                            <div v-if="testerError" class="flex items-start gap-3 bg-red-500/10 border border-red-500/20 rounded-xl p-4">
                                <AlertCircle class="w-4 h-4 text-red-400 shrink-0 mt-0.5" />
                                <p class="text-sm text-red-300">{{ testerError }}</p>
                            </div>
                            <div v-if="testerResponse">
                                <div :class="['flex items-center gap-2 px-4 py-2.5 rounded-t-xl border border-b-0', testerResponse.ok ? 'bg-green-500/10 border-green-500/20' : 'bg-red-500/10 border-red-500/20']">
                                    <CheckCircle2 v-if="testerResponse.ok" class="w-4 h-4 text-green-400" />
                                    <AlertCircle v-else class="w-4 h-4 text-red-400" />
                                    <span :class="['text-xs font-bold', testerResponse.ok ? 'text-green-400' : 'text-red-400']">HTTP {{ testerResponse.status }}</span>
                                </div>
                                <pre class="bg-black/40 border border-white/10 rounded-b-xl p-4 text-xs text-gray-300 font-mono overflow-x-auto max-h-48 whitespace-pre-wrap leading-relaxed">{{ JSON.stringify(testerResponse.data, null, 2) }}</pre>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ══════ OVERVIEW ══════ -->
                <section v-if="activeSection === 'overview'" class="space-y-6">
                    <div class="relative bg-gradient-to-br from-[#0B2E2B] via-[#123A36] to-[#071F1D] rounded-2xl p-8 overflow-hidden shadow-xl border border-white/10">
                        <div class="absolute -top-16 -right-16 w-64 h-64 bg-[#8DBE6E]/10 rounded-full blur-3xl pointer-events-none"></div>
                        <div class="relative z-10">
                            <span class="inline-flex items-center gap-2 px-3 py-1 bg-[#8DBE6E]/20 text-[#8DBE6E] text-xs font-bold rounded-full border border-[#8DBE6E]/30 mb-5">
                                <Zap class="w-3 h-3" /> API Reference v1.0
                            </span>
                            <h1 class="text-3xl text-white mb-3 tracking-[-0.01em] font-normal">WhatsApp Messaging API</h1>
                            <p class="text-gray-300 text-base leading-relaxed max-w-2xl">
                                API REST para enviar mensajes de WhatsApp desde tus instancias conectadas. Soporta texto enriquecido, medios (imagen, video, documento), audio como nota de voz y stickers.
                            </p>
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div v-for="s in sections.slice(1,5)" :key="s.id"
                            @click="activeSection = s.id"
                            class="group bg-white rounded-2xl border border-gray-200 shadow-sm p-5 cursor-pointer hover:border-[#0B2E2B]/30 hover:shadow-md transition-all duration-200">
                            <div class="w-10 h-10 rounded-xl bg-vino-subtle flex items-center justify-center mb-4 group-hover:bg-[#0B2E2B] transition-colors">
                                <component :is="s.icon" class="w-5 h-5 text-vino group-hover:text-[#8DBE6E] transition-colors" />
                            </div>
                            <h3 class="text-slate-900 text-sm mb-1 font-medium">{{ s.label }}</h3>
                            <div class="flex items-center gap-1 text-xs text-vino font-semibold mt-2">
                                <span>Ver docs</span><ChevronRight class="w-3 h-3" />
                            </div>
                        </div>
                    </div>

                    <div class="grid md:grid-cols-2 gap-5">
                        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="w-9 h-9 rounded-xl bg-blue-50 flex items-center justify-center"><Hash class="w-5 h-5 text-blue-600" /></div>
                                <h3 class="text-slate-900 font-medium">Formato de número</h3>
                            </div>
                            <p class="text-sm text-slate-500 leading-relaxed mb-4">El campo <code class="bg-slate-100 px-1.5 py-0.5 rounded text-xs font-mono text-slate-700">number</code> debe incluir el código de país completo, sin <code>+</code> ni espacios.</p>
                            <div class="bg-[#0B2E2B] rounded-xl p-4">
                                <p class="text-xs text-gray-400 mb-2 font-mono">// ✅ Correcto</p>
                                <code class="text-green-400 text-sm font-mono">"number": "5219991234567"</code>
                                <p class="text-xs text-gray-400 mt-3 mb-2 font-mono">// ❌ Incorrecto</p>
                                <code class="text-red-400 text-sm font-mono">"number": "+52 999 123 4567"</code>
                            </div>
                        </div>
                        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="w-9 h-9 rounded-xl bg-vino-subtle flex items-center justify-center"><FileText class="w-5 h-5 text-vino" /></div>
                                <h3 class="text-slate-900 font-medium">Headers requeridos</h3>
                            </div>
                            <p class="text-sm text-slate-500 leading-relaxed mb-4">Todas las peticiones deben incluir el header <code class="bg-slate-100 px-1.5 py-0.5 rounded text-xs font-mono">Content-Type</code>.</p>
                            <div class="bg-[#0B2E2B] rounded-xl p-4 space-y-2">
                                <div class="flex items-center gap-3">
                                    <code class="text-[#8DBE6E] text-xs font-mono">Content-Type:</code>
                                    <code class="text-green-400 text-xs font-mono">application/json</code>
                                </div>
                                <div class="flex items-center gap-3">
                                    <code class="text-[#8DBE6E] text-xs font-mono">Accept:</code>
                                    <code class="text-green-400 text-xs font-mono">application/json</code>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                            <Terminal class="w-4 h-4 text-vino" />
                            <h3 class="text-slate-900 font-medium">Referencia Rápida de Endpoints</h3>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Tipo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Método</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Ruta</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Campos Obligatorios</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="row in [
                                        { icon: MessageSquare, color: 'text-blue-500',   label: 'Texto',   method: 'POST', route: '/sendText/:instanceName',          req: 'number, text' },
                                        { icon: Video,         color: 'text-purple-500', label: 'Media',   method: 'POST', route: '/sendMedia/:instanceName',          req: 'number, mediatype, media' },
                                        { icon: Mic,           color: 'text-red-500',    label: 'Audio',   method: 'POST', route: '/sendWhatsAppAudio/:instanceName',  req: 'number, audio' },
                                        { icon: Smile,         color: 'text-yellow-500', label: 'Sticker', method: 'POST', route: '/sendSticker/:instanceName',        req: 'number, sticker' },
                                    ]" :key="row.label" class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-3.5">
                                            <div class="flex items-center gap-2 font-semibold text-slate-900">
                                                <component :is="row.icon" :class="['w-4 h-4', row.color]" /> {{ row.label }}
                                            </div>
                                        </td>
                                        <td class="px-6 py-3.5"><span class="px-2 py-0.5 bg-green-100 text-green-700 text-xs font-bold rounded-full">{{ row.method }}</span></td>
                                        <td class="px-6 py-3.5 font-mono text-xs text-slate-600">{{ row.route }}</td>
                                        <td class="px-6 py-3.5 font-mono text-xs text-slate-500">{{ row.req }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ══════ HELPER: params table ══════ -->
                <!-- (used inline in each section) -->

                <!-- ══════ sendText ══════ -->
                <section v-if="activeSection === 'sendText'" class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-blue-100 flex items-center justify-center shrink-0"><MessageSquare class="w-6 h-6 text-blue-600" /></div>
                        <div>
                            <h2 class="text-2xl text-slate-900 tracking-[-0.01em] font-normal">Enviar Texto</h2>
                            <p class="text-slate-500 text-sm mt-1">Envía un mensaje de texto plano o enriquecido con menciones y previsualización de links.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 bg-white rounded-2xl border border-gray-200 shadow-sm p-4">
                        <span class="px-3 py-1.5 bg-green-100 text-green-700 text-xs font-black rounded-lg">POST</span>
                        <code class="text-sm font-mono text-slate-700">/sendText/<span class="text-vino">:instanceName</span></code>
                        <button @click="copyCode('ep-text', '/sendText/:instanceName')" class="ml-auto flex items-center gap-1 text-xs text-gray-400 hover:text-slate-700 transition-colors">
                            <CheckCheck v-if="copiedKey === 'ep-text'" class="w-3.5 h-3.5 text-green-500" /><Copy v-else class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50"><h3 class="text-slate-800 text-sm font-medium">Parámetros del Body</h3></div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Campo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Tipo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Req.</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Descripción</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="row in textParams" :key="row.field" class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-3.5 font-mono text-xs font-semibold text-slate-800">{{ row.field }}</td>
                                        <td class="px-6 py-3.5 font-mono text-xs text-blue-600">{{ row.type }}</td>
                                        <td class="px-6 py-3.5">
                                            <span v-if="row.req" class="px-2 py-0.5 bg-red-50 text-red-600 text-xs font-bold rounded-full border border-red-100">requerido</span>
                                            <span v-else class="px-2 py-0.5 bg-gray-100 text-gray-500 text-xs font-semibold rounded-full">opcional</span>
                                        </td>
                                        <td class="px-6 py-3.5 text-slate-500 text-xs">{{ row.desc }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="grid md:grid-cols-2 gap-5">
                        <div v-for="[key, label] in [['minimal','Mínimo requerido'],['full','Ejemplo completo']]" :key="key"
                            class="bg-[#0B2E2B] rounded-2xl overflow-hidden border border-white/10 shadow-lg">
                            <div class="flex items-center justify-between px-5 py-3 border-b border-white/10 bg-white/5">
                                <span class="text-xs font-bold text-gray-400">{{ label }}</span>
                                <button @click="copyCode('text-'+key, examples.sendText[key])" class="flex items-center gap-1 text-xs text-gray-500 hover:text-white transition-colors">
                                    <CheckCheck v-if="copiedKey === 'text-'+key" class="w-3.5 h-3.5 text-green-400" /><Copy v-else class="w-3.5 h-3.5" />
                                    {{ copiedKey === 'text-'+key ? 'Copiado!' : 'Copiar' }}
                                </button>
                            </div>
                            <pre class="p-5 text-xs text-green-300 font-mono overflow-x-auto leading-relaxed">{{ examples.sendText[key] }}</pre>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 bg-blue-50 border border-blue-100 rounded-2xl p-5">
                        <Info class="w-5 h-5 text-blue-500 shrink-0 mt-0.5" />
                        <div class="text-sm text-blue-700 leading-relaxed">
                            <p class="font-bold mb-1">Sobre las menciones</p>
                            <p>Para mencionar contactos usa <code class="bg-blue-100 px-1 rounded font-mono text-xs">@{número}</code> en el texto y agrega el número al array <code class="bg-blue-100 px-1 rounded font-mono text-xs">mentioned</code>. Sin ese array, el @ aparece como texto sin mencionar a nadie.</p>
                        </div>
                    </div>
                </section>

                <!-- ══════ sendMedia ══════ -->
                <section v-if="activeSection === 'sendMedia'" class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-purple-100 flex items-center justify-center shrink-0"><Video class="w-6 h-6 text-purple-600" /></div>
                        <div>
                            <h2 class="text-2xl text-slate-900 tracking-[-0.01em] font-normal">Enviar Media</h2>
                            <p class="text-slate-500 text-sm mt-1">Envía imágenes, videos, documentos o audio con caption. Acepta URLs públicas o base64.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 bg-white rounded-2xl border border-gray-200 shadow-sm p-4">
                        <span class="px-3 py-1.5 bg-green-100 text-green-700 text-xs font-black rounded-lg">POST</span>
                        <code class="text-sm font-mono text-slate-700">/sendMedia/<span class="text-vino">:instanceName</span></code>
                        <button @click="copyCode('ep-media', '/sendMedia/:instanceName')" class="ml-auto flex items-center gap-1 text-xs text-gray-400 hover:text-slate-700 transition-colors">
                            <CheckCheck v-if="copiedKey === 'ep-media'" class="w-3.5 h-3.5 text-green-500" /><Copy v-else class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div v-for="[mt, exts] in [['image','jpg, png, webp'],['video','mp4, mov'],['document','pdf, docx, xlsx'],['audio','mp3, ogg, wav']]" :key="mt"
                            class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 text-center">
                            <span class="text-xs font-mono font-bold text-vino bg-vino-subtle px-2 py-1 rounded-lg block mb-2">{{ mt }}</span>
                            <p class="text-[11px] text-gray-400">{{ exts }}</p>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50"><h3 class="text-slate-800 text-sm font-medium">Parámetros del Body</h3></div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Campo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Tipo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Req.</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Descripción</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="row in mediaParams" :key="row.field" class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-3.5 font-mono text-xs font-semibold text-slate-800">{{ row.field }}</td>
                                        <td class="px-6 py-3.5 font-mono text-xs text-blue-600">{{ row.type }}</td>
                                        <td class="px-6 py-3.5">
                                            <span v-if="row.req" class="px-2 py-0.5 bg-red-50 text-red-600 text-xs font-bold rounded-full border border-red-100">requerido</span>
                                            <span v-else class="px-2 py-0.5 bg-gray-100 text-gray-500 text-xs font-semibold rounded-full">opcional</span>
                                        </td>
                                        <td class="px-6 py-3.5 text-slate-500 text-xs">{{ row.desc }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="grid md:grid-cols-2 gap-5">
                        <div v-for="[key, label] in [['image','Imagen'],['video','Video'],['document','Documento'],['base64','Base64 (documento)']]" :key="key"
                            class="bg-[#0B2E2B] rounded-2xl overflow-hidden border border-white/10 shadow-lg">
                            <div class="flex items-center justify-between px-5 py-3 border-b border-white/10 bg-white/5">
                                <span class="text-xs font-bold text-gray-400">{{ label }}</span>
                                <button @click="copyCode('media-'+key, examples.sendMedia[key])" class="flex items-center gap-1 text-xs text-gray-500 hover:text-white transition-colors">
                                    <CheckCheck v-if="copiedKey === 'media-'+key" class="w-3.5 h-3.5 text-green-400" /><Copy v-else class="w-3.5 h-3.5" />
                                    {{ copiedKey === 'media-'+key ? 'Copiado!' : 'Copiar' }}
                                </button>
                            </div>
                            <pre class="p-5 text-xs text-green-300 font-mono overflow-x-auto leading-relaxed">{{ examples.sendMedia[key] }}</pre>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 bg-amber-50 border border-amber-100 rounded-2xl p-5">
                        <AlertCircle class="w-5 h-5 text-amber-500 shrink-0 mt-0.5" />
                        <div class="text-sm text-amber-700 leading-relaxed">
                            <p class="font-bold mb-1">Regla importante para documentos en base64</p>
                            <p>Si envías el archivo en base64 con <code class="bg-amber-100 px-1 rounded font-mono text-xs">mediatype: "document"</code>, debes incluir el campo <code class="bg-amber-100 px-1 rounded font-mono text-xs">fileName</code> con nombre y extensión. Sin él, WhatsApp no sabrá cómo nombrar el archivo.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 bg-blue-50 border border-blue-100 rounded-2xl p-5">
                        <Info class="w-5 h-5 text-blue-500 shrink-0 mt-0.5" />
                        <div class="text-sm text-blue-700 leading-relaxed">
                            <p class="font-bold mb-1">"Enviado Correctamente" no significa "entregado"</p>
                            <p>La respuesta <code class="bg-blue-100 px-1 rounded font-mono text-xs">{ "success": true, "mensaje": "Enviado Correctamente" }</code> solo indica que el mensaje salió del servidor. Para saber si llegó, espera el webhook <code class="bg-blue-100 px-1 rounded font-mono text-xs">MESSAGES_UPDATE</code> con <code class="bg-blue-100 px-1 rounded font-mono text-xs">DELIVERY_ACK</code>. Los estados van en orden <code class="bg-blue-100 px-1 rounded font-mono text-xs">PENDING → SERVER_ACK → DELIVERY_ACK → READ</code>; si llega uno menor al que ya mostraste, ignóralo (WhatsApp a veces los manda desordenados).</p>
                        </div>
                    </div>
                </section>

                <!-- ══════ sendAudio ══════ -->
                <section v-if="activeSection === 'sendAudio'" class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-red-100 flex items-center justify-center shrink-0"><Mic class="w-6 h-6 text-red-500" /></div>
                        <div>
                            <h2 class="text-2xl text-slate-900 tracking-[-0.01em] font-normal">Enviar Audio (Nota de Voz)</h2>
                            <p class="text-slate-500 text-sm mt-1">Envía audio que aparece como nota de voz en WhatsApp. Soporta URL, base64 o multipart.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 bg-white rounded-2xl border border-gray-200 shadow-sm p-4">
                        <span class="px-3 py-1.5 bg-green-100 text-green-700 text-xs font-black rounded-lg">POST</span>
                        <code class="text-sm font-mono text-slate-700">/sendWhatsAppAudio/<span class="text-vino">:instanceName</span></code>
                        <button @click="copyCode('ep-audio', '/sendWhatsAppAudio/:instanceName')" class="ml-auto flex items-center gap-1 text-xs text-gray-400 hover:text-slate-700 transition-colors">
                            <CheckCheck v-if="copiedKey === 'ep-audio'" class="w-3.5 h-3.5 text-green-500" /><Copy v-else class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50"><h3 class="text-slate-800 text-sm font-medium">Parámetros del Body</h3></div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Campo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Tipo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Req.</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Descripción</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="row in audioParams" :key="row.field" class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-3.5 font-mono text-xs font-semibold text-slate-800">{{ row.field }}</td>
                                        <td class="px-6 py-3.5 font-mono text-xs text-blue-600">{{ row.type }}</td>
                                        <td class="px-6 py-3.5">
                                            <span v-if="row.req" class="px-2 py-0.5 bg-red-50 text-red-600 text-xs font-bold rounded-full border border-red-100">requerido</span>
                                            <span v-else class="px-2 py-0.5 bg-gray-100 text-gray-500 text-xs font-semibold rounded-full">opcional</span>
                                        </td>
                                        <td class="px-6 py-3.5 text-slate-500 text-xs">{{ row.desc }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="grid md:grid-cols-2 gap-5">
                        <div v-for="[key, label] in [['url','Por URL'],['base64','Por base64']]" :key="key"
                            class="bg-[#0B2E2B] rounded-2xl overflow-hidden border border-white/10 shadow-lg">
                            <div class="flex items-center justify-between px-5 py-3 border-b border-white/10 bg-white/5">
                                <span class="text-xs font-bold text-gray-400">{{ label }}</span>
                                <button @click="copyCode('audio-'+key, examples.sendAudio[key])" class="flex items-center gap-1 text-xs text-gray-500 hover:text-white transition-colors">
                                    <CheckCheck v-if="copiedKey === 'audio-'+key" class="w-3.5 h-3.5 text-green-400" /><Copy v-else class="w-3.5 h-3.5" />
                                    {{ copiedKey === 'audio-'+key ? 'Copiado!' : 'Copiar' }}
                                </button>
                            </div>
                            <pre class="p-5 text-xs text-green-300 font-mono overflow-x-auto leading-relaxed">{{ examples.sendAudio[key] }}</pre>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 bg-blue-50 border border-blue-100 rounded-2xl p-5">
                        <Info class="w-5 h-5 text-blue-500 shrink-0 mt-0.5" />
                        <p class="text-sm text-blue-700 leading-relaxed">
                            El audio se entrega como <strong>nota de voz</strong> (PTT) en WhatsApp, con forma de onda y duración visible. Para enviar un archivo de audio descargable, usa <code class="bg-blue-100 px-1 rounded font-mono text-xs">sendMedia</code> con <code class="bg-blue-100 px-1 rounded font-mono text-xs">mediatype: "audio"</code>.
                        </p>
                    </div>
                </section>

                <!-- ══════ sendSticker ══════ -->
                <section v-if="activeSection === 'sendSticker'" class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-yellow-100 flex items-center justify-center shrink-0"><Smile class="w-6 h-6 text-yellow-500" /></div>
                        <div>
                            <h2 class="text-2xl text-slate-900 tracking-[-0.01em] font-normal">Enviar Sticker</h2>
                            <p class="text-slate-500 text-sm mt-1">Envía un sticker animado o estático. El archivo debe estar en formato <strong>WebP</strong>.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 bg-white rounded-2xl border border-gray-200 shadow-sm p-4">
                        <span class="px-3 py-1.5 bg-green-100 text-green-700 text-xs font-black rounded-lg">POST</span>
                        <code class="text-sm font-mono text-slate-700">/sendSticker/<span class="text-vino">:instanceName</span></code>
                        <button @click="copyCode('ep-sticker', '/sendSticker/:instanceName')" class="ml-auto flex items-center gap-1 text-xs text-gray-400 hover:text-slate-700 transition-colors">
                            <CheckCheck v-if="copiedKey === 'ep-sticker'" class="w-3.5 h-3.5 text-green-500" /><Copy v-else class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50"><h3 class="text-slate-800 text-sm font-medium">Parámetros del Body</h3></div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Campo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Tipo</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Req.</th>
                                        <th class="text-left px-6 py-3 text-xs font-bold text-gray-500 uppercase">Descripción</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="row in stickerParams" :key="row.field" class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-3.5 font-mono text-xs font-semibold text-slate-800">{{ row.field }}</td>
                                        <td class="px-6 py-3.5 font-mono text-xs text-blue-600">{{ row.type }}</td>
                                        <td class="px-6 py-3.5">
                                            <span v-if="row.req" class="px-2 py-0.5 bg-red-50 text-red-600 text-xs font-bold rounded-full border border-red-100">requerido</span>
                                            <span v-else class="px-2 py-0.5 bg-gray-100 text-gray-500 text-xs font-semibold rounded-full">opcional</span>
                                        </td>
                                        <td class="px-6 py-3.5 text-slate-500 text-xs">{{ row.desc }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="grid md:grid-cols-2 gap-5">
                        <div v-for="[key, label] in [['minimal','Básico'],['quoted','Con cita']]" :key="key"
                            class="bg-[#0B2E2B] rounded-2xl overflow-hidden border border-white/10 shadow-lg">
                            <div class="flex items-center justify-between px-5 py-3 border-b border-white/10 bg-white/5">
                                <span class="text-xs font-bold text-gray-400">{{ label }}</span>
                                <button @click="copyCode('sticker-'+key, examples.sendSticker[key])" class="flex items-center gap-1 text-xs text-gray-500 hover:text-white transition-colors">
                                    <CheckCheck v-if="copiedKey === 'sticker-'+key" class="w-3.5 h-3.5 text-green-400" /><Copy v-else class="w-3.5 h-3.5" />
                                    {{ copiedKey === 'sticker-'+key ? 'Copiado!' : 'Copiar' }}
                                </button>
                            </div>
                            <pre class="p-5 text-xs text-green-300 font-mono overflow-x-auto leading-relaxed">{{ examples.sendSticker[key] }}</pre>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 bg-yellow-50 border border-yellow-100 rounded-2xl p-5">
                        <AlertCircle class="w-5 h-5 text-yellow-500 shrink-0 mt-0.5" />
                        <p class="text-sm text-yellow-700 leading-relaxed">
                            Los stickers deben estar en formato <strong>WebP</strong>. Para stickers animados usa WebP animado. Tamaño máximo recomendado: <strong>100 KB</strong>, dimensiones <strong>512×512 px</strong>.
                        </p>
                    </div>
                </section>

                <!-- ══════ Attributes ══════ -->
                <section v-if="activeSection === 'attributes'" class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-vino-subtle flex items-center justify-center shrink-0"><Settings class="w-6 h-6 text-vino" /></div>
                        <div>
                            <h2 class="text-2xl text-slate-900 tracking-[-0.01em] font-normal">Atributos Comunes</h2>
                            <p class="text-slate-500 text-sm mt-1">Campos opcionales disponibles en todos los endpoints de envío.</p>
                        </div>
                    </div>

                    <!-- quoted -->
                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50 flex items-center gap-2">
                            <Hash class="w-4 h-4 text-vino" />
                            <h3 class="text-slate-800 text-sm font-medium">Estructura del objeto <code class="font-mono text-vino">quoted</code></h3>
                        </div>
                        <div class="p-6 grid md:grid-cols-2 gap-6">
                            <div>
                                <p class="text-sm text-slate-500 leading-relaxed mb-4">El campo <code class="bg-slate-100 px-1.5 py-0.5 rounded text-xs font-mono">quoted</code> permite citar un mensaje previo. Necesitas el ID del mensaje que deseas citar.</p>
                                <div class="space-y-3 text-sm">
                                    <div v-for="[field, desc] in [
                                        ['key.id', 'ID del mensaje a citar. Lo obtienes del webhook de mensajes recibidos.'],
                                        ['key.fromMe', 'Opcional. true si el mensaje fue enviado por ti.'],
                                        ['key.remoteJid', 'Opcional. JID del chat donde estaba el mensaje.'],
                                    ]" :key="field" class="flex items-start gap-3">
                                        <code class="font-mono text-xs bg-slate-100 px-2 py-1 rounded text-slate-700 shrink-0">{{ field }}</code>
                                        <p class="text-slate-500 text-xs mt-1">{{ desc }}</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-[#0B2E2B] rounded-xl overflow-hidden border border-white/10">
                                <div class="flex items-center justify-between px-4 py-2.5 border-b border-white/10 bg-white/5">
                                    <span class="text-xs font-bold text-gray-400">Ejemplo</span>
                                    <button @click="copyCode('quoted-ex', quotedExample)" class="flex items-center gap-1 text-xs text-gray-500 hover:text-white transition-colors">
                                        <CheckCheck v-if="copiedKey === 'quoted-ex'" class="w-3.5 h-3.5 text-green-400" /><Copy v-else class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <pre class="p-4 text-xs text-green-300 font-mono leading-relaxed">{
  "quoted": {
    "key": {
      "id": "3EB0A123456789ABCDEF",
      "fromMe": false,
      "remoteJid": "5219991234567@s.whatsapp.net"
    }
  }
}</pre>
                            </div>
                        </div>
                    </div>

                    <!-- delay -->
                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-9 h-9 rounded-xl bg-purple-50 flex items-center justify-center"><Zap class="w-5 h-5 text-purple-500" /></div>
                            <h3 class="text-slate-900 font-medium">Campo <code class="font-mono text-purple-600">delay</code></h3>
                        </div>
                        <p class="text-sm text-slate-500 leading-relaxed mb-4">Milisegundos de espera antes de enviar el mensaje. Útil para simular escritura humana y evitar bloqueos anti-spam.</p>
                        <div class="grid sm:grid-cols-3 gap-3">
                            <div v-for="[val, label] in [[0,'Sin delay'],[1000,'1 segundo'],[3000,'3 segundos']]" :key="val"
                                class="bg-gray-50 rounded-xl p-3 text-center border border-gray-100">
                                <code class="text-lg font-black text-slate-800 block">{{ val }}</code>
                                <span class="text-xs text-gray-400">{{ label }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- mentioned -->
                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-9 h-9 rounded-xl bg-green-50 flex items-center justify-center"><Hash class="w-5 h-5 text-green-600" /></div>
                            <h3 class="text-slate-900 font-medium">Campo <code class="font-mono text-green-600">mentioned</code></h3>
                        </div>
                        <p class="text-sm text-slate-500 leading-relaxed mb-4">Array de números que serán etiquetados como menciones. El número en el texto debe coincidir con el del array para que WhatsApp lo enlace correctamente.</p>
                        <div class="bg-[#0B2E2B] rounded-xl p-4">
                            <pre class="text-xs text-green-300 font-mono leading-relaxed">{
  "text": "Hola @5219991234567 y @5219998887766",
  "mentioned": [
    "5219991234567",
    "5219998887766"
  ]
}</pre>
                        </div>
                    </div>
                </section>

            </main>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
pre {
    scrollbar-width: thin;
    scrollbar-color: rgba(134,193,255,0.3) transparent;
}
pre::-webkit-scrollbar { height: 4px; }
pre::-webkit-scrollbar-track { background: transparent; }
pre::-webkit-scrollbar-thumb { background: rgba(134,193,255,0.4); border-radius: 2px; }
</style>
