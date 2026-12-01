<script setup>
import { cn } from "@/lib/utils";
const props = defineProps({ class: { type: String, default: "" }, asChild: { type: Boolean, default: false } });
</script>
<template>
  <div
    data-sidebar="group-label"
    :class="cn(
      'duration-200 flex h-8 shrink-0 items-center rounded-md px-2 text-xs font-semibold text-sidebar-foreground/70 outline-none transition-[margin,opacity] ease-linear group-data-[collapsible=icon]:-mt-8 group-data-[collapsible=icon]:opacity-0',
      props.class
    )"
  >
    <slot />
  </div>
</template>
