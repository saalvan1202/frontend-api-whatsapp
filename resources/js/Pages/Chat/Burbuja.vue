<template>
    <div class="group flex px-3 sm:px-6" :class="m.deMi ? 'justify-end' : 'justify-start'">
        <div class="relative max-w-[85%] sm:max-w-[65%]" :class="{ 'mt-2': mostrarAutor }">
            <!-- Acciones al pasar el mouse -->
            <div
                class="absolute top-1 z-10 hidden items-center gap-0.5 rounded-full border border-border bg-card px-1 py-0.5 shadow-soft group-hover:flex"
                :class="m.deMi ? 'right-full mr-1' : 'left-full ml-1'"
            >
                <button
                    v-for="e in EMOJIS_REACCION"
                    :key="e"
                    type="button"
                    class="rounded-full px-1 text-base leading-none transition hover:scale-125"
                    :title="`Reaccionar ${e}`"
                    @click="$emit('reaccionar', e)"
                >{{ e }}</button>
                <button type="button" class="rounded-full p-1 text-ink/60 hover:text-vino" title="Responder" @click="$emit('responder')">
                    <Reply class="size-4" />
                </button>
                <button
                    v-if="m.tipo === 'sticker'"
                    type="button"
                    class="rounded-full p-1 text-ink/60 hover:text-vino"
                    title="Guardar en mis stickers"
                    @click="$emit('guardarSticker')"
                >
                    <BookmarkPlus class="size-4" />
                </button>
            </div>

            <!-- Sticker: sin burbuja -->
            <div v-if="m.tipo === 'sticker'" class="py-1">
                <img :src="mediaUrl" alt="Sticker" loading="lazy" class="size-32 object-contain" @error="falloMedia = true" />
                <p class="mt-0.5 text-[10px] text-ink/50" :class="m.deMi ? 'text-right' : ''">{{ horaMensaje(m.hora) }}</p>
            </div>

            <div
                v-else
                class="rounded-2xl px-3 py-2 text-sm shadow-sm"
                :class="m.deMi
                    ? 'rounded-tr-md bg-vino text-white'
                    : 'rounded-tl-md bg-card text-ink ring-1 ring-border'"
            >
                <p v-if="mostrarAutor" class="mb-0.5 text-xs font-semibold" :class="m.deMi ? 'text-white/80' : 'text-vino'">
                    {{ m.autor || 'Participante' }}
                </p>

                <!-- Mensaje citado -->
                <div
                    v-if="m.citado"
                    class="mb-1.5 rounded-lg border-l-4 px-2 py-1 text-xs"
                    :class="m.deMi ? 'border-white/60 bg-white/15 text-white/85' : 'border-vino/60 bg-surface text-ink/70'"
                >
                    <p class="line-clamp-2">{{ m.citado }}</p>
                </div>

                <!-- Imagen -->
                <template v-if="m.tipo === 'imagen'">
                    <button v-if="!falloMedia" type="button" class="-mx-1 -mt-1 block overflow-hidden rounded-xl" @click="$emit('verImagen', mediaUrl)">
                        <img :src="mediaUrl" alt="Imagen" loading="lazy" class="max-h-80 min-h-24 w-full min-w-48 bg-black/5 object-cover" @error="falloMedia = true" />
                    </button>
                    <p v-else class="italic opacity-70">📷 Imagen no disponible</p>
                </template>

                <!-- Video -->
                <template v-else-if="m.tipo === 'video'">
                    <video
                        v-if="!falloMedia"
                        :src="mediaUrl"
                        controls
                        preload="metadata"
                        :loop="m.extra?.gif"
                        class="-mx-1 -mt-1 bg-black"
                        :class="m.extra?.circular ? 'size-56 rounded-full object-cover' : 'max-h-80 w-full min-w-48 rounded-xl'"
                        @error="falloMedia = true"
                    ></video>
                    <p v-else class="italic opacity-70">🎥 Video no disponible</p>
                </template>

                <!-- Audio -->
                <div v-else-if="m.tipo === 'audio'" class="flex items-center gap-2">
                    <Mic v-if="m.extra?.notaDeVoz" class="size-4 shrink-0 opacity-70" />
                    <audio :src="mediaUrl" controls preload="none" class="h-10 w-60 max-w-full"></audio>
                </div>

                <!-- Documento -->
                <a
                    v-else-if="m.tipo === 'documento'"
                    :href="`${mediaUrl}?descargar=1`"
                    class="-mx-1 flex items-center gap-3 rounded-xl p-2 transition"
                    :class="m.deMi ? 'bg-white/15 hover:bg-white/25' : 'bg-surface hover:bg-surface-2'"
                >
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-lg" :class="m.deMi ? 'bg-white/20' : 'bg-vino-subtle text-vino'">
                        <FileText class="size-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ m.archivo || 'Documento' }}</p>
                        <p class="text-xs opacity-70">{{ extension }}{{ m.extra?.bytes ? ' · ' + tamanoArchivo(m.extra.bytes) : '' }}{{ m.extra?.paginas ? ` · ${m.extra.paginas} pág.` : '' }}</p>
                    </div>
                    <Download class="size-4 shrink-0 opacity-70" />
                </a>

                <!-- Ubicación -->
                <a
                    v-else-if="m.tipo === 'ubicacion'"
                    :href="`https://www.google.com/maps?q=${m.extra?.lat},${m.extra?.lng}`"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="-mx-1 block overflow-hidden rounded-xl"
                    :class="m.deMi ? 'bg-white/15' : 'bg-surface'"
                >
                    <iframe
                        :src="mapaUrl"
                        class="pointer-events-none h-36 w-64 max-w-full border-0"
                        loading="lazy"
                        title="Mapa"
                    ></iframe>
                    <div class="flex items-start gap-2 p-2">
                        <MapPin class="mt-0.5 size-4 shrink-0" />
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ m.extra?.nombre || 'Ubicación' }}</p>
                            <p v-if="m.extra?.direccion" class="truncate text-xs opacity-70">{{ m.extra.direccion }}</p>
                        </div>
                    </div>
                </a>

                <!-- Contacto -->
                <div v-else-if="m.tipo === 'contacto'" class="-mx-1 min-w-52 rounded-xl p-2" :class="m.deMi ? 'bg-white/15' : 'bg-surface'">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 items-center justify-center rounded-full" :class="m.deMi ? 'bg-white/20' : 'bg-vino-subtle text-vino'">
                            <UserRound class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ m.extra?.nombre || 'Contacto' }}</p>
                            <p v-if="m.extra?.numero" class="text-xs tabular-nums opacity-70">+{{ m.extra.numero }}</p>
                        </div>
                    </div>
                    <button
                        v-if="m.extra?.numero"
                        type="button"
                        class="mt-2 w-full rounded-lg py-1 text-xs font-semibold transition"
                        :class="m.deMi ? 'bg-white/20 hover:bg-white/30' : 'bg-card text-vino ring-1 ring-border hover:bg-vino-subtle'"
                        @click="$emit('abrirChat', { jid: `${m.extra.numero}@s.whatsapp.net`, nombre: m.extra.nombre })"
                    >
                        Enviar mensaje
                    </button>
                </div>

                <!-- Encuesta -->
                <div v-else-if="m.tipo === 'encuesta'" class="min-w-52">
                    <p class="mb-1.5 flex items-center gap-1.5 font-semibold"><BarChart3 class="size-4" /> {{ m.extra?.pregunta }}</p>
                    <div
                        v-for="(op, i) in m.extra?.opciones || []"
                        :key="i"
                        class="mb-1 rounded-lg px-2 py-1 text-xs"
                        :class="m.deMi ? 'bg-white/15' : 'bg-surface'"
                    >{{ op }}</div>
                </div>

                <!-- Texto (también leyenda de imagen, video o documento) -->
                <p
                    v-if="m.texto && m.tipo !== 'encuesta'"
                    class="whitespace-pre-wrap break-words"
                    :class="{ 'mt-1.5': m.media, 'italic opacity-80': m.tipo === 'otro' }"
                    v-html="formatoWhatsapp(m.texto)"
                ></p>
                <p v-else-if="m.tipo === 'otro'" class="italic opacity-70">Mensaje no compatible ({{ m.extra?.tipoApi }})</p>

                <!-- Hora y estado de entrega -->
                <div class="mt-0.5 flex items-center justify-end gap-1 text-[10px]" :class="m.deMi ? 'text-white/70' : 'text-ink/45'">
                    <span v-if="m.ia" class="flex items-center gap-1" :title="`Lo escribió el agente «${m.ia}»`"><Bot class="size-3" /> Respondido por IA ·</span>
                    <span>{{ horaMensaje(m.hora) }}</span>
                    <template v-if="m.deMi">
                        <Clock v-if="m.estado === 'pendiente'" class="size-3" />
                        <AlertCircle v-else-if="m.estado === 'error'" class="size-3 text-red-200" />
                        <CheckCheck v-else-if="m.estado === 'leido'" class="size-3.5 text-sky-300" />
                        <CheckCheck v-else-if="m.estado === 'entregado'" class="size-3.5" />
                        <Check v-else class="size-3.5" />
                    </template>
                </div>
            </div>

            <!-- Reacciones -->
            <div v-if="reacciones.length" class="-mt-1.5 flex" :class="m.deMi ? 'justify-end pr-2' : 'pl-2'">
                <span class="rounded-full border border-border bg-card px-1.5 py-0.5 text-xs shadow-sm">
                    {{ reacciones.map((r) => r.emoji).join('') }}<span v-if="reacciones.length > 1" class="ml-0.5 text-ink/60">{{ reacciones.length }}</span>
                </span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import {
    AlertCircle, BarChart3, BookmarkPlus, Bot, Check, CheckCheck, Clock, Download, FileText, MapPin, Mic, Reply, UserRound,
} from 'lucide-vue-next';
import { EMOJIS_REACCION, formatoWhatsapp, horaMensaje, tamanoArchivo } from './util';

const props = defineProps({
    m: { type: Object, required: true },
    instancia: { type: String, required: true },
    grupo: { type: Boolean, default: false },
    mostrarAutor: { type: Boolean, default: false },
    reacciones: { type: Array, default: () => [] },
});

defineEmits(['responder', 'reaccionar', 'guardarSticker', 'verImagen', 'abrirChat']);

const falloMedia = ref(false);

// Los mensajes recién enviados traen el archivo local para mostrarlo sin esperar a la API.
const mediaUrl = computed(() => props.m.urlLocal || route('chat.media', [props.instancia, props.m.id]));

const extension = computed(() => (props.m.archivo?.split('.').pop() || props.m.mime?.split('/').pop() || '').toUpperCase());

const mapaUrl = computed(() => {
    const { lat, lng } = props.m.extra || {};
    const d = 0.004;
    return `https://www.openstreetmap.org/export/embed.html?bbox=${lng - d},${lat - d},${lng + d},${lat + d}&layer=mapnik&marker=${lat},${lng}`;
});
</script>
