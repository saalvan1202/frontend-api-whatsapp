<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { UserPlus } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    token: { type: String, required: true },
    valida: { type: Boolean, default: false },
    nombre: { type: String, default: null },
    email: { type: String, default: null },
    cuenta: { type: String, default: null },
    area: { type: String, default: null },
});

const form = useForm({ password: '', password_confirmation: '', telefono: '' });

const enviar = () => {
    form.post(route('invitacion.aceptar', props.token), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Activa tu cuenta" />

        <div v-if="!valida" class="text-center">
            <h1 class="font-display text-xl text-ink font-medium">Invitación no válida</h1>
            <p class="mt-2 text-sm text-ink/70">El enlace venció o ya se usó. Pide al administrador de la cuenta que te reenvíe la invitación.</p>
            <Link :href="route('login')" class="mt-6 inline-block font-semibold text-vino hover:underline">Ir a iniciar sesión</Link>
        </div>

        <template v-else>
            <div class="text-center">
                <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-vino-subtle text-vino">
                    <UserPlus class="size-7" />
                </div>
                <h1 class="font-display text-xl text-ink font-medium">¡Hola, {{ nombre }}!</h1>
                <p class="mt-2 text-sm text-ink/70">
                    <strong class="text-ink">{{ cuenta }}</strong> te agregó a su equipo<template v-if="area"> en <strong class="text-ink">{{ area }}</strong></template>.
                    Crea tu contraseña para empezar.
                </p>
            </div>

            <form class="mt-6 space-y-4" @submit.prevent="enviar">
                <div>
                    <InputLabel value="Correo (tu usuario)" />
                    <TextInput :model-value="email" type="email" class="mt-1 block w-full opacity-70" disabled />
                </div>
                <div>
                    <InputLabel for="password" value="Contraseña" />
                    <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required autofocus autocomplete="new-password" />
                    <InputError class="mt-2" :message="form.errors.password" />
                </div>
                <div>
                    <InputLabel for="password_confirmation" value="Repite la contraseña" />
                    <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                </div>
                <div>
                    <InputLabel for="telefono" value="Tu WhatsApp (opcional)" />
                    <TextInput id="telefono" v-model="form.telefono" type="tel" inputmode="tel" maxlength="25" class="mt-1 block w-full" placeholder="51 999 999 999" autocomplete="tel" />
                    <p class="mt-1 text-xs text-ink/50">Te avisamos aquí cuando te deriven un chat o te asignen un caso. Igual te llega por correo.</p>
                    <InputError class="mt-2" :message="form.errors.telefono" />
                </div>

                <PrimaryButton class="w-full justify-center" :disabled="form.processing">
                    {{ form.processing ? 'Activando…' : 'Activar mi cuenta' }}
                </PrimaryButton>
            </form>
        </template>
    </GuestLayout>
</template>
