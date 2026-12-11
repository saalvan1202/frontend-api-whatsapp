<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next';

// Muestra el mensaje flash (`with('message')`) y los errores generales (`withErrors(['error' | 'email' => …])`).
const props = defineProps({
    claves: { type: Array, default: () => ['error'] },
});

const page = usePage();
const exito = computed(() => page.props.flash?.message);
const error = computed(() => props.claves.map((k) => page.props.errors?.[k]).find(Boolean));
</script>

<template>
    <div v-if="error" class="flex items-center gap-3 rounded-2xl border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
        <AlertCircle class="size-5 shrink-0" /> {{ error }}
    </div>
    <div v-else-if="exito" class="flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
        <CheckCircle2 class="size-5 shrink-0" /> {{ exito }}
    </div>
</template>
