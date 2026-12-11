<script setup>
// Cabecera de página con la tipografía de la identidad Hilead (Documentacion/identidad-visual.html):
// antetítulo espaciado, título en peso regular con una frase destacada (pino subrayado),
// descripción opcional, acciones a la derecha y la trama de puntos como detalle.
defineProps({
    antetitulo: { type: String, default: '' },
    titulo: { type: String, required: true },
    // Frase destacada que va después del título (subrayada en el color de marca).
    acento: { type: String, default: '' },
    descripcion: { type: String, default: '' },
});
</script>

<template>
    <div class="relative flex flex-wrap items-end justify-between gap-x-6 gap-y-4 pb-2 pt-1">
        <!-- Detalle de la identidad: trama de puntos detrás de las acciones -->
        <div aria-hidden="true" class="puntos-marca pointer-events-none absolute -top-3 right-0 h-20 w-48"></div>

        <div class="relative min-w-0">
            <p v-if="antetitulo || $slots.antetitulo" class="antetitulo mb-2.5">
                <slot name="antetitulo">{{ antetitulo }}</slot>
            </p>
            <h1 class="text-[28px] font-normal leading-[1.25] tracking-[-0.01em] text-ink sm:text-[34px]">
                {{ titulo }}<template v-if="acento">{{ ' ' }}<span class="acento">{{ acento }}</span></template>
            </h1>
            <p v-if="descripcion || $slots.descripcion" class="mt-2 max-w-2xl text-sm leading-relaxed text-ink/60">
                <slot name="descripcion">{{ descripcion }}</slot>
            </p>
        </div>

        <div v-if="$slots.default" class="relative flex flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
