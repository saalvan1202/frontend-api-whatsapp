<template>
    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="API WhatsApp" titulo="Tus" acento="dispositivos" descripcion="Los números de WhatsApp conectados a tu cuenta.">
                <span v-if="limiteAlcanzado" class="rounded-full bg-vino-subtle px-4 py-2 text-xs font-medium text-vino">Número del negocio: solo puedes tener uno</span>
                <PrimaryButton v-else @click="openCreateModal" class="shadow-cta">
                    <Plus class="w-4 h-4 mr-1" />
                    Nuevo dispositivo
                </PrimaryButton>
            </Cabecera>
        </template>

        <div>
            <div>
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

                    <p v-if="perfil.contadores" class="mt-6 text-xs text-ink/50">Desde que se vinculó el número.</p>
                    <div v-if="perfil.contadores" class="mt-2 grid grid-cols-3 gap-2 text-center">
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
                <h2 class="text-lg text-slate-900 mb-4 font-medium">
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
import Cabecera from '@/Components/Cabecera.vue';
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
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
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
    { label: 'Enviados', valor: perfil.value?.contadores?.enviados },
    { label: 'Recibidos', valor: perfil.value?.contadores?.recibidos },
    { label: 'Chats', valor: perfil.value?.contadores?.chats },
]);

const detalles = computed(() => [
    { label: 'Instancia', valor: perfil.value?.name, mono: true },
    { label: 'Vinculado desde', valor: formatoFecha(perfil.value?.vinculado_en) },
    { label: 'Última conexión', valor: formatoFecha(perfil.value?.conectado_en) },
    { label: 'Creado', valor: formatoFecha(perfil.value?.created_at) },
]);

// El estado de cada número se refresca solo cada 15 s mientras la página está a la vista
// (desconexiones desde el celular, o la API que cambia el estado un rato después).
let refresco = null;
onMounted(() => {
    refresco = setInterval(() => {
        if (document.hidden || showingModal.value) return;
        router.reload({ only: ['dispositivos'], preserveScroll: true, preserveState: true, showProgress: false, headers: { 'X-Silencioso': '1' } });
    }, 15000);
});
onBeforeUnmount(() => clearInterval(refresco));

const columns = getColumns({
    onEdit: openEditModal,
    onProfile: (dispositivo) => { perfil.value = dispositivo; },
});
</script>