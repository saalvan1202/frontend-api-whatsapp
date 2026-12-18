<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import ProfileSection from './ProfileSection.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { UserRound, CheckCircle2 } from 'lucide-vue-next';

defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
});

const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    apellido_paterno: user.apellido_paterno ?? '',
    apellido_materno: user.apellido_materno ?? '',
    email: user.email,
    telefono: user.telefono ?? '',
});

const guardar = () => form.patch(route('profile.update'), { preserveScroll: true });
</script>

<template>
    <ProfileSection
        title="Información personal"
        description="Actualiza tu nombre y el correo con el que inicias sesión."
        :icon="UserRound"
    >
        <form id="form-perfil" @submit.prevent="guardar" class="space-y-5">
            <div>
                <InputLabel for="name" value="Nombres" />
                <TextInput id="name" type="text" class="mt-1.5 block w-full" v-model="form.name" required autocomplete="given-name" />
                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <InputLabel for="apellido_paterno" value="Apellido paterno" />
                    <TextInput id="apellido_paterno" type="text" class="mt-1.5 block w-full" v-model="form.apellido_paterno" autocomplete="family-name" />
                    <InputError class="mt-2" :message="form.errors.apellido_paterno" />
                </div>
                <div>
                    <InputLabel for="apellido_materno" value="Apellido materno" />
                    <TextInput id="apellido_materno" type="text" class="mt-1.5 block w-full" v-model="form.apellido_materno" autocomplete="additional-name" />
                    <InputError class="mt-2" :message="form.errors.apellido_materno" />
                </div>
            </div>

            <div>
                <InputLabel for="email" value="Correo electrónico" />
                <TextInput id="email" type="email" class="mt-1.5 block w-full" v-model="form.email" required autocomplete="username" />
                <InputError class="mt-2" :message="form.errors.email" />
                <p class="mt-1.5 text-xs text-ink/50">Si cambias el correo tendrás que verificarlo de nuevo.</p>
            </div>

            <div>
                <InputLabel for="telefono" value="WhatsApp" />
                <TextInput id="telefono" type="tel" inputmode="tel" maxlength="25" class="mt-1.5 block w-full" v-model="form.telefono" placeholder="51 999 999 999" autocomplete="tel" />
                <InputError class="mt-2" :message="form.errors.telefono" />
                <p class="mt-1.5 text-xs text-ink/50">Te avisamos por aquí (y por correo) cuando te deriven un chat o te asignen un caso.</p>
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null"
                 class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                Tu correo electrónico aún no está verificado.
                <Link :href="route('verification.send')" method="post" as="button" class="font-semibold underline underline-offset-2 hover:no-underline">
                    Reenviar el correo de verificación
                </Link>
                <p v-show="status === 'verification-link-sent'" class="mt-2 font-medium text-emerald-700 dark:text-emerald-300">
                    Te enviamos un nuevo enlace de verificación.
                </p>
            </div>
        </form>

        <template #actions>
            <Transition enter-active-class="transition ease-in-out" enter-from-class="opacity-0" leave-active-class="transition ease-in-out" leave-to-class="opacity-0">
                <p v-if="form.recentlySuccessful" class="inline-flex items-center gap-1.5 text-sm text-emerald-700 dark:text-emerald-300">
                    <CheckCircle2 class="size-4" /> Cambios guardados
                </p>
            </Transition>
            <PrimaryButton type="submit" form="form-perfil" :loading="form.processing" :disabled="!form.isDirty">
                Guardar cambios
            </PrimaryButton>
        </template>
    </ProfileSection>
</template>
