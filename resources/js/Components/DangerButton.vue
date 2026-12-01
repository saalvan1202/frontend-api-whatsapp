<script setup>
import LoadingSpinner from './LoadingSpinner.vue';

defineProps({
    loading: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    type: {
        type: String,
        default: 'button',
    }
});
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-destructive border border-transparent rounded-lg font-semibold text-xs text-destructive-foreground uppercase tracking-wider hover:bg-red-700 active:bg-red-800 focus:outline-none focus:ring-2 focus:ring-destructive focus:ring-offset-2 focus:ring-offset-background transition-all duration-200 shadow-md shadow-destructive/20 disabled:opacity-50 cursor-pointer"
    >
        <LoadingSpinner v-if="loading" size="sm" variant="white" inline />
        <slot />
    </button>
</template>
