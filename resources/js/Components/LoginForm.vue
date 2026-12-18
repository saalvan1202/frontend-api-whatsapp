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
        <h1 class="text-2xl text-ink font-normal">
          Inicia con <span class="acento">tu cuenta</span>
        </h1>
        <p class="text-ink/60 text-[13px] text-balance">
          Accede a tu panel de Hilead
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
            class="ml-auto text-xs text-ink/60 hover:text-vino transition-colors"
          >
            ¿Olvidaste tu contraseña?
          </a>
        </div>
        <Input id="password" type="password" required v-model="form.password" />
      </Field>

      <Field class="mt-2">
        <Button type="submit" :disabled="form.processing" class="w-full rounded-full bg-vino hover:bg-vino-hover text-vino-fg font-semibold flex items-center justify-center gap-2">
          <LoadingSpinner v-if="form.processing" size="sm" variant="white" inline />
          <span v-if="form.processing">Iniciando...</span>
          <span v-else>Iniciar Sesión</span>
        </Button>
      </Field>
    </FieldGroup>
  </form>
  <Button  variant="outline" @click="router.visit('/register')" class="mt-2 w-full rounded-full border-vino bg-transparent text-vino hover:bg-vino-subtle hover:text-vino font-semibold flex items-center justify-center gap-2">
    Registrarse
  </Button>
</template>
