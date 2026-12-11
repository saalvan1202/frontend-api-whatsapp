<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/95" @keydown.esc="$emit('cerrar')">
        <div class="relative flex h-full w-full max-w-md flex-col">
            <!-- Barras de progreso -->
            <div class="flex gap-1 px-3 pt-3">
                <div v-for="(item, i) in grupo.items" :key="item.id" class="h-0.5 flex-1 overflow-hidden rounded-full bg-white/30">
                    <div
                        class="h-full bg-white"
                        :style="{ width: i < indice ? '100%' : i === indice ? `${progreso}%` : '0%' }"
                    ></div>
                </div>
            </div>

            <!-- Encabezado -->
            <div class="flex items-center gap-3 px-3 py-3 text-white">
                <img v-if="grupo.foto" :src="grupo.foto" alt="" referrerpolicy="no-referrer" class="size-9 rounded-full object-cover" />
                <div v-else class="flex size-9 items-center justify-center rounded-full bg-white/20 text-sm font-bold">{{ iniciales(grupo.nombre) }}</div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold">{{ grupo.nombre }}</p>
                    <p class="text-xs text-white/60">{{ horaLista(actual?.hora) }}</p>
                </div>
                <button type="button" class="rounded-full p-1.5 hover:bg-white/10" :title="pausado ? 'Reanudar' : 'Pausar'" @click="pausado = !pausado">
                    <Play v-if="pausado" class="size-5" /><Pause v-else class="size-5" />
                </button>
                <button type="button" class="rounded-full p-1.5 hover:bg-white/10" title="Cerrar" @click="$emit('cerrar')"><X class="size-5" /></button>
            </div>

            <!-- Contenido -->
            <div class="relative flex flex-1 items-center justify-center overflow-hidden">
                <template v-if="actual">
                    <img v-if="actual.tipo === 'imagen'" :key="actual.id" :src="media(actual)" alt="" class="max-h-full max-w-full object-contain" />
                    <video
                        v-else-if="actual.tipo === 'video'"
                        :key="actual.id"
                        ref="video"
                        :src="media(actual)"
                        autoplay
                        playsinline
                        class="max-h-full max-w-full"
                        @loadedmetadata="duracionVideo"
                        @ended="siguiente"
                    ></video>
                    <div v-else-if="actual.tipo === 'audio'" class="flex flex-col items-center gap-4 text-white">
                        <Mic class="size-12 opacity-70" />
                        <audio :key="actual.id" :src="media(actual)" autoplay controls @ended="siguiente"></audio>
                    </div>
                    <div v-else class="flex h-full w-full items-center justify-center bg-vino p-8">
                        <p class="whitespace-pre-wrap break-words text-center text-2xl font-semibold text-white" v-html="formatoWhatsapp(actual.texto)"></p>
                    </div>
                </template>

                <!-- Zonas para avanzar / retroceder -->
                <button type="button" class="absolute inset-y-0 left-0 w-1/3" aria-label="Anterior" @click="anterior"></button>
                <button type="button" class="absolute inset-y-0 right-0 w-1/3" aria-label="Siguiente" @click="siguiente"></button>
            </div>

            <!-- Leyenda -->
            <p v-if="actual?.texto && actual.tipo !== 'texto'" class="px-6 py-4 text-center text-sm text-white" v-html="formatoWhatsapp(actual.texto)"></p>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Mic, Pause, Play, X } from 'lucide-vue-next';
import { formatoWhatsapp, horaLista, iniciales } from './util';

const props = defineProps({
    grupo: { type: Object, required: true },
    instancia: { type: String, required: true },
});

const emit = defineEmits(['cerrar', 'terminado']);

const DURACION = 6000; // ms para imágenes y textos
const indice = ref(0);
const progreso = ref(0);
const pausado = ref(false);
const video = ref(null);
let duracion = DURACION;
let tick = null;

const actual = computed(() => props.grupo.items[indice.value]);
const media = (item) => route('chat.media', [props.instancia, item.id]);

const reiniciar = () => {
    progreso.value = 0;
    duracion = DURACION;
};

const siguiente = () => {
    if (indice.value < props.grupo.items.length - 1) {
        indice.value++;
        reiniciar();
    } else {
        emit('terminado');
    }
};

const anterior = () => {
    if (indice.value > 0) indice.value--;
    reiniciar();
};

const duracionVideo = (e) => {
    duracion = (e.target.duration || 6) * 1000;
};

// Videos y audios avanzan con su evento `ended`; imágenes y textos con el temporizador.
onMounted(() => {
    tick = setInterval(() => {
        if (pausado.value || !actual.value || actual.value.tipo === 'audio') return;
        if (actual.value.tipo === 'video') {
            const v = video.value;
            if (v?.duration) progreso.value = (v.currentTime / v.duration) * 100;
            return;
        }
        progreso.value += (100 / duracion) * 100;
        if (progreso.value >= 100) siguiente();
    }, 100);
});

watch(pausado, (p) => {
    if (!video.value) return;
    p ? video.value.pause() : video.value.play();
});

watch(() => props.grupo, () => {
    indice.value = 0;
    reiniciar();
});

onBeforeUnmount(() => clearInterval(tick));
</script>
