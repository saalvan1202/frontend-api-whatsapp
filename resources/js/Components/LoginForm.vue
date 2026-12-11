<script setup>
import { cn } from "@/lib/utils"
import { Button } from "@/Components/ui/button"
import LoadingSpinner from "@/Components/LoadingSpinner.vue"
import { router } from "@inertiajs/vue3"
import {
  Field,
  FieldDescription,
  FieldGroup,
  FieldLabel,
} from "@/Components/ui/field"
import { Input } from "@/Components/ui/input"
import { useForm } from "@inertiajs/vue3"
import { Import } from "lucide-vue-next"

const form = useForm({
    email: '',
    password: '',
    remember: false,
})

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
  <form :class="cn('flex flex-col gap-6')" @submit.prevent="submit">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold text-prime-navy dark:text-white">
          Inicia con tu cuenta
        </h1>
        <p class="text-prime-gray-text text-[13px] text-balance">
          Accede a tu panel empresarial de Prime Code
        </p>
      </div>

      <Field>
        <FieldLabel for="email">
          Usuario / Correo
        </FieldLabel>
        <Input id="email" type="text" autocomplete="username" placeholder="usuario@primecode.io o tu usuario" required v-model="form.email" />
      </Field>

      <Field>
        <div class="flex items-center">
          <FieldLabel for="password">
            Contraseña
          </FieldLabel>
          <a
            href="/forgot-password"
            class="ml-auto text-xs text-prime-gray-text hover:text-prime-red transition-colors"
          >
            ¿Olvidaste tu contraseña?
          </a>
        </div>
        <Input id="password" type="password" required v-model="form.password" />
      </Field>

      <Field class="mt-2">
        <Button type="submit" :disabled="form.processing" class="w-full bg-prime-navy hover:bg-prime-navy-soft text-white font-bold flex items-center justify-center gap-2">
          <LoadingSpinner v-if="form.processing" size="sm" variant="white" inline />
          <span v-if="form.processing">Iniciando...</span>
          <span v-else>Iniciar Sesión</span>
        </Button>
      </Field>
    </FieldGroup>
  </form>
  <Button  variant="destructive" @click="router.visit('/register')" class="mt-2 w-full bg-prime-red hover:bg-prime-red-soft text-white font-bold flex items-center justify-center gap-2">
    Registrarse
  </Button>
</template>
