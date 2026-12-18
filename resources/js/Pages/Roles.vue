<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, ShieldCheck, Trash2, Users } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    roles: { type: Array, default: () => [] },
    catalogo: { type: Array, default: () => [] },
});

const modal = ref(false);
const editando = ref(null);

const form = useForm({ nombre: '', descripcion: '', permisos: [] });

// Plantillas rápidas para empezar.
const SUGERENCIAS = {
    Soporte: ['chats.responder', 'chats.resolver', 'chats.derivar', 'crm.gestionar'],
    Ventas: ['chats.responder', 'chats.resolver', 'contactos.ver', 'crm.gestionar'],
};

const nombrePermiso = (clave) => props.catalogo.find((p) => p.clave === clave)?.nombre || clave;

const abrir = (rol = null) => {
    editando.value = rol;
    form.clearErrors();
    form.nombre = rol?.nombre || '';
    form.descripcion = rol?.descripcion || '';
    // Solo los que se eligen (los base, como el CRM de sus casos, no se guardan en el área).
    form.permisos = (rol?.permisos || ['chats.responder', 'chats.resolver']).filter((p) => props.catalogo.some((c) => c.clave === p));
    modal.value = true;
};

const usarSugerencia = (nombre) => {
    form.nombre = nombre;
    form.permisos = [...SUGERENCIAS[nombre]];
};

const guardar = () => {
    const opciones = { preserveScroll: true, onSuccess: () => { modal.value = false; } };
    editando.value
        ? form.patch(route('roles.update', editando.value.id), opciones)
        : form.post(route('roles.store'), opciones);
};

const eliminar = (rol) => {
    if (confirm(`¿Eliminar el área "${rol.nombre}"?`)) {
        router.delete(route('roles.destroy', rol.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Áreas y permisos" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Equipo" titulo="Áreas y" acento="permisos">
                <PrimaryButton @click="abrir()"><Plus class="mr-1.5 size-4" /> Nueva área</PrimaryButton>
            </Cabecera>
        </template>

        <div class="space-y-4">
            <AvisoFlash />

            <p class="text-sm text-ink/60">
                Cada colaborador pertenece a un área. El área define qué puede hacer en el chat.
                Ver y responder los chats que le derivas, y dejar notas internas, lo puede hacer cualquiera.
                <Link :href="route('usuarios')" class="font-semibold text-vino hover:underline">Ir a colaboradores →</Link>
            </p>

            <div v-if="!roles.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                <ShieldCheck class="mx-auto size-10 text-ink/30" />
                <p class="mt-3 font-semibold text-ink">Aún no tienes áreas</p>
                <p class="mt-1 text-sm text-ink/60">Crea por ejemplo "Soporte" y "Ventas" para agregar a tu equipo.</p>
                <PrimaryButton class="mt-4" @click="abrir()">Crear la primera área</PrimaryButton>
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div v-for="rol in roles" :key="rol.id" class="flex flex-col rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-lg font-bold text-ink">{{ rol.nombre }}</p>
                            <p v-if="rol.descripcion" class="text-sm text-ink/60">{{ rol.descripcion }}</p>
                        </div>
                        <span class="flex shrink-0 items-center gap-1 rounded-full bg-surface px-2 py-0.5 text-xs text-ink/70">
                            <Users class="size-3.5" /> {{ rol.usuarios_count }}
                        </span>
                    </div>
                    <div class="mt-4 flex flex-1 flex-wrap content-start gap-1.5">
                        <span v-for="p in rol.permisos || []" :key="p" class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs font-medium text-vino">{{ nombrePermiso(p) }}</span>
                        <span v-if="!(rol.permisos || []).length" class="text-xs text-ink/50">Solo lectura de sus chats derivados</span>
                    </div>
                    <div class="mt-4 flex justify-end gap-1 border-t border-border pt-3">
                        <button type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-ink/70 hover:bg-surface hover:text-ink" @click="abrir(rol)">
                            <Pencil class="size-4" /> Editar
                        </button>
                        <button type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-ink/70 hover:bg-red-50 hover:text-red-600" @click="eliminar(rol)">
                            <Trash2 class="size-4" /> Eliminar
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <Modal :show="modal" max-width="lg" @close="modal = false">
            <form class="space-y-4 p-6" @submit.prevent="guardar">
                <h3 class="text-lg text-ink font-medium">{{ editando ? 'Editar área' : 'Nueva área' }}</h3>

                <div v-if="!editando" class="flex flex-wrap items-center gap-2 text-xs text-ink/60">
                    Empezar con:
                    <button v-for="(_, nombre) in SUGERENCIAS" :key="nombre" type="button" class="rounded-full border border-border px-3 py-1 font-semibold text-ink hover:border-vino hover:text-vino" @click="usarSugerencia(nombre)">{{ nombre }}</button>
                </div>

                <div>
                    <InputLabel for="nombre" value="Nombre" />
                    <TextInput id="nombre" v-model="form.nombre" class="mt-1 block w-full" required placeholder="Ej: Soporte" />
                    <InputError class="mt-1" :message="form.errors.nombre" />
                </div>
                <div>
                    <InputLabel for="descripcion" value="Descripción (opcional)" />
                    <TextInput id="descripcion" v-model="form.descripcion" class="mt-1 block w-full" placeholder="Ej: Atiende reclamos y dudas técnicas" />
                </div>

                <div>
                    <InputLabel value="Permisos" />
                    <div class="mt-2 space-y-2">
                        <label v-for="p in catalogo" :key="p.clave" class="flex cursor-pointer items-start gap-3 rounded-xl border border-border p-3 hover:bg-surface" :class="{ 'border-vino/40 bg-vino-subtle/50': form.permisos.includes(p.clave) }">
                            <input v-model="form.permisos" type="checkbox" :value="p.clave" class="mt-0.5 rounded border-border text-vino focus:ring-vino/30" />
                            <span>
                                <span class="block text-sm font-semibold text-ink">{{ p.nombre }}</span>
                                <span class="block text-xs text-ink/60">{{ p.descripcion }}</span>
                            </span>
                        </label>
                    </div>
                    <InputError class="mt-1" :message="form.errors.permisos" />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modal = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">{{ editando ? 'Guardar' : 'Crear área' }}</PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
