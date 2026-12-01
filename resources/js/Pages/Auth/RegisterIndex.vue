<script setup lang="ts">
import SignupForm from "@/Components/SignupForm.vue"
</script>

<template>
  <div class="grid min-h-svh lg:grid-cols-2 bg-[#FAF6F0] dark:bg-[#241A1C]">
    <div class="flex flex-col gap-4 p-6 md:p-10">
      <div class="flex justify-center gap-2 md:justify-start">
        <a href="/" class="flex items-center gap-2">
          <img
            src="/images/brand/prime-code-logo.png"
            alt="Prime Code Software Solutions"
            class="h-10 w-auto object-contain"
          />
        </a>
      </div>
      <div class="flex flex-1 items-center justify-center w-full">
        <div class="w-full max-w-xl">
          <SignupForm />
        </div>
      </div>
    </div>
    <div class="bg-muted relative hidden lg:block bg-[url('/images/bg-home.png')] bg-cover bg-center">
      <div class="absolute inset-0 bg-prime-navy/40 backdrop-blur-[2px]"></div>
    </div>
  </div>
</template>
