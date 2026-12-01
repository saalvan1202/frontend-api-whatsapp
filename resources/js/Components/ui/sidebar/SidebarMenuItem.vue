<script setup>
import { cn } from "@/lib/utils";
const props = defineProps({ class: { type: String, default: "" } });
</script>
<template>
  <li :class="cn('group/menu-item relative', props.class)" data-sidebar="menu-item">
    <slot />
  </li>
</template>
