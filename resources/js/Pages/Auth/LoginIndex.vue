<script lang="ts">
export const description = "Hilead · Iniciar sesión"
</script>
<script setup lang="ts">
import LoginForm from "@/Components/LoginForm.vue"
import ApplicationLogo from "@/Components/ApplicationLogo.vue"
</script>
<template>
  <div class="grid min-h-svh lg:grid-cols-2 bg-background">
    <div class="flex flex-col gap-4 p-6 md:p-10">
      <div class="flex flex-col gap-8 flex-1 items-center justify-center">
        <a href="/" class="flex items-center transition-transform hover:scale-105 duration-300">
          <ApplicationLogo show-text class="text-4xl" />
        </a>
        <div class="w-full max-w-sm bg-card p-8 rounded-[20px] shadow-soft border border-border">
          <LoginForm />
        </div>
      </div>
    </div>
    <div class="relative hidden overflow-hidden bg-abismo lg:block">
      <div class="absolute inset-0 bg-[radial-gradient(rgba(141,190,110,0.18)_1.6px,transparent_1.8px)] [background-size:18px_18px] [mask-image:linear-gradient(to_bottom,black,transparent_70%)]"></div>
      <span class="absolute left-[12%] top-[14%] size-24 rounded-full bg-brote/90"></span>
      <span class="absolute right-[16%] top-[34%] size-9 rounded-full bg-viva"></span>
      <span class="absolute -right-10 bottom-[22%] size-48 rounded-full bg-pino"></span>
      <div class="absolute inset-0 flex flex-col justify-end p-12 text-white">
        <div class="max-w-md">
          <ApplicationLogo app class="mb-8 text-5xl" />
          <p class="mb-4 text-[11px] font-medium uppercase tracking-[0.32em] text-brote">Hilead · by Prime Code</p>
          <h2 class="mb-4 text-4xl leading-tight font-normal">Cada <span class="text-brote underline decoration-2 underline-offset-8">«hola»</span>, una oportunidad.</h2>
          <p class="text-sm leading-7 text-white/70">Atiende, organiza y vende por WhatsApp con tu equipo: chats compartidos, CRM con embudos propios y clasificación automática.</p>
        </div>
      </div>
    </div>
  </div>
</template>