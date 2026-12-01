<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import ProfileSection from './ProfileSection.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { KeyRound, CheckCircle2 } from 'lucide-vue-next';

const passwordInput = ref(null);
const currentPasswordInput = ref(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value.focus();
            }
        },
    });
};
</script>

<template>
    <ProfileSection
        title="Contraseña"
        description="Usa una contraseña larga y difícil de adivinar para mantener tu cuenta segura."
        :icon="KeyRound"
    >
        <form id="form-password" @submit.prevent="updatePassword" class="space-y-5">
            <div>
                <InputLabel for="current_password" value="Contraseña actual" />
                <TextInput id="current_password" ref="currentPasswordInput" v-model="form.current_password" type="password" class="mt-1.5 block w-full" autocomplete="current-password" />
                <InputError :message="form.errors.current_password" class="mt-2" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <InputLabel for="password" value="Nueva contraseña" />
                    <TextInput id="password" ref="passwordInput" v-model="form.password" type="password" class="mt-1.5 block w-full" autocomplete="new-password" />
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>
                <div>
                    <InputLabel for="password_confirmation" value="Confirmar nueva contraseña" />
                    <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1.5 block w-full" autocomplete="new-password" />
                    <InputError :message="form.errors.password_confirmation" class="mt-2" />
                </div>
            </div>
        </form>

        <template #actions>
            <Transition enter-active-class="transition ease-in-out" enter-from-class="opacity-0" leave-active-class="transition ease-in-out" leave-to-class="opacity-0">
                <p v-if="form.recentlySuccessful" class="inline-flex items-center gap-1.5 text-sm text-emerald-700 dark:text-emerald-300">
                    <CheckCircle2 class="size-4" /> Contraseña actualizada
                </p>
            </Transition>
            <PrimaryButton type="submit" form="form-password" :loading="form.processing">
                Actualizar contraseña
            </PrimaryButton>
        </template>
    </ProfileSection>
</template>
