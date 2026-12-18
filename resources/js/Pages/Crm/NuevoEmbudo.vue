<script setup>
// Nuevo embudo desde una plantilla o en blanco (el "+" de la sección Embudos del menú).
// Al crearlo, el servidor abre su tablero con el editor para ajustarlo.
import { useForm } from '@inertiajs/vue3';
import { Headset, KanbanSquare, ShoppingBag, Ticket } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';

defineProps({
    show: { type: Boolean, default: false },
    plantillas: { type: Array, default: () => [] },
});
const emit = defineEmits(['cerrar']);

const ICONOS = { ventas: ShoppingBag, soporte: Headset, tickets: Ticket };
const EN_BLANCO = { clave: '', nombre: 'En blanco', descripcion: 'Empieza con 3 etapas básicas y arma tu proceso.', etapas: ['Nuevo', 'En proceso', 'Terminado'] };

const nuevo = useForm({ plantilla: 'ventas', nombre: '' });
const crear = () => {
    nuevo.transform((d) => ({ ...d, plantilla: d.plantilla || null })).post(route('crm.embudos.store'), {
        onSuccess: () => { nuevo.reset(); emit('cerrar'); },
    });
};
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('cerrar')">
        <form class="space-y-5 p-6" @submit.prevent="crear">
            <div>
                <p class="antetitulo mb-1.5">Pipeline</p>
                <h3 class="text-2xl font-normal text-ink">Nuevo <span class="acento">embudo</span></h3>
                <p class="mt-1 text-sm text-ink/60">Elige una plantilla para empezar; luego ajustas sus etapas en su propio tablero.</p>
            </div>
            <p v-if="nuevo.errors.error" class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ nuevo.errors.error }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <button
                    v-for="p in [...plantillas, EN_BLANCO]"
                    :key="p.clave"
                    type="button"
                    class="rounded-2xl border p-4 text-left transition"
                    :class="nuevo.plantilla === p.clave ? 'border-vino bg-vino-subtle/50 ring-2 ring-vino/20' : 'border-border hover:border-vino/40'"
                    @click="nuevo.plantilla = p.clave"
                >
                    <p class="flex items-center gap-2 font-medium text-ink">
                        <component :is="ICONOS[p.clave] || KanbanSquare" class="size-4 text-vino" /> {{ p.nombre }}
                    </p>
                    <p class="mt-1 text-xs text-ink/60">{{ p.descripcion }}</p>
                    <p class="mt-2 text-[11px] leading-relaxed text-ink/40">{{ p.etapas.join(' › ') }}</p>
                </button>
            </div>
            <label class="block text-sm">
                <span class="mb-1 block font-medium text-ink">Nombre (opcional)</span>
                <input v-model="nuevo.nombre" maxlength="80" placeholder="Ej: Ventas de cursos" class="w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30" />
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" class="rounded-full px-4 py-2 text-sm font-medium text-ink/60 hover:bg-surface" @click="emit('cerrar')">Cancelar</button>
                <button type="submit" :disabled="nuevo.processing" class="rounded-full bg-vino px-5 py-2 text-sm font-medium text-vino-fg hover:bg-vino-hover disabled:opacity-50">Crear y configurar</button>
            </div>
        </form>
    </Modal>
</template>
