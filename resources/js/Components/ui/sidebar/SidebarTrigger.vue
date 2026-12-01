<script setup>
import { PanelLeft } from "lucide-vue-next";
import { useSidebar } from "./index";
import { cn } from "@/lib/utils";
import { Button } from "@/Components/ui/button";

const props = defineProps({
  class: { type: String, default: "" },
});

const { toggleSidebar } = useSidebar();
</script>

<template>
  <Button
    data-sidebar="trigger"
    variant="ghost"
    size="icon"
    :class="cn('h-7 w-7', props.class)"
    @click="toggleSidebar"
  >
    <PanelLeft />
    <span class="sr-only">Toggle Sidebar</span>
  </Button>
</template>
