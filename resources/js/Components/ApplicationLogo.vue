<script setup>
import { computed } from 'vue';

const props = defineProps({
    // Logo completo (isotipo + "PRIME CODE"). Si es false se muestra solo el isotipo.
    showText: { type: Boolean, default: false },
    iconOnly: { type: Boolean, default: false },
    // Variante para fondos oscuros (Vino Claro + blanco).
    onDark: { type: Boolean, default: false },
});

const src = computed(() => {
    const full = props.showText && !props.iconOnly;
    const name = full ? 'prime-code-logo' : 'prime-code-icon';
    return `/images/brand/${name}${props.onDark ? '-dark' : ''}.png`;
});
</script>

<template>
    <img :src="src" alt="Prime Code" class="h-full w-auto object-contain" />
</template>
