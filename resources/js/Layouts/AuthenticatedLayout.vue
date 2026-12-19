<script setup>
import AppSidebar from '@/Components/AppSidebar.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import AvisoNotificaciones from '@/Components/AvisoNotificaciones.vue';
import Notificaciones from '@/Components/Notificaciones.vue';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/Components/ui/sidebar';

defineProps({
    completo: { type: Boolean, default: false },
});
</script>

<template>
    <SidebarProvider class="min-h-screen bg-surface font-sans antialiased">
        <!-- El menú lateral lleva todo: navegación, usuario (perfil, tema, cerrar sesión) y el botón para contraerlo -->
        <AppSidebar />

        <SidebarInset class="flex min-w-0 flex-col min-h-screen bg-surface relative">
            <!-- Solo en celular: sin esta barra no habría cómo abrir el menú -->
            <div class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-3 border-b border-border/70 bg-card/90 px-4 backdrop-blur-md md:hidden">
                <SidebarTrigger class="-ml-1 text-ink hover:bg-surface-2" />
                <ApplicationLogo show-text class="text-xl" />
                <div class="ml-auto"><Notificaciones lado="bottom" /></div>
            </div>

            <!-- Page Content -->
            <!-- `completo`: sin márgenes ni ancho máximo (lo usa el chat, que ocupa toda la pantalla). -->
            <div
                class="flex-1 w-full relative z-0"
                :class="completo ? 'overflow-hidden' : 'max-w-7xl mx-auto px-4 py-8 sm:px-6 lg:px-8 overflow-y-auto custom-scrollbar'"
            >
                <div v-if="$slots.cabecera" class="mb-6">
                    <slot name="cabecera" />
                </div>
                <slot />
            </div>
        </SidebarInset>

        <!-- Al entrar: invita a activar las notificaciones en este dispositivo -->
        <AvisoNotificaciones />
    </SidebarProvider>
</template>
