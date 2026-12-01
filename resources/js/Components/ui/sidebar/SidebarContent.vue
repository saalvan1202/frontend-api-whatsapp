<script setup>
import { cn } from "@/lib/utils";
const props = defineProps({ class: { type: String, default: "" } });
</script>
<template>
  <div :class="cn('flex flex-1 flex-col gap-2 overflow-y-auto overflow-x-hidden custom-scrollbar min-h-0', props.class)">
    <slot />
  </div>
</template>
