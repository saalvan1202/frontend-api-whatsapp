<script setup>
import DataTable from '@/Components/ui/DataTable.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { computed, ref } from 'vue';
import { getColumns } from './Roles/columns';
import { PlusCircle } from 'lucide-vue-next';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';

//VARIABLES
const showingModal=ref(false)
const isEditing=ref(false)
const form=useForm({
    nombre:"",
    slug:""
})

const props=defineProps({
    roles:{
        type:Array,
        default:()=>[]
    }
})

const columns=getColumns({
    onEdit:()=>[]
})

//FUNCIONES

const openCreateModal=()=>{
    isEditing.value=false
    form.reset()
    form.clearErrors()
    showingModal.value=true

}

const closeModal = ()=>{
    showingModal.value=false
}
const rolesData=computed(()=>props.roles && props.roles.length > 0 ? props.roles : [])

const submit = () =>{
    console.log(form);
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-2xl text-prime-navy leading-tight tracking-tight">
                    Roles de Acceso
                </h2>
                <PrimaryButton @click="openCreateModal" class="!bg-prime-red hover:!bg-prime-red-hover !text-white font-bold border-none shadow-cta transition-all hover:scale-105 active:scale-95">
                    <PlusCircle class="w-4 h-4 mr-2" />
                    Nuevo Rol
                </PrimaryButton>
            </div>
        </template>
        <DataTable :data="rolesData" :columns="columns"/>
              <!-- Modal para Crear/Editar -->
        <Modal :show="showingModal" @close="closeModal">
            <div class="p-6">
                <h2 class="text-lg font-bold text-slate-900 mb-4">
                    {{ isEditing ? 'Editar Rol' : 'Nuevo Rol' }}
                </h2>
                
                <form @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="nombre" value="Nombre" />
                            <TextInput
                                id="nombre"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="form.nombre"
                                required
                                autofocus
                                placeholder="Ej: Usuarios"
                            />
                            <InputError class="mt-2" :message="form.errors.nombre" />
                        </div>
                        <div>
                            <InputLabel for="slug" value="Path" />
                            <TextInput
                                id="slug"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="form.slug"
                                required
                                autofocus
                                placeholder="Ej: admin"
                            />
                            <InputError class="mt-2" :message="form.errors.slug" />
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end gap-3">
                        <SecondaryButton @click="closeModal"> Cancelar </SecondaryButton>
                        <PrimaryButton :loading="form.processing" :disabled="form.processing">
                            {{ isEditing ? 'Guardar Cambios' : 'Crear Rol' }}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
