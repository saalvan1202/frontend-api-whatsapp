<script setup>
import { Link } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
</script>

<template>
    <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-[#FAF6F0] dark:bg-[#241A1C] relative overflow-hidden font-sans">
        <!-- Background Ambient Glow Effects -->
        <div class="absolute -top-[10%] -right-[10%] w-[45%] h-[45%] bg-prime-red/5 blur-[120px] rounded-full pointer-events-none"></div>
        <div class="absolute -bottom-[10%] -left-[10%] w-[40%] h-[40%] bg-prime-navy/10 dark:bg-prime-navy/40 blur-[130px] rounded-full pointer-events-none"></div>

        <!-- Logo Header -->
        <div class="z-10 mb-2">
            <Link href="/" class="flex flex-col items-center gap-2 group">
                <img
                    src="/images/brand/prime-code-logo.png"
                    alt="Prime Code Software Solutions"
                    class="h-16 w-auto object-contain transition-transform group-hover:scale-105 duration-300"
                />
            </Link>
        </div>

        <!-- Content Card -->
        <div
            class="w-full sm:max-w-md mt-4 px-8 py-10 bg-white dark:bg-[#2E2225] border border-gray-200 dark:border-white/10 shadow-xl rounded-2xl z-10"
        >
            <slot />
        </div>
        
        <!-- Footer Info -->
        <p class="mt-8 text-prime-gray-text dark:text-gray-400 text-xs z-10 tracking-wider uppercase font-semibold">
            © 2026 PRIME CODE SOFTWARE SOLUTIONS. TODOS LOS DERECHOS RESERVADOS.
        </p>
    </div>
</template>
