<template>
    <img
        v-if="foto && !fallo"
        :src="foto"
        alt=""
        referrerpolicy="no-referrer"
        loading="lazy"
        class="shrink-0 rounded-full object-cover"
        :class="tamano"
        @error="fallo = true"
    />
    <div
        v-else
        class="flex shrink-0 items-center justify-center rounded-full font-bold text-white"
        :class="[tamano, grupo ? 'bg-cacao/60' : colorAvatar(clave || nombre)]"
    >
        <Users v-if="grupo" class="size-1/2" />
        <span v-else class="text-[0.8em]">{{ iniciales(nombre) }}</span>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { Users } from 'lucide-vue-next';
import { colorAvatar, iniciales } from './util';

const props = defineProps({
    foto: { type: String, default: null },
    nombre: { type: String, default: '' },
    clave: { type: String, default: '' },
    grupo: { type: Boolean, default: false },
    tamano: { type: String, default: 'size-12 text-base' },
});

// Las fotos de WhatsApp vencen: si falla, se muestran las iniciales.
const fallo = ref(false);
watch(() => props.foto, () => { fallo.value = false; });
</script>
