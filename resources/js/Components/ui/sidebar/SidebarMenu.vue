<script setup>
import { cn } from "@/lib/utils";
const props = defineProps({ class: { type: String, default: "" } });
</script>
<template>
  <ul :class="cn('flex w-full min-w-0 flex-col gap-1', props.class)" data-sidebar="menu">
    <slot />
  </ul>
</template>
