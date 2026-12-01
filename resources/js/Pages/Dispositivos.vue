<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-2xl text-prime-navy leading-tight tracking-tight">
                    Dispositivos WhatsApp
                </h2>
                <PrimaryButton @click="openCreateModal" class="!bg-prime-red hover:!bg-prime-red-hover !text-white font-bold border-none shadow-cta transition-all hover:scale-105 active:scale-95">
                    <Plus class="w-4 h-4 mr-2" />
                    Nuevo Dispositivo
                </PrimaryButton>
            </div>
        </template>

        <div class="py-2">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <DataTable 
                    :columns="columns" 
                    :data="dispositivosData" 
                    filter-key="name"
                />
            </div>
        </div>

        <!-- Modal para Crear/Editar -->
        <Modal :show="showingModal" @close="closeModal">
            <div class="p-6">
                <h2 class="text-lg font-bold text-slate-900 mb-4">
                    {{ isEditing ? 'Editar Dispositivo' : 'Nuevo Dispositivo' }}
                </h2>
                
                <form @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="instanceName" value="Nombre de la Instancia" />
                            <TextInput
                                id="instanceName"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="form.instanceName"
                                required
                                autofocus
                                placeholder="Ej: WhatsApp Principal"
                            />
                            <InputError class="mt-2" :message="form.errors.instanceName" />
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end gap-3">
                        <SecondaryButton @click="closeModal"> Cancelar </SecondaryButton>
                        <PrimaryButton :loading="form.processing" :disabled="form.processing">
                            {{ isEditing ? 'Guardar Cambios' : 'Crear Instancia' }}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Modal from '@/Components/Modal.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Plus } from 'lucide-vue-next';
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { getColumns } from './Dispositivos/columns';

const props = defineProps({
    dispositivos: {
        type: Array,
        default: () => []
    }
});

const dispositivosData = computed(() => props.dispositivos && props.dispositivos.length > 0 ? props.dispositivos : []);

// Modal state
const showingModal = ref(false);
const isEditing = ref(false);
const editingId = ref(null);

const form = useForm({
    instanceName: '',
});

const openCreateModal = () => {
    isEditing.value = false;
    form.reset();
    form.clearErrors();
    showingModal.value = true;
};

const openEditModal = (dispositivo) => {
    isEditing.value = true;
    editingId.value = dispositivo.name;
    form.instanceName = dispositivo.name;
    form.clearErrors();
    showingModal.value = true;
};

const closeModal = () => {
    showingModal.value = false;
};

const submit = () => {
    if (isEditing.value) {
        form.patch(route('dispositivos.update', editingId.value), {
            onSuccess: () => closeModal(),
        });
    } else {
        form.post(route('dispositivos.store'), {
            onSuccess: () => closeModal(),
        });
    }
};

const columns = getColumns({
    onEdit: openEditModal
});
</script>