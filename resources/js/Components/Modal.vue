<script setup>
// Ventana modal sobre reka-ui (el mismo sistema que los Sheet): así puede abrirse encima de un panel
// lateral (detalle del caso) sin que el panel le bloquee los clics ni el foco.
import { computed } from 'vue';
import { DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    maxWidth: {
        type: String,
        default: '2xl',
    },
    closeable: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close']);

const close = () => {
    if (props.closeable) {
        emit('close');
    }
};

const alCambiar = (abierto) => {
    if (!abierto) close();
};

const maxWidthClass = computed(() => {
    return {
        sm: 'sm:max-w-sm',
        md: 'sm:max-w-md',
        lg: 'sm:max-w-lg',
        xl: 'sm:max-w-xl',
        '2xl': 'sm:max-w-2xl',
        '3xl': 'sm:max-w-3xl',
        '4xl': 'sm:max-w-4xl',
    }[props.maxWidth] ?? 'sm:max-w-2xl';
});
</script>

<template>
    <DialogRoot :open="show" @update:open="alCambiar">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-gray-500/75 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0"
            />
            <div class="pointer-events-none fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
                <DialogContent
                    :aria-describedby="undefined"
                    class="pointer-events-auto mb-6 overflow-hidden rounded-lg bg-white shadow-xl focus:outline-none data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 sm:mx-auto sm:w-full"
                    :class="maxWidthClass"
                    @escape-key-down="(e) => !closeable && e.preventDefault()"
                    @pointer-down-outside="(e) => !closeable && e.preventDefault()"
                >
                    <DialogTitle class="sr-only">Ventana</DialogTitle>
                    <slot />
                </DialogContent>
            </div>
        </DialogPortal>
    </DialogRoot>
</template>
