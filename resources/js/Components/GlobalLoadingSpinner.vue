<script setup>
import { isLoading, loadingMessage } from '@/lib/loading';
</script>

<template>
    <!-- Top Glowing Indeterminate Loading Bar -->
    <div
        v-if="isLoading"
        class="fixed top-0 left-0 right-0 h-1 z-[9999] overflow-hidden bg-prime-navy/10 pointer-events-none"
    >
        <div class="h-full bg-gradient-to-r from-prime-red via-prime-navy to-prime-red animate-pulse-progress shadow-[0_0_10px_#7B1E2E]"></div>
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
            class="fixed bottom-6 right-6 z-[9998] flex items-center gap-3 bg-white/95 dark:bg-prime-navy/95 backdrop-blur-md px-4 py-3 rounded-xl shadow-2xl border border-gray-200 dark:border-white/10"
            role="status"
            aria-live="polite"
        >
            <!-- Prime Code Dynamic Infinite Wave Pulse -->
            <div class="infinity-loader shrink-0">
                <div class="wave-dot wave-dot-red !w-2.5 !h-2.5"></div>
                <div class="wave-dot wave-dot-navy dark:!bg-white !w-2.5 !h-2.5"></div>
            </div>

            <!-- Loading Spinner Ring -->
            <div class="w-4 h-4 rounded-full border-2 border-prime-red/20 border-t-prime-red animate-spin shrink-0"></div>

            <div class="flex flex-col">
                <span class="text-xs font-bold text-prime-navy dark:text-white tracking-wide">
                    {{ loadingMessage }}
                </span>
                <span class="text-[10px] text-prime-gray-text dark:text-gray-400 font-medium">
                    Prime Code Engine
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
