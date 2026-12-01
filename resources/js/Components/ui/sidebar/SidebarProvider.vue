<script setup>
import { provideSidebar, useSidebarProvider, SIDEBAR_WIDTH } from "./index";
import { cn } from "@/lib/utils";

const props = defineProps({
  defaultOpen: { type: Boolean, default: true },
  open: { type: Boolean, default: undefined },
  onOpenChange: { type: Function, default: undefined },
  class: { type: String, default: "" },
});

const sidebar = useSidebarProvider();
provideSidebar(sidebar);
</script>

<template>
  <div
    :style="{
      '--sidebar-width': SIDEBAR_WIDTH,
      '--sidebar-width-icon': '3rem',
    }"  
    :class="cn('group/sidebar-wrapper flex h-screen w-full overflow-hidden has-[[data-variant=inset]]:bg-background', props.class)"
  >
    <slot />
  </div>  
</template>
