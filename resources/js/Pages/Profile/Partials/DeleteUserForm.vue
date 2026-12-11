<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import ProfileSection from './ProfileSection.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { Trash2, AlertTriangle } from 'lucide-vue-next';

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;
    nextTick(() => passwordInput.value.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;
    form.reset();
    form.clearErrors();
};
</script>

<template>
    <ProfileSection
        title="Eliminar cuenta"
        description="Esta acción es permanente y no se puede deshacer."
        :icon="Trash2"
        danger
    >
        <p class="text-sm text-ink/70 leading-relaxed">
            Al eliminar tu cuenta se borrarán de forma permanente todos tus datos. Antes de continuar, descarga
            cualquier información que quieras conservar.
        </p>

        <template #actions>
            <DangerButton @click="confirmUserDeletion">Eliminar mi cuenta</DangerButton>
        </template>

        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6 bg-card">
                <div class="flex items-start gap-4">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                        <AlertTriangle class="size-5" />
                    </div>
                    <div>
                        <h2 class="font-display text-lg text-ink font-medium">¿Seguro que quieres eliminar tu cuenta?</h2>
                        <p class="mt-1 text-sm text-ink/65">
                            Se borrarán de forma permanente todos tus datos. Escribe tu contraseña para confirmar.
                        </p>
                    </div>
                </div>

                <div class="mt-6">
                    <InputLabel for="delete_password" value="Contraseña" class="sr-only" />
                    <TextInput
                        id="delete_password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="block w-full"
                        placeholder="Tu contraseña"
                        autocomplete="current-password"
                        @keyup.enter="deleteUser"
                    />
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="closeModal">Cancelar</SecondaryButton>
                    <DangerButton :loading="form.processing" @click="deleteUser">Eliminar cuenta</DangerButton>
                </div>
            </div>
        </Modal>
    </ProfileSection>
</template>
