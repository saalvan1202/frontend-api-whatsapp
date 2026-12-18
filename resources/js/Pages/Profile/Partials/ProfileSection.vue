<script setup>
// Tarjeta común para las secciones del perfil: encabezado con ícono, cuerpo y pie de acciones.
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    icon: { type: [Object, Function], default: null },
    danger: { type: Boolean, default: false },
});
</script>

<template>
    <section :class="['rounded-2xl bg-card border shadow-soft', danger ? 'border-destructive/30' : 'border-border/60']">
        <header class="flex items-start gap-4 px-6 pt-6">
            <div v-if="icon"
                 :class="['flex size-10 shrink-0 items-center justify-center rounded-xl',
                          danger ? 'bg-destructive/10 text-destructive' : 'bg-vino-subtle text-vino dark:bg-vino-claro/15 dark:text-vino-claro']">
                <component :is="icon" class="size-5" />
            </div>
            <div>
                <h2 class="font-display text-lg text-ink font-medium">{{ title }}</h2>
                <p v-if="description" class="mt-0.5 text-sm text-ink/60">{{ description }}</p>
            </div>
        </header>

        <div class="px-6 py-6">
            <slot />
        </div>

        <footer v-if="$slots.actions" class="flex flex-wrap items-center justify-end gap-3 border-t border-border/60 bg-surface/50 px-6 py-4 rounded-b-2xl">
            <slot name="actions" />
        </footer>
    </section>
</template>
