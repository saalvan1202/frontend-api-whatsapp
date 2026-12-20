<template>
    <div class="relative border-t border-border bg-card">
        <!-- Respuesta a un mensaje -->
        <div v-if="citado" class="flex items-center gap-3 border-b border-border px-4 py-2">
            <div class="min-w-0 flex-1 rounded-lg border-l-4 border-vino bg-surface px-3 py-1.5">
                <p class="text-xs font-semibold text-vino">{{ citado.deMi ? 'Tú' : citado.autor || 'Contacto' }}</p>
                <p class="truncate text-xs text-ink/70">{{ citado.vista }}</p>
            </div>
            <button type="button" class="rounded-full p-1 text-ink/50 hover:bg-surface hover:text-ink" title="Cancelar" @click="$emit('cancelarCita')">
                <X class="size-4" />
            </button>
        </div>

        <!-- Archivo elegido: vista previa con leyenda -->
        <div v-if="archivo" class="flex items-center gap-3 border-b border-border px-4 py-3">
            <img v-if="archivo.preview" :src="archivo.preview" alt="" class="size-16 rounded-lg object-cover" />
            <div v-else class="flex size-16 items-center justify-center rounded-lg bg-vino-subtle text-vino"><FileText class="size-7" /></div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-ink">{{ archivo.file.name }}</p>
                <p class="text-xs text-ink/60">{{ tamanoArchivo(archivo.file.size) }} · escribe una leyenda (opcional)</p>
            </div>
            <button type="button" class="rounded-full p-1 text-ink/50 hover:bg-surface hover:text-ink" title="Quitar" @click="quitarArchivo">
                <X class="size-4" />
            </button>
        </div>

        <!-- Panel de emojis -->
        <div v-if="panel === 'emojis'" class="absolute bottom-full left-2 z-20 mb-2 w-80 rounded-2xl border border-border bg-card p-2 shadow-navy">
            <div class="grid max-h-56 grid-cols-8 gap-0.5 overflow-y-auto">
                <button
                    v-for="e in EMOJIS"
                    :key="e"
                    type="button"
                    class="rounded-lg p-1 text-xl leading-none hover:bg-surface"
                    @click="insertarEmoji(e)"
                >{{ e }}</button>
            </div>
        </div>

        <!-- Panel de stickers -->
        <div v-if="panel === 'stickers'" class="absolute bottom-full left-2 z-20 mb-2 w-[22rem] max-w-[calc(100vw-1rem)] rounded-2xl border border-border bg-card shadow-navy">
            <div class="flex items-center gap-1 border-b border-border p-2">
                <button
                    v-for="t in [['propios', 'Mis stickers'], ['recientes', 'Recientes']]"
                    :key="t[0]"
                    type="button"
                    class="rounded-lg px-3 py-1 text-xs font-semibold transition"
                    :class="tabStickers === t[0] ? 'bg-vino-subtle text-vino' : 'text-ink/60 hover:bg-surface'"
                    @click="tabStickers = t[0]"
                >{{ t[1] }}</button>
                <label class="ml-auto flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-vino hover:bg-vino-subtle" title="Agregar a mis stickers">
                    <Plus class="size-3.5" /> Subir
                    <input type="file" accept="image/webp,image/png,image/jpeg,image/gif" class="hidden" @change="subirSticker" />
                </label>
            </div>
            <div class="h-64 overflow-y-auto p-2">
                <p v-if="cargandoStickers" class="py-10 text-center text-xs text-ink/50">Cargando stickers…</p>
                <p v-else-if="!stickers[tabStickers].length" class="px-4 py-10 text-center text-xs text-ink/50">
                    {{ tabStickers === 'propios'
                        ? 'Aún no tienes stickers guardados. Súbelos aquí o guárdalos desde un chat (pasa el mouse sobre un sticker).'
                        : 'No hay stickers recientes en tus chats.' }}
                </p>
                <div v-else class="grid grid-cols-4 gap-1">
                    <div v-for="s in stickers[tabStickers]" :key="s.id" class="group/st relative">
                        <button type="button" class="block w-full rounded-lg p-1 hover:bg-surface" @click="enviarSticker(s)">
                            <img :src="s.url" alt="" loading="lazy" class="aspect-square w-full object-contain" />
                        </button>
                        <button
                            v-if="tabStickers === 'propios'"
                            type="button"
                            class="absolute right-0 top-0 hidden rounded-full bg-card p-0.5 text-ink/60 shadow ring-1 ring-border hover:text-red-600 group-hover/st:block"
                            title="Quitar de mis stickers"
                            @click="eliminarSticker(s)"
                        ><X class="size-3" /></button>
                        <button
                            v-else
                            type="button"
                            class="absolute right-0 top-0 hidden rounded-full bg-card p-0.5 text-ink/60 shadow ring-1 ring-border hover:text-vino group-hover/st:block"
                            title="Guardar en mis stickers"
                            @click="guardarReciente(s)"
                        ><BookmarkPlus class="size-3" /></button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Menú de adjuntos -->
        <div v-if="panel === 'adjuntos'" class="absolute bottom-full left-12 z-20 mb-2 w-52 rounded-2xl border border-border bg-card p-1.5 shadow-navy">
            <button v-for="op in adjuntos" :key="op.texto" type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm text-ink hover:bg-surface" @click="op.accion">
                <span class="flex size-8 items-center justify-center rounded-full text-white" :class="op.color"><component :is="op.icono" class="size-4" /></span>
                {{ op.texto }}
            </button>
        </div>

        <input ref="inputMedia" type="file" accept="image/*,video/*" class="hidden" @change="elegirArchivo" />
        <input ref="inputDocumento" type="file" class="hidden" @change="elegirArchivo" />

        <!-- Barra de escritura -->
        <div class="flex items-end gap-1 px-2 py-2 sm:px-3">
            <template v-if="!grabando">
                <button type="button" class="boton" :class="{ 'text-vino': panel === 'emojis' }" title="Emojis" @click="alternar('emojis')"><Smile class="size-5" /></button>
                <button type="button" class="boton" :class="{ 'text-vino': panel === 'adjuntos' }" title="Adjuntar" @click="alternar('adjuntos')"><Paperclip class="size-5" /></button>
                <button v-if="!esInstagram" type="button" class="boton" :class="{ 'text-vino': panel === 'stickers' }" title="Stickers" @click="abrirStickers"><Sticker class="size-5" /></button>

                <textarea
                    ref="campo"
                    v-model="texto"
                    rows="1"
                    :placeholder="archivo ? 'Leyenda (opcional)' : 'Escribe un mensaje'"
                    class="max-h-36 min-h-10 flex-1 resize-none rounded-2xl border-0 bg-surface px-4 py-2.5 text-sm text-ink placeholder:text-ink/40 focus:ring-2 focus:ring-vino/30"
                    @keydown.enter.exact.prevent="enviarTexto"
                    @input="ajustarAltura"
                    @focus="panel = null"
                ></textarea>

                <button
                    v-if="texto.trim() || archivo"
                    type="button"
                    class="flex size-10 shrink-0 items-center justify-center rounded-full bg-vino text-white shadow-cta transition hover:bg-vino-hover disabled:opacity-50"
                    :disabled="enviando"
                    title="Enviar"
                    @click="enviarTexto"
                >
                    <Loader2 v-if="enviando" class="size-5 animate-spin" />
                    <SendHorizontal v-else class="size-5" />
                </button>
                <button
                    v-else-if="!esInstagram"
                    type="button"
                    class="flex size-10 shrink-0 items-center justify-center rounded-full bg-vino text-white shadow-cta transition hover:bg-vino-hover"
                    title="Grabar nota de voz"
                    @click="empezarGrabacion"
                >
                    <Mic class="size-5" />
                </button>
            </template>

            <!-- Grabando nota de voz -->
            <template v-else>
                <button type="button" class="boton hover:!text-red-600" title="Descartar" @click="detenerGrabacion(false)"><Trash2 class="size-5" /></button>
                <div class="flex h-10 flex-1 items-center gap-2 rounded-2xl bg-surface px-4 text-sm text-ink">
                    <span class="size-2.5 animate-pulse rounded-full bg-red-500"></span>
                    Grabando… <span class="tabular-nums">{{ duracion }}</span>
                </div>
                <button
                    type="button"
                    class="flex size-10 shrink-0 items-center justify-center rounded-full bg-vino text-white shadow-cta hover:bg-vino-hover"
                    title="Enviar nota de voz"
                    @click="detenerGrabacion(true)"
                >
                    <SendHorizontal class="size-5" />
                </button>
            </template>
        </div>

        <!-- Modal: ubicación -->
        <Modal :show="modal === 'ubicacion'" max-width="md" @close="modal = null">
            <form class="space-y-3 p-6" @submit.prevent="enviarUbicacion">
                <h3 class="text-lg text-ink font-medium">Enviar ubicación</h3>
                <button type="button" class="flex w-full items-center justify-center gap-2 rounded-xl border border-border py-2 text-sm font-semibold text-vino hover:bg-vino-subtle" @click="miUbicacion">
                    <LocateFixed class="size-4" /> {{ buscandoUbicacion ? 'Buscando…' : 'Usar mi ubicación actual' }}
                </button>
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-xs text-ink/70">Latitud<input v-model="ubicacion.lat" required type="number" step="any" class="campo" /></label>
                    <label class="text-xs text-ink/70">Longitud<input v-model="ubicacion.lng" required type="number" step="any" class="campo" /></label>
                </div>
                <label class="block text-xs text-ink/70">Nombre del lugar<input v-model="ubicacion.lugar" class="campo" placeholder="Ej: Oficina" /></label>
                <label class="block text-xs text-ink/70">Dirección<input v-model="ubicacion.direccion" class="campo" placeholder="Opcional" /></label>
                <p v-if="errorModal" class="text-xs text-red-600">{{ errorModal }}</p>
                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modal = null">Cancelar</SecondaryButton>
                    <PrimaryButton>Enviar</PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- Modal: contacto -->
        <Modal :show="modal === 'contacto'" max-width="md" @close="modal = null">
            <form class="space-y-3 p-6" @submit.prevent="enviarContacto">
                <h3 class="text-lg text-ink font-medium">Compartir contacto</h3>
                <input v-model="buscarContacto" class="campo" placeholder="Buscar en mis contactos…" />
                <div class="max-h-48 overflow-y-auto rounded-xl border border-border">
                    <button
                        v-for="c in contactosFiltrados"
                        :key="c.jid"
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-surface"
                        :class="{ 'bg-vino-subtle': contacto.numero === c.numero }"
                        @click="contacto = { nombre: c.nombre || `+${c.numero}`, numero: c.numero }"
                    >
                        <span class="truncate text-ink">{{ c.nombre || 'Sin nombre' }}</span>
                        <span class="shrink-0 text-xs tabular-nums text-ink/60">+{{ c.numero }}</span>
                    </button>
                    <p v-if="!contactosFiltrados.length" class="p-3 text-center text-xs text-ink/50">Sin resultados</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-xs text-ink/70">Nombre<input v-model="contacto.nombre" required class="campo" /></label>
                    <label class="text-xs text-ink/70">Número (con código de país)<input v-model="contacto.numero" required class="campo" placeholder="51999999999" /></label>
                </div>
                <p v-if="errorModal" class="text-xs text-red-600">{{ errorModal }}</p>
                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modal = null">Cancelar</SecondaryButton>
                    <PrimaryButton>Enviar</PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- Modal: encuesta -->
        <Modal :show="modal === 'encuesta'" max-width="md" @close="modal = null">
            <form class="space-y-3 p-6" @submit.prevent="enviarEncuesta">
                <h3 class="text-lg text-ink font-medium">Crear encuesta</h3>
                <label class="block text-xs text-ink/70">Pregunta<input v-model="encuesta.pregunta" required class="campo" placeholder="¿Qué día te queda mejor?" /></label>
                <div class="space-y-2">
                    <div v-for="(op, i) in encuesta.opciones" :key="i" class="flex items-center gap-2">
                        <input v-model="encuesta.opciones[i]" class="campo !mt-0" :placeholder="`Opción ${i + 1}`" />
                        <button v-if="encuesta.opciones.length > 2" type="button" class="text-ink/50 hover:text-red-600" @click="encuesta.opciones.splice(i, 1)"><X class="size-4" /></button>
                    </div>
                    <button v-if="encuesta.opciones.length < 12" type="button" class="text-xs font-semibold text-vino hover:underline" @click="encuesta.opciones.push('')">+ Agregar opción</button>
                </div>
                <p v-if="errorModal" class="text-xs text-red-600">{{ errorModal }}</p>
                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modal = null">Cancelar</SecondaryButton>
                    <PrimaryButton>Enviar</PrimaryButton>
                </div>
            </form>
        </Modal>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import axios from 'axios';
