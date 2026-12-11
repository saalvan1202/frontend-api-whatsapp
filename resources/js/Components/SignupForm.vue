<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"
import { Button } from "@/Components/ui/button"
import LoadingSpinner from "@/Components/LoadingSpinner.vue"
import {
  Field,
  FieldDescription,
  FieldGroup,
  FieldLabel,
} from "@/Components/ui/field"
import { Input } from "@/Components/ui/input"
import { useForm } from "@inertiajs/vue3";

const form = useForm({
    name: '',
    email: '',
    apellido_paterno:'',
    apellido_materno:'',
    telefono: '51',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <form :class="cn('flex flex-col gap-6', props.class)" @submit.prevent="submit">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold text-prime-navy dark:text-white">
          Crea tu Cuenta
        </h1>
        <p class="text-prime-gray-text text-sm text-balance">
          Únete a la plataforma empresarial de Prime Code
        </p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <Field>
          <FieldLabel for="name">
            Nombre
          </FieldLabel>
          <Input id="name" type="text" placeholder="John" required v-model="form.name"/>
        </Field>

        <Field>
          <FieldLabel for="email">
            Correo Corporativo
          </FieldLabel>
          <Input id="email" type="email" placeholder="usuario@primecode.io" required v-model="form.email"/>
          <p v-if="form.errors.email" class="text-xs text-red-600">{{ form.errors.email }}</p>
        </Field>

        <Field>
          <FieldLabel for="apellido_paterno">
            Apellido Paterno
          </FieldLabel>
          <Input id="apellido_paterno" type="text" placeholder="Doe" required v-model="form.apellido_paterno"/>
        </Field>

        <Field>
          <FieldLabel for="apellido_materno">
            Apellido Materno
          </FieldLabel>
          <Input id="apellido_materno" type="text" placeholder="Smith" required v-model="form.apellido_materno"/>
        </Field>

        <Field class="sm:col-span-2">
          <FieldLabel for="telefono">
            Celular (WhatsApp)
          </FieldLabel>
          <Input id="telefono" type="tel" inputmode="tel" autocomplete="tel" placeholder="51 999 999 999" required v-model="form.telefono"/>
          <FieldDescription class="text-xs">
            Con código de país. Te enviaremos la confirmación de tu cuenta por WhatsApp.
          </FieldDescription>
          <p v-if="form.errors.telefono" class="text-xs text-red-600">{{ form.errors.telefono }}</p>
        </Field>

        <Field>
          <FieldLabel for="password">
            Contraseña
          </FieldLabel>
          <Input id="password" type="password" required v-model="form.password"/>
          <FieldDescription class="text-xs">
            Mínimo 8 caracteres.
          </FieldDescription>
          <p v-if="form.errors.password" class="text-xs text-red-600">{{ form.errors.password }}</p>
        </Field>

        <Field>
          <FieldLabel for="confirm-password">
            Confirmar Contraseña
          </FieldLabel>
          <Input id="confirm-password" type="password" required v-model="form.password_confirmation"/>
          <FieldDescription class="text-xs">
            Reescribe la contraseña.
          </FieldDescription>
        </Field>
      </div>

      <Field class="mt-2">
        <Button type="submit" :disabled="form.processing" class="w-full bg-prime-navy hover:bg-prime-navy-soft text-white font-bold flex items-center justify-center gap-2">
          <LoadingSpinner v-if="form.processing" size="sm" variant="white" inline />
          <span v-if="form.processing">Creando Cuenta...</span>
          <span v-else>Crear Cuenta</span>
        </Button>
      </Field>

      <FieldDescription class="text-center mt-2 text-xs">
        ¿Ya tienes cuenta?
        <a href="/login" class="font-bold text-prime-navy hover:text-prime-red underline transition-colors ml-1">
          Inicia Sesión aquí
        </a>
      </FieldDescription>
    </FieldGroup>
  </form>
</template>
