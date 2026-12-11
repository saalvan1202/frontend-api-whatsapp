<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Mail, MoreHorizontal, Pencil, Plus, Send, Smartphone, Trash2, UserPlus } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import {
    DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { colorAvatar, iniciales } from './Chat/util';

const props = defineProps({
    colaboradores: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
    dispositivos: { type: Array, default: () => [] },
});

const modal = ref(false);
const editando = ref(null);

const form = useForm({
    name: '', apellido_paterno: '', apellido_materno: '', email: '', id_rol: '', dispositivos: [], estado: 'A',
});

const nombreDispositivo = (id) => {
    const d = props.dispositivos.find((x) => x.id === id);
    return d ? (d.numero ? `+${d.numero}` : d.nombre) : '—';
};

const sinAreas = computed(() => !props.areas.length);

const abrir = (u = null) => {
    editando.value = u;
    form.clearErrors();
    form.name = u?.name || '';
    form.apellido_paterno = u?.apellido_paterno || '';
    form.apellido_materno = u?.apellido_materno || '';
    form.email = u?.email || '';
    form.id_rol = u?.id_rol || props.areas[0]?.id || '';
    // Con un solo número se marca solo.
    form.dispositivos = u ? [...u.dispositivos] : (props.dispositivos.length === 1 ? [props.dispositivos[0].id] : []);
    form.estado = u?.estado || 'A';
    modal.value = true;
};

const guardar = () => {
    const opciones = { preserveScroll: true, onSuccess: () => { modal.value = false; } };
    if (editando.value) {
        form.transform(({ email, ...resto }) => resto).patch(route('usuarios.update', editando.value.id), opciones);
    } else {
        form.transform(({ estado, ...resto }) => resto).post(route('usuarios.store'), opciones);
    }
};

const reenviar = (u) => router.post(route('usuarios.reenviar', u.id), {}, { preserveScroll: true });

const alternarEstado = (u) => {
    router.patch(route('usuarios.update', u.id), {
        name: u.name,
        apellido_paterno: u.apellido_paterno,
        apellido_materno: u.apellido_materno,
        id_rol: u.id_rol,
        dispositivos: u.dispositivos,
        estado: u.estado === 'A' ? 'I' : 'A',
    }, { preserveScroll: true });
};

const eliminar = (u) => {
    if (confirm(`¿Eliminar a ${u.name}? Sus chats derivados quedarán sin asignar.`)) {
        router.delete(route('usuarios.destroy', u.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Colaboradores" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-display text-xl text-ink font-medium">Colaboradores</h2>
                <PrimaryButton :disabled="sinAreas || !dispositivos.length" @click="abrir()"><UserPlus class="mr-1.5 size-4" /> Agregar colaborador</PrimaryButton>
            </div>
        </template>

        <div class="space-y-4">
            <AvisoFlash :claves="['error', 'email']" />

            <div v-if="sinAreas" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                Primero crea al menos un área (por ejemplo Soporte o Ventas).
                <Link :href="route('roles')" class="font-semibold underline">Crear áreas</Link>
            </div>
            <div v-else-if="!dispositivos.length" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                Primero conecta un número de WhatsApp.
                <Link :href="route('dispositivos')" class="font-semibold underline">Ir a dispositivos</Link>
            </div>

            <p class="text-sm text-ink/60">
                Al agregar un colaborador le llega un correo para crear su contraseña. Solo verá los números que le asignes,
                y en el chat solo los chats que le derives (salvo que su área tenga "Ver todos los chats").
            </p>

            <div v-if="!colaboradores.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                <UserPlus class="mx-auto size-10 text-ink/30" />
                <p class="mt-3 font-semibold text-ink">Aún no tienes colaboradores</p>
                <p class="mt-1 text-sm text-ink/60">Agrega a las personas de Soporte o Ventas para derivarles chats.</p>
            </div>

            <div v-else class="overflow-hidden rounded-2xl border border-border bg-card shadow-soft">
                <div
                    v-for="u in colaboradores"
                    :key="u.id"
                    class="flex flex-wrap items-center gap-4 border-b border-border px-4 py-3 last:border-b-0 sm:flex-nowrap"
                    :class="{ 'opacity-60': u.estado !== 'A' }"
                >
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white" :class="colorAvatar(u.email)">
                        {{ iniciales(`${u.name} ${u.apellido_paterno || ''}`) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-ink">{{ u.name }} {{ u.apellido_paterno }} {{ u.apellido_materno }}</p>
                        <p class="flex items-center gap-1 truncate text-sm text-ink/60"><Mail class="size-3.5 shrink-0" /> {{ u.email }}</p>
                    </div>
                    <span class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs font-semibold text-vino">{{ u.area || 'Sin área' }}</span>
                    <div class="flex max-w-60 flex-wrap gap-1">
                        <span v-for="d in u.dispositivos" :key="d" class="flex items-center gap-1 rounded-full bg-surface px-2 py-0.5 text-xs tabular-nums text-ink/70">
                            <Smartphone class="size-3" /> {{ nombreDispositivo(d) }}
                        </span>
                    </div>
                    <span
                        class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                        :class="u.estado !== 'A' ? 'bg-ink/10 text-ink/60'
                            : u.invitacionVencida ? 'bg-red-50 text-red-700'
                            : u.pendiente ? 'bg-amber-50 text-amber-700'
                            : 'bg-emerald-50 text-emerald-700'"
                    >
                        {{ u.estado !== 'A' ? 'Desactivado' : u.invitacionVencida ? 'Invitación vencida' : u.pendiente ? 'Invitación enviada' : 'Activo' }}
                    </span>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-surface hover:text-ink" title="Acciones"><MoreHorizontal class="size-5" /></button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="min-w-48 border-border bg-card text-ink">
                            <DropdownMenuItem class="cursor-pointer" @click="abrir(u)"><Pencil class="mr-2 size-4" /> Editar</DropdownMenuItem>
                            <DropdownMenuItem v-if="u.pendiente" class="cursor-pointer" @click="reenviar(u)"><Send class="mr-2 size-4" /> Reenviar invitación</DropdownMenuItem>
                            <DropdownMenuItem class="cursor-pointer" @click="alternarEstado(u)">{{ u.estado === 'A' ? 'Desactivar' : 'Activar' }}</DropdownMenuItem>
                            <DropdownMenuSeparator class="bg-border" />
                            <DropdownMenuItem class="cursor-pointer text-red-600 focus:text-red-600" @click="eliminar(u)"><Trash2 class="mr-2 size-4" /> Eliminar</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>

        <Modal :show="modal" max-width="lg" @close="modal = false">
            <form class="space-y-4 p-6" @submit.prevent="guardar">
                <h3 class="text-lg text-ink font-medium">{{ editando ? 'Editar colaborador' : 'Agregar colaborador' }}</h3>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <InputLabel for="name" value="Nombre" />
                        <TextInput id="name" v-model="form.name" class="mt-1 block w-full" required />
                        <InputError class="mt-1" :message="form.errors.name" />
                    </div>
                    <div>
                        <InputLabel for="ap" value="Apellido paterno" />
                        <TextInput id="ap" v-model="form.apellido_paterno" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <InputLabel for="am" value="Apellido materno" />
                        <TextInput id="am" v-model="form.apellido_materno" class="mt-1 block w-full" />
                    </div>
                </div>

                <div>
                    <InputLabel for="email" value="Correo" />
                    <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" :disabled="!!editando" required placeholder="persona@empresa.com" />
                    <p v-if="!editando" class="mt-1 text-xs text-ink/50">Le llegará un correo para crear su contraseña. Será su usuario para entrar.</p>
                    <InputError class="mt-1" :message="form.errors.email" />
                </div>

                <div>
                    <InputLabel for="area" value="Área" />
                    <select id="area" v-model="form.id_rol" required class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30">
                        <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.nombre }}</option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.id_rol" />
                </div>

                <div>
                    <InputLabel value="Números a los que tiene acceso" />
                    <div class="mt-2 space-y-2">
                        <label v-for="d in dispositivos" :key="d.id" class="flex cursor-pointer items-center gap-3 rounded-xl border border-border p-3 hover:bg-surface" :class="{ 'border-vino/40 bg-vino-subtle/50': form.dispositivos.includes(d.id) }">
                            <input v-model="form.dispositivos" type="checkbox" :value="d.id" class="rounded border-border text-vino focus:ring-vino/30" />
                            <Smartphone class="size-4 text-ink/50" />
                            <span class="text-sm text-ink">{{ d.nombre }}</span>
                            <span v-if="d.numero" class="ml-auto text-xs tabular-nums text-ink/60">+{{ d.numero }}</span>
                        </label>
                    </div>
                    <InputError class="mt-1" :message="form.errors.dispositivos || form.errors['dispositivos.0']" />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modal = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">
                        <Plus v-if="!editando" class="mr-1 size-4" />{{ editando ? 'Guardar' : 'Agregar y enviar invitación' }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