import {
    BarChart3, BookmarkPlus, Contact, FileText, Image as ImageIcon, Loader2, LocateFixed, MapPin, Mic, Paperclip, Plus,
    SendHorizontal, Smile, Sticker, Trash2, X,
} from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { EMOJIS, normalizar, tamanoArchivo } from './util';

const props = defineProps({
    instancia: { type: String, required: true },
    jid: { type: String, required: true },
    citado: { type: Object, default: null },
    contactos: { type: Array, default: () => [] },
    enviando: { type: Boolean, default: false },
    // Instagram solo permite texto, fotos, videos y archivos (sin stickers, notas de voz, ubicación, contacto ni encuestas).
    canal: { type: String, default: 'whatsapp' },
});
const esInstagram = computed(() => props.canal === 'instagram');

// enviar: (datos, vista) → datos para el backend; vista = mensaje provisional para mostrar al instante.
const emit = defineEmits(['enviar', 'cancelarCita', 'error']);

const texto = ref('');
const campo = ref(null);
const panel = ref(null); // emojis | stickers | adjuntos
const modal = ref(null); // ubicacion | contacto | encuesta
const errorModal = ref('');
const archivo = ref(null); // { file, preview }
const inputMedia = ref(null);
const inputDocumento = ref(null);

// Al cambiar de chat se limpia lo que estaba a medio escribir.
watch(() => props.jid, () => {
    texto.value = '';
    quitarArchivo();
    panel.value = null;
    nextTick(ajustarAltura);
});

