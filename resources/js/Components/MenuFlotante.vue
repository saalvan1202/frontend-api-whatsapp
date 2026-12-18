<script setup>
// Con el menú lateral contraído: al pasar el mouse por un ícono muestra su nombre y,
// si tiene submódulos (Pipeline, Equipo…), también sus enlaces. Expandido no hace nada.
import { HoverCardContent, HoverCardPortal, HoverCardRoot, HoverCardTrigger } from 'reka-ui';
import { Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { useSidebar } from '@/Components/ui/sidebar';
import { color as colorCrm } from '@/Pages/Crm/util';

defineProps({
    item: { type: Object, required: true },
});

const { state, isMobile } = useSidebar();
</script>

<template>
    <slot v-if="state !== 'collapsed' || isMobile" />
    <HoverCardRoot v-else :open-delay="60" :close-delay="140">
        <HoverCardTrigger as-child>
            <slot />
        </HoverCardTrigger>
        <HoverCardPortal>
            <HoverCardContent
                side="right"
                align="start"
                :side-offset="12"
                class="z-50 rounded-xl border border-border bg-popover text-ink shadow-soft data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[side=right]:slide-in-from-left-1"
                :class="item.items ? 'min-w-48 p-1.5' : 'px-3 py-1.5'"
            >
                <!-- Solo el nombre -->
                <p v-if="!item.items" class="flex items-center gap-2 whitespace-nowrap text-sm">
                    {{ item.name }}
                    <span v-if="item.badge" class="rounded-full bg-amber-500 px-1.5 text-[11px] tabular-nums text-white">{{ item.badge }}</span>
                </p>

                <!-- Nombre y submódulos -->
                <template v-else>
                    <p class="px-2.5 pb-1 pt-1.5 text-sm font-medium text-ink">{{ item.name }}</p>
                    <div class="my-1 h-px bg-border"></div>
                    <template v-for="sub in item.items" :key="sub.seccion || sub.url + sub.title">
                        <p v-if="sub.seccion" class="flex items-center justify-between px-2.5 pb-1 pt-2 text-[9.5px] uppercase tracking-[0.26em] text-ink/40">
                            {{ sub.seccion }}
                            <Link
                                v-if="sub.accion"
                                :href="sub.accion.url"
                                class="-mr-1 flex size-5 items-center justify-center rounded-full text-ink/50 hover:bg-vino-subtle hover:text-vino"
                                :title="sub.accion.titulo"
                                :aria-label="sub.accion.titulo"
                            ><Plus class="size-3.5" /></Link>
                        </p>
                        <Link
                            v-else
                            :href="sub.url"
                            class="flex items-center gap-2 whitespace-nowrap rounded-lg px-2.5 py-1.5 text-sm transition hover:bg-surface"
                            :class="sub.current ? 'text-vino' : sub.tenue ? 'text-xs text-ink/45' : 'text-ink/70 hover:text-ink'"
                        >
                            <span v-if="sub.color" class="size-2 shrink-0 rounded-full" :class="colorCrm(sub.color).dot"></span>
                            <component :is="sub.icono" v-else-if="sub.icono" class="size-3.5 shrink-0 text-ink/45" />
                            {{ sub.title }}
                        </Link>
                    </template>
                </template>
            </HoverCardContent>
        </HoverCardPortal>
    </HoverCardRoot>
</template>
