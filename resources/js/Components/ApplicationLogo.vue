<script setup>
// Logo de Hilead: monograma «h» que brota (propuesta C de Documentacion/identidad-visual.html).
// El tamaño sale del font-size de la clase que se le pase (text-xl, text-3xl…): el ícono mide 1.25em.
const props = defineProps({
    // Muestra la palabra «Hilead.» junto al ícono.
    showText: { type: Boolean, default: false },
    iconOnly: { type: Boolean, default: false },
    // Fuerza los colores para fondo oscuro aunque el tema sea claro.
    onDark: { type: Boolean, default: false },
    // Ícono de app: cuadrado redondeado en pino con la «h» blanca.
    app: { type: Boolean, default: false },
});
</script>

<template>
    <span class="inline-flex items-center gap-[0.35em] leading-none" :class="{ dark: onDark }" role="img" aria-label="Hilead">
        <span
            v-if="app"
            class="inline-grid size-[1.6em] shrink-0 place-items-center rounded-[0.42em] bg-pino shadow-cta"
        >
            <svg viewBox="0 0 64 64" class="size-[1.1em]" aria-hidden="true">
                <path d="M18 8V56M18 37c0-11 26-11 26 0v19" fill="none" stroke="#FFFFFF" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" />
                <g transform="translate(33 16) rotate(-38) scale(.72)">
                    <path d="M0 0C6-9 20-10 30-2 20 7 7 7 0 0Z" fill="#8DBE6E" />
                </g>
                <circle cx="49" cy="54" r="5" fill="#8DBE6E" />
            </svg>
        </span>
        <svg v-else viewBox="0 0 64 64" class="size-[1.25em] shrink-0" aria-hidden="true">
            <path
                d="M18 8V56M18 37c0-11 26-11 26 0v19"
                fill="none"
                class="stroke-pino dark:stroke-brote"
                stroke-width="7"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
            <g transform="translate(33 16) rotate(-38) scale(.72)">
                <path d="M0 0C6-9 20-10 30-2 20 7 7 7 0 0Z" class="fill-salvia dark:fill-viva" />
                <path d="M1 0 27-2" class="stroke-pino dark:stroke-brote" stroke-width="1.4" />
            </g>
            <circle cx="49" cy="54" r="5" class="fill-viva dark:fill-white" />
        </svg>
        <span v-if="showText && !iconOnly" class="font-sans font-medium tracking-[-0.01em]">
            <span class="text-pino dark:text-brote">Hi</span><span class="text-[#1F1F1F] dark:text-white">lead</span><span class="text-viva">.</span>
        </span>
    </span>
</template>