const alternar = (p) => { panel.value = panel.value === p ? null : p; };

const ajustarAltura = () => {
    const el = campo.value;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 144)}px`;
};

const insertarEmoji = (e) => {
    const el = campo.value;
    const pos = el?.selectionStart ?? texto.value.length;
    texto.value = texto.value.slice(0, pos) + e + texto.value.slice(pos);
    nextTick(() => {
        el?.focus();
        el?.setSelectionRange(pos + e.length, pos + e.length);
    });
};

// ───── Texto y archivos ─────

const enviarTexto = () => {
    if (props.enviando) return;

    if (archivo.value) {
        const f = archivo.value.file;
        const tipo = f.type.startsWith('image/') && f.type !== 'image/gif' ? 'imagen'
            : f.type.startsWith('video/') ? 'video'
            : f.type.startsWith('audio/') ? 'audio' : 'documento';
        emit('enviar', { tipo: 'archivo', archivo: f, texto: texto.value.trim() }, {
            tipo, texto: texto.value.trim() || null, media: true, mime: f.type, archivo: f.name,
            urlLocal: URL.createObjectURL(f), extra: { bytes: f.size },
        });
        texto.value = '';
        archivo.value = null;
    } else if (texto.value.trim()) {
        emit('enviar', { tipo: 'texto', texto: texto.value }, { tipo: 'texto', texto: texto.value });
        texto.value = '';
    }
    nextTick(ajustarAltura);
};

const elegirArchivo = (e) => {
    const f = e.target.files?.[0];
    e.target.value = '';
    if (!f) return;
    if (f.size > 64 * 1024 * 1024) {
        emit('error', 'El archivo supera los 64 MB que permite WhatsApp.');
        return;
    }
    quitarArchivo();
    archivo.value = { file: f, preview: f.type.startsWith('image/') ? URL.createObjectURL(f) : null };
    panel.value = null;
    nextTick(() => campo.value?.focus());
};

const quitarArchivo = () => {
    if (archivo.value?.preview) URL.revokeObjectURL(archivo.value.preview);
    archivo.value = null;
};

const abrirModal = (nombre) => {
    panel.value = null;
    errorModal.value = '';
    modal.value = nombre;
};

const adjuntos = computed(() => [
    { texto: 'Fotos y videos', icono: ImageIcon, color: 'bg-sky-500', accion: () => inputMedia.value.click(), ig: true },
    { texto: 'Documento', icono: FileText, color: 'bg-violet-500', accion: () => inputDocumento.value.click(), ig: true },
    { texto: 'Ubicación', icono: MapPin, color: 'bg-emerald-500', accion: () => abrirModal('ubicacion') },
    { texto: 'Contacto', icono: Contact, color: 'bg-amber-500', accion: () => abrirModal('contacto') },
    { texto: 'Encuesta', icono: BarChart3, color: 'bg-rose-500', accion: () => abrirModal('encuesta') },
].filter((op) => !esInstagram.value || op.ig));

// ───── Ubicación ─────

const ubicacion = reactive({ lat: '', lng: '', lugar: '', direccion: '' });
const buscandoUbicacion = ref(false);

const miUbicacion = () => {
    if (!navigator.geolocation) {
        errorModal.value = 'Tu navegador no permite obtener la ubicación.';
        return;
    }
    buscandoUbicacion.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            ubicacion.lat = pos.coords.latitude.toFixed(6);
            ubicacion.lng = pos.coords.longitude.toFixed(6);
            buscandoUbicacion.value = false;
        },
        () => {
            errorModal.value = 'No se pudo obtener tu ubicación (revisa el permiso del navegador).';
            buscandoUbicacion.value = false;
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
};

const enviarUbicacion = () => {
    const { lat, lng, lugar, direccion } = ubicacion;
    emit('enviar', { tipo: 'ubicacion', lat, lng, lugar, direccion }, {
        tipo: 'ubicacion', extra: { lat: Number(lat), lng: Number(lng), nombre: lugar || 'Ubicación', direccion },
    });
    modal.value = null;
};

// ───── Contacto ─────

const contacto = reactive({ nombre: '', numero: '' });
const buscarContacto = ref('');

const contactosFiltrados = computed(() => {
    const q = normalizar(buscarContacto.value);
    return props.contactos
        .filter((c) => c.numero && (!q || normalizar(c.nombre).includes(q) || c.numero.includes(q)))
        .slice(0, 50);
});

const enviarContacto = () => {
    const numero = String(contacto.numero).replace(/\D/g, '');
    if (numero.length < 8) {
        errorModal.value = 'Escribe el número con código de país.';
        return;
    }
    emit('enviar', { tipo: 'contacto', contactoNombre: contacto.nombre, contactoNumero: numero }, {
        tipo: 'contacto', extra: { nombre: contacto.nombre, numero },
    });
    modal.value = null;
    contacto.nombre = '';
    contacto.numero = '';
};

// ───── Encuesta ─────

const encuesta = reactive({ pregunta: '', opciones: ['', ''] });

const enviarEncuesta = () => {
    const opciones = encuesta.opciones.map((o) => o.trim()).filter(Boolean);
    if (opciones.length < 2) {
        errorModal.value = 'La encuesta necesita al menos 2 opciones.';
        return;
    }
    emit('enviar', { tipo: 'encuesta', texto: encuesta.pregunta, opciones }, {
        tipo: 'encuesta', extra: { pregunta: encuesta.pregunta, opciones },
    });
    modal.value = null;
    encuesta.pregunta = '';
    encuesta.opciones = ['', ''];
};

// ───── Stickers ─────

const stickers = reactive({ propios: [], recientes: [] });
const tabStickers = ref('propios');
const cargandoStickers = ref(false);

const cargarStickers = async () => {
    cargandoStickers.value = true;
    try {
        const { data } = await axios.get(route('chat.stickers', props.instancia), { silent: true });
        stickers.propios = data.propios;
        stickers.recientes = data.recientes;
        if (!stickers.propios.length && stickers.recientes.length && tabStickers.value === 'propios') {
            tabStickers.value = 'recientes';
        }
    } catch {
        emit('error', 'No se pudieron cargar los stickers.');
    } finally {
        cargandoStickers.value = false;
    }
};

const abrirStickers = () => {
    alternar('stickers');
    if (panel.value === 'stickers') cargarStickers();
};

const enviarSticker = (s) => {
    emit('enviar', { tipo: 'sticker', sticker: s.id }, { tipo: 'sticker', media: true, mime: 'image/webp', urlLocal: s.url });
    panel.value = null;
};

const subirSticker = async (e) => {
    const f = e.target.files?.[0];
    e.target.value = '';
    if (!f) return;
    const datos = new FormData();
    datos.append('archivo', f);
    try {
        await axios.post(route('chat.stickers.guardar', props.instancia), datos, { silent: true });
        tabStickers.value = 'propios';
        await cargarStickers();
    } catch (err) {
        emit('error', err.response?.data?.message || 'No se pudo subir el sticker (máx. 2 MB, webp/png/jpg/gif).');
    }
};

const guardarReciente = async (s) => {
    try {
        await axios.post(route('chat.stickers.guardar', props.instancia), { mensaje: s.id.split(':')[1] }, { silent: true });
        await cargarStickers();
        tabStickers.value = 'propios';
    } catch {
        emit('error', 'No se pudo guardar el sticker.');
    }
};

const eliminarSticker = async (s) => {
    try {
        await axios.delete(route('chat.stickers.eliminar', s.id.split(':')[1]), { silent: true });
        stickers.propios = stickers.propios.filter((x) => x.id !== s.id);
    } catch {
        emit('error', 'No se pudo quitar el sticker.');
    }
};

defineExpose({ cargarStickers });

// ───── Nota de voz ─────

const grabando = ref(false);
const segundos = ref(0);
let grabadora = null;
let trozos = [];
let reloj = null;

const duracion = computed(() => `${Math.floor(segundos.value / 60)}:${String(segundos.value % 60).padStart(2, '0')}`);

const empezarGrabacion = async () => {
    panel.value = null;
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const mime = ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/webm'].find((t) => MediaRecorder.isTypeSupported(t)) || '';
        grabadora = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
        trozos = [];
        grabadora.ondataavailable = (e) => e.data.size && trozos.push(e.data);
        grabadora.start();
        grabando.value = true;
        segundos.value = 0;
        reloj = setInterval(() => segundos.value++, 1000);
    } catch {
        emit('error', 'No se pudo usar el micrófono (revisa el permiso del navegador).');
    }
};

const detenerGrabacion = (enviar) => {
    if (!grabadora) return;
    clearInterval(reloj);
    grabadora.onstop = () => {
        grabadora.stream.getTracks().forEach((t) => t.stop());
        if (enviar && trozos.length) {
            const tipo = grabadora.mimeType || 'audio/webm';
            const blob = new Blob(trozos, { type: tipo });
            const archivoAudio = new File([blob], `nota-de-voz.${tipo.includes('ogg') ? 'ogg' : 'webm'}`, { type: tipo });
            emit('enviar', { tipo: 'audio', archivo: archivoAudio }, {
                tipo: 'audio', media: true, mime: tipo, urlLocal: URL.createObjectURL(blob), extra: { notaDeVoz: true },
            });
        }
        grabadora = null;
    };
    grabadora.stop();
    grabando.value = false;
};

onBeforeUnmount(() => {
    if (grabadora) detenerGrabacion(false);
    quitarArchivo();
});
</script>

<style scoped>
.boton {
    @apply flex size-10 shrink-0 items-center justify-center rounded-full text-ink/60 transition hover:bg-surface hover:text-ink;
}
.campo {
    @apply mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30;
}
</style>
