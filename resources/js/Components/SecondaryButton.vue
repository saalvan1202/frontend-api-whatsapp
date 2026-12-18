<script setup>
import LoadingSpinner from './LoadingSpinner.vue';

defineProps({
    type: {
        type: String,
        default: 'button',
    },
    loading: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    }
});
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        class="inline-flex items-center justify-center gap-2 px-6 py-2.5 bg-transparent border border-primary rounded-full font-medium text-sm text-primary hover:bg-primary/5 active:bg-primary/10 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-background disabled:opacity-40 transition-all duration-200 cursor-pointer"
    >
        <LoadingSpinner v-if="loading" size="sm" variant="navy" inline />
        <slot />
    </button>
</template>
