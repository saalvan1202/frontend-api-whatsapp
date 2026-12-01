<script lang="ts">
export const description = "Prime Code Enterprise Login"
</script>
<script setup lang="ts">
import LoginForm from "@/Components/LoginForm.vue"
</script>
<template>
  <div class="grid min-h-svh lg:grid-cols-2 bg-[#FAF6F0] dark:bg-[#241A1C]">
    <div class="flex flex-col gap-4 p-6 md:p-10">
      <div class="flex flex-col gap-8 flex-1 items-center justify-center">
        <a href="/" class="flex items-center transition-transform hover:scale-105 duration-300">
          <img
            src="/images/brand/prime-code-logo.png"
            alt="Prime Code Software Solutions"
            class="h-20 w-auto object-contain"
          />
        </a>
        <div class="w-full max-w-sm bg-white dark:bg-prime-navy p-8 rounded-2xl shadow-lg border border-gray-200 dark:border-white/10">
          <LoginForm />
        </div>
      </div>
    </div>
    <div class="bg-muted relative hidden lg:block bg-[url('/images/bg-home.png')] bg-cover bg-center">
      <div class="absolute inset-0 bg-prime-navy/50 backdrop-blur-[2px] flex flex-col justify-end p-12 text-white">
        <div class="max-w-md">
          <div class="inline-flex items-center gap-2 px-3 py-1 bg-white/10 backdrop-blur-md rounded-full text-xs font-semibold text-white mb-4 border border-white/20">
            <span class="w-2 h-2 rounded-full bg-prime-red"></span>
            PRIME CODE SUITE
          </div>
          <h2 class="text-3xl font-extrabold leading-tight mb-3">
            Ingeniería de software para negocios en crecimiento continuo.
          </h2>
          <p class="text-gray-300 text-sm leading-relaxed">
            Plataforma centralizada para automatización, roles de acceso y conectividad de alta disponibilidad.
          </p>
        </div>
      </div>
    </div>
  </div>
</template>