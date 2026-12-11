<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-2xl text-prime-navy leading-tight tracking-tight">
                    Dispositivos WhatsApp
                </h2>
                <span v-if="limiteAlcanzado" class="rounded-xl bg-vino-subtle px-3 py-2 text-xs font-semibold text-vino">Número del negocio: solo puedes tener uno</span>
                <PrimaryButton v-else @click="openCreateModal" class="!bg-prime-red hover:!bg-prime-red-hover !text-white font-bold border-none shadow-cta transition-all hover:scale-105 active:scale-95">
                    <Plus class="w-4 h-4 mr-2" />
                    Nuevo Dispositivo
                </PrimaryButton>
            </div>
        </template>

        <div class="py-2">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <AvisoFlash class="mb-4" />
                <DataTable 
                    :columns="columns" 
                    :data="dispositivosData" 
                    filter-key="name"
                />
            </div>
        </div>

        <!-- Perfil del dispositivo -->
        <Sheet :open="!!perfil" @update:open="(v) => { if (!v) perfil = null }">
            <SheetContent class="bg-card border-border text-ink overflow-y-auto">
                <template v-if="perfil">
                    <SheetHeader>
                        <SheetTitle class="text-ink">Perfil del dispositivo</SheetTitle>
                        <SheetDescription>Datos de la cuenta de WhatsApp vinculada.</SheetDescription>
                    </SheetHeader>

                    <div class="mt-6 flex flex-col items-center text-center">
                        <img
                            v-if="perfil.profilePicUrl"
                            :src="perfil.profilePicUrl"
                            alt=""
                            referrerpolicy="no-referrer"
                            class="h-24 w-24 rounded-full object-cover ring-2 ring-border"
                        />
                        <div v-else class="flex h-24 w-24 items-center justify-center rounded-full bg-surface-2 text-ink/40">
                            <UserRound class="h-10 w-10" />
                        </div>

                        <p class="mt-4 text-lg font-bold text-ink">{{ perfil.profileName || 'Sin nombre' }}</p>
                        <p class="text-sm text-ink/60 tabular-nums">{{ perfil.ownerJid ? `+${perfil.ownerJid}` : 'Sin número vinculado' }}</p>

                        <span
                            class="mt-3 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1"
                            :class="estadoPerfil.cls"
                        >
                            <span class="h-1.5 w-1.5 rounded-full" :class="estadoPerfil.dot"></span>
                            {{ estadoPerfil.label }}
                        </span>
                    </div>

                    <div v-if="perfil.contadores" class="mt-6 grid grid-cols-3 gap-2 text-center">
                        <div v-for="c in contadores" :key="c.label" class="rounded-xl bg-surface p-3">
                            <p class="text-lg font-bold text-ink tabular-nums">{{ c.valor ?? '—' }}</p>
                            <p class="text-[11px] text-ink/60">{{ c.label }}</p>
                        </div>
                    </div>

                    <dl class="mt-6 divide-y divide-border text-sm">
                        <div v-for="d in detalles" :key="d.label" class="flex justify-between gap-4 py-3">
                            <dt class="text-ink/60 shrink-0">{{ d.label }}</dt>
                            <dd class="text-ink text-right break-all" :class="{ 'font-mono text-xs': d.mono }">{{ d.valor || '—' }}</dd>
                        </div>
                    </dl>
                </template>
            </SheetContent>
        </Sheet>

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
import AvisoFlash from '@/Components/AvisoFlash.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import Modal from '@/Components/Modal.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Plus, UserRound } from 'lucide-vue-next';
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { getColumns, STATUS } from './Dispositivos/columns';

const props = defineProps({
    dispositivos: {
        type: Array,
        default: () => []
    },
    // Máximo de dispositivos (super admin: 1, el número del negocio). null = sin límite.
    limite: {
        type: Number,
        default: null
    }
});

const limiteAlcanzado = computed(() => props.limite !== null && props.dispositivos.length >= props.limite);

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

// Perfil (panel lateral)
const perfil = ref(null);

const formatoFecha = (valor) => valor
    ? new Date(valor).toLocaleString('es-PE', { dateStyle: 'medium', timeStyle: 'short' })
    : null;

const estadoPerfil = computed(() => STATUS[perfil.value?.connectionStatus] || STATUS.close);

const contadores = computed(() => [
    { label: 'Mensajes', valor: perfil.value?.contadores?.mensajes },
    { label: 'Contactos', valor: perfil.value?.contadores?.contactos },
    { label: 'Chats', valor: perfil.value?.contadores?.chats },
]);

const detalles = computed(() => [
    { label: 'Instancia', valor: perfil.value?.name, mono: true },
    { label: 'Conectado desde', valor: formatoFecha(perfil.value?.conectado_en) },
    { label: 'Creado', valor: formatoFecha(perfil.value?.created_at) },
]);

const columns = getColumns({
    onEdit: openEditModal,
    onProfile: (dispositivo) => { perfil.value = dispositivo; },
});
</script>