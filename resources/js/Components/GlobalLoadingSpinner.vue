<script setup>
import { isLoading, loadingMessage } from '@/lib/loading';
</script>

<template>
    <!-- Top Glowing Indeterminate Loading Bar -->
    <div
        v-if="isLoading"
        class="fixed top-0 left-0 right-0 h-1 z-[9999] overflow-hidden bg-vino/10 pointer-events-none"
    >
        <div class="h-full bg-gradient-to-r from-vino via-viva to-vino animate-pulse-progress shadow-[0_0_10px_rgba(79,166,64,0.6)]"></div>
    </div>

    <!-- Centered Ambient Loading Overlay (for perceptible / longer async operations) -->
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0 translate-y-2 scale-95"
        enter-to-class="opacity-100 translate-y-0 scale-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100 translate-y-0 scale-100"
        leave-to-class="opacity-0 translate-y-2 scale-95"
    >
        <div
            v-if="isLoading"
            class="fixed bottom-6 right-6 z-[9998] flex items-center gap-3 bg-card/95 backdrop-blur-md px-4 py-3 rounded-xl shadow-2xl border border-border"
            role="status"
            aria-live="polite"
        >
            <!-- Puntos de carga Hilead -->
            <div class="infinity-loader shrink-0">
                <div class="wave-dot wave-dot-red !w-2.5 !h-2.5"></div>
                <div class="wave-dot wave-dot-navy !w-2.5 !h-2.5"></div>
            </div>

            <!-- Loading Spinner Ring -->
            <div class="w-4 h-4 rounded-full border-2 border-vino/20 border-t-vino animate-spin shrink-0"></div>

            <div class="flex flex-col">
                <span class="text-xs font-semibold text-ink tracking-wide">
                    {{ loadingMessage }}
                </span>
                <span class="text-[10px] text-ink/55 font-medium">
                    Hilead
                </span>
            </div>
        </div>
    </Transition>
</template>

<style scoped>
@keyframes pulseProgress {
    0% {
        transform: translateX(-100%) scaleX(0.2);
    }
    50% {
        transform: translateX(0%) scaleX(0.8);
    }
    100% {
        transform: translateX(100%) scaleX(0.2);
    }
}
.animate-pulse-progress {
    animation: pulseProgress 1.5s infinite ease-in-out;
    transform-origin: left;
}
</style>
