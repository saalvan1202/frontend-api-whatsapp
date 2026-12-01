<script setup>
import { useSidebar } from "./index";
import { cn } from "@/lib/utils";
import { Sheet, SheetContent } from "@/Components/ui/sheet";

const props = defineProps({
  side: { type: String, default: "left" },
  variant: { type: String, default: "sidebar" },
  collapsible: { type: String, default: "offcanvas" },
  class: { type: String, default: "" },
});

const { isMobile, state, openMobile, setOpenMobile } = useSidebar();
</script>

<template>
  <div v-if="collapsible === 'none'" :class="cn('flex h-full w-[var(--sidebar-width)] flex-col bg-sidebar text-sidebar-foreground', props.class)">
    <slot />
  </div>

  <Sheet v-else-if="isMobile" :open="openMobile" @update:open="setOpenMobile">
    <SheetContent
      data-sidebar="sidebar"
      data-mobile="true"
      :side="side"
      class="w-[var(--sidebar-width)] bg-sidebar p-0 text-sidebar-foreground [&>button]:hidden"
      :style="{ '--sidebar-width': '18rem' }"
    >
      <div class="flex h-full w-full flex-col">
        <slot />
      </div>
    </SheetContent>
  </Sheet>

  <div
    v-else
    class="group peer hidden md:block"
    :data-state="state"
    :data-collapsible="state === 'collapsed' ? collapsible : ''"
    :data-variant="variant"
    :data-side="side"
  >
    <!-- Actual sidebar -->
    <div
      :class="cn(
        'duration-200 fixed inset-y-0 z-10 hidden h-screen w-[var(--sidebar-width)] transition-[left,right,width] ease-linear md:flex group-data-[state=collapsed]:w-[var(--sidebar-width-icon)]',
        side === 'left'
          ? 'left-0 group-data-[side=right]:left-auto group-data-[side=right]:right-0'
          : 'right-0 group-data-[side=left]:right-auto group-data-[side=left]:left-0',
        'group-data-[collapsible=offcanvas]:w-0',
        variant === 'floating' || variant === 'inset'
          ? 'p-2 group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)_+_theme(spacing.4)+2px)]'
          : 'group-data-[collapsible=icon]:w-[var(--sidebar-width-icon)] border-r border-sidebar-border',
        props.class
      )"
    >
      <div
        data-sidebar="sidebar"
        class="flex h-full w-full flex-col bg-sidebar group-data-[variant=floating]:rounded-lg group-data-[variant=floating]:border group-data-[variant=floating]:border-sidebar-border group-data-[variant=floating]:shadow"
      >
        <slot />
      </div>
    </div>
  </div>
</template>
