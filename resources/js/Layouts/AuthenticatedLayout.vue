<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppSidebar from '@/Components/AppSidebar.vue';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/Components/ui/sidebar';
import { Separator } from '@/Components/ui/separator';
import { Moon, Sun, UserRound, LogOut } from 'lucide-vue-next';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { isDark, toggleTheme } from '@/composables/useTheme';

defineProps({
    completo: { type: Boolean, default: false },
});

const user = computed(() => usePage().props.auth.user);
const initial = computed(() => (user.value?.name || '?').charAt(0).toUpperCase());
</script>

<template>
    <SidebarProvider class="min-h-screen bg-surface font-sans antialiased">
        <AppSidebar />

        <SidebarInset class="flex min-w-0 flex-col min-h-screen bg-surface relative">
            <!-- Header -->
            <header class="flex h-16 shrink-0 items-center gap-2 border-b border-border/70 bg-card/85 backdrop-blur-md sticky top-0 z-10">
                <div class="flex items-center gap-3 px-4 sm:px-6 w-full">
                    <SidebarTrigger class="-ml-1 text-ink hover:bg-surface-2 transition-colors" />
                    <Separator v-if="$slots.header" orientation="vertical" class="h-5 bg-border" />
                    <!-- Barra compacta: solo la usan las páginas de pantalla completa (chat); el resto usa #cabecera -->
                    <div class="flex-1 min-w-0">
                        <slot name="header" />
                    </div>

                    <button
                        type="button"
                        @click="toggleTheme()"
                        :aria-label="isDark ? 'Activar modo claro' : 'Activar modo oscuro'"
                        :title="isDark ? 'Modo claro' : 'Modo oscuro'"
                        class="flex size-9 items-center justify-center rounded-full text-ink/70 hover:bg-surface-2 hover:text-ink transition-colors"
                    >
                        <Sun v-if="isDark" class="size-[18px]" />
                        <Moon v-else class="size-[18px]" />
                    </button>

                    <!-- Menú de usuario: solo el avatar -->
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            class="flex size-9 items-center justify-center rounded-full bg-cacao text-crema font-display font-bold ring-offset-2 ring-offset-card hover:ring-2 hover:ring-border focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary transition dark:bg-vino-claro dark:text-white"
                            aria-label="Menú de usuario"
                        >
                            {{ initial }}
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" :side-offset="8" class="w-60 rounded-xl border-border bg-popover p-1 text-ink shadow-soft">
                            <div class="px-3 py-2.5">
                                <p class="truncate text-sm font-semibold text-ink">{{ user?.name }}</p>
                                <p class="truncate text-xs text-ink/55">{{ user?.email }}</p>
                            </div>
                            <DropdownMenuSeparator class="bg-border" />
                            <DropdownMenuItem as-child class="cursor-pointer rounded-lg focus:bg-surface focus:text-ink">
                                <Link :href="route('profile.edit')" class="flex items-center gap-2 px-3 py-2">
                                    <UserRound class="size-4 text-vino" />
                                    <span class="font-medium">Ver perfil</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child class="cursor-pointer rounded-lg text-destructive focus:bg-destructive/10 focus:text-destructive">
                                <Link :href="route('logout')" method="post" as="button" class="flex w-full items-center gap-2 px-3 py-2 text-left">
                                    <LogOut class="size-4" />
                                    <span class="font-medium">Cerrar sesión</span>
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </header>

            <!-- Page Content -->
            <!-- `completo`: sin márgenes ni ancho máximo (lo usa el chat, que ocupa toda la pantalla). -->
            <div
                class="flex-1 w-full relative z-0"
                :class="completo ? 'overflow-hidden' : 'max-w-7xl mx-auto px-4 py-6 sm:px-6 lg:px-8 overflow-y-auto custom-scrollbar'"
            >
                <div v-if="$slots.cabecera" class="mb-6">
                    <slot name="cabecera" />
                </div>
                <slot />
            </div>
        </SidebarInset>
    </SidebarProvider>
</template>
