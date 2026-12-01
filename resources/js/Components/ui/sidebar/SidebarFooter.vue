<script setup>
import { cn } from "@/lib/utils";
const props = defineProps({ class: { type: String, default: "" } });
</script>
<template>
  <div :class="cn('flex flex-col gap-2 p-2', props.class)">
    <slot />
  </div>
</template>
