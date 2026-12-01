<script setup>
import { computed } from 'vue';

const props = defineProps({
    size: {
        type: String,
        default: 'md', // sm, md, lg, xl
    },
    variant: {
        type: String,
        default: 'red', // red, navy, white, gradient
    },
    label: {
        type: String,
        default: '',
    },
    inline: {
        type: Boolean,
        default: false,
    }
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'w-4 h-4 border-2';
        case 'lg':
            return 'w-8 h-8 border-3';
        case 'xl':
            return 'w-12 h-12 border-4';
        case 'md':
        default:
            return 'w-6 h-6 border-2';
    }
});

const colorClasses = computed(() => {
    switch (props.variant) {
        case 'navy':
            return 'border-prime-navy/20 border-t-prime-navy';
        case 'white':
            return 'border-white/30 border-t-white';
        case 'gradient':
            return 'border-prime-navy/20 border-t-prime-red';
        case 'red':
        default:
            return 'border-prime-red/20 border-t-prime-red';
    }
});
</script>

<template>
    <div :class="[inline ? 'inline-flex' : 'flex flex-col', 'items-center justify-center gap-2.5']">
        <div
            :class="[
                'rounded-full animate-spin shrink-0',
                sizeClasses,
                colorClasses
            ]"
            role="status"
            aria-label="Cargando..."
        ></div>
        <span v-if="label" class="text-xs font-semibold text-prime-navy dark:text-gray-200">
            {{ label }}
        </span>
    </div>
</template>
