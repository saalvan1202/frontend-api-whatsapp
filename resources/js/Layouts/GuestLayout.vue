<script setup>
import { Link } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
</script>

<template>
    <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-background relative overflow-hidden font-sans">
        <!-- Background Ambient Glow Effects -->
        <div class="absolute -top-[10%] -right-[10%] w-[45%] h-[45%] bg-brote/20 blur-[120px] rounded-full pointer-events-none"></div>
        <div class="absolute -bottom-[10%] -left-[10%] w-[40%] h-[40%] bg-pino/10 dark:bg-brote/10 blur-[130px] rounded-full pointer-events-none"></div>

        <!-- Logo Header -->
        <div class="z-10 mb-2">
            <Link href="/" class="flex flex-col items-center gap-2 group">
                <ApplicationLogo show-text class="text-4xl transition-transform group-hover:scale-105 duration-300" />
            </Link>
        </div>

        <!-- Content Card -->
        <div
            class="w-full sm:max-w-md mt-4 px-8 py-10 bg-card border border-border shadow-soft rounded-[20px] z-10"
        >
            <slot />
        </div>
        
        <!-- Footer Info -->
        <p class="mt-8 text-muted-foreground text-[11px] z-10 tracking-[0.24em] uppercase font-medium">
            © 2026 Hilead · by Prime Code
        </p>
    </div>
</template>
