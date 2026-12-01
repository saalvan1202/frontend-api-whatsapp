<script setup>
import { cn } from "@/lib/utils";
const props = defineProps({ class: { type: String, default: "" } });
</script>
<template>
  <main
    :class="cn(
      'flex h-full flex-1 flex-col bg-background transition-all duration-200 ease-linear',
      'md:peer-data-[state=collapsed]:ml-[var(--sidebar-width-icon)] md:peer-data-[state=expanded]:ml-[var(--sidebar-width)]',
      'md:peer-data-[variant=inset]:m-2 md:peer-data-[state=collapsed]:peer-data-[variant=inset]:ml-2 md:peer-data-[variant=inset]:ml-0 md:peer-data-[variant=inset]:rounded-xl md:peer-data-[variant=inset]:shadow',
      props.class
    )"
  >
    <slot />
  </main> 
</template>
  