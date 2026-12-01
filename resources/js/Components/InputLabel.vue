<script setup>
defineProps({
    value: {
        type: String,
    },
});
</script>

<template>
    <label class="block font-semibold text-sm text-foreground/80">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
    </label>
</template>
