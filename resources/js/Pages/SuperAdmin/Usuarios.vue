<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Building, ChevronDown, ChevronLeft, ChevronRight, Mail, MessageCircle, MoreHorizontal, Phone, Search, Smartphone, UserPlus, Users, UserX,
} from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import {
    DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { colorAvatar, iniciales } from '../Chat/util';

const props = defineProps({
    usuarios: { type: Array, default: () => [] },
    paginacion: { type: Object, default: () => ({}) },
    filtros: { type: Object, default: () => ({}) },
    resumen: { type: Object, default: () => ({}) },
    negocioConectado: { type: Boolean, default: false },
});

const nf = new Intl.NumberFormat('es-PE');
const fmt = (v) => nf.format(v || 0);
const fecha = (f) => (f ? new Date(f.length === 10 ? `${f}T12:00:00` : f).toLocaleDateString('es-PE', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');

const ESTADOS = {
    activo: ['Activo', 'bg-emerald-50 text-emerald-700'],
    pendiente: ['Invitación enviada', 'bg-amber-50 text-amber-700'],
    desactivado: ['Desactivado', 'bg-ink/10 text-ink/60'],
};

// ── Filtros (en el servidor, con paginación) ──
const q = ref(props.filtros.q || '');
const ir = (cambios = {}) => router.get(route('super.usuarios'), {
    tipo: props.filtros.tipo,
    estado: props.filtros.estado || undefined,
    q: q.value || undefined,
    ...cambios,
}, { preserveState: true, preserveScroll: true, replace: true });

let espera = null;
watch(q, () => {
    clearTimeout(espera);
    espera = setTimeout(() => ir({ page: undefined }), 350);
});

const abiertos = ref(new Set());
const alternar = (id) => {
    const s = new Set(abiertos.value);
    s.has(id) ? s.delete(id) : s.add(id);
    abiertos.value = s;
};

const cambiarEstado = (u) => {
    const activar = u.estado === 'desactivado';
    const aviso = activar
        ? `¿Activar a ${u.nombre}?`
        : `¿Desactivar a ${u.nombre}? No podrá entrar${u.esCliente ? ', y su equipo tampoco' : ''}.`;
    if (confirm(aviso)) router.patch(route('super.usuarios.estado', u.id), { activo: activar }, { preserveScroll: true });
};

const reenviarConfirmacion = (u) => router.post(route('super.usuarios.confirmacion', u.id), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Usuarios" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="font-display text-xl text-ink font-medium">Usuarios</h2>
                <span class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs font-semibold text-vino">Super admin</span>
            </div>
        </template>

        <div class="space-y-6">
            <AvisoFlash />

            <!-- Resumen -->
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <button type="button" class="rounded-2xl border border-border bg-card p-5 text-left shadow-soft transition hover:border-vino/40" @click="ir({ tipo: 'clientes', page: undefined })">
                    <div class="flex items-center justify-between"><p class="text-sm text-ink/60">Clientes registrados</p><Building class="size-5 text-ink/30" /></div>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(resumen.clientes) }}</p>
                    <p class="mt-1 text-xs text-ink/50">{{ fmt(resumen.nuevos) }} nuevos en los últimos 30 días</p>
                </button>
                <button type="button" class="rounded-2xl border border-border bg-card p-5 text-left shadow-soft transition hover:border-vino/40" @click="ir({ tipo: 'colaboradores', page: undefined })">
                    <div class="flex items-center justify-between"><p class="text-sm text-ink/60">Colaboradores</p><Users class="size-5 text-ink/30" /></div>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(resumen.colaboradores) }}</p>
                    <p class="mt-1 text-xs text-ink/50">{{ fmt(resumen.conEquipo) }} clientes trabajan con equipo</p>
                </button>
                <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <div class="flex items-center justify-between"><p class="text-sm text-ink/60">Sin dispositivos</p><Smartphone class="size-5 text-ink/30" /></div>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(resumen.sinDispositivos) }}</p>
                    <p class="mt-1 text-xs text-ink/50">clientes que aún no conectan un número</p>
                </div>
                <button type="button" class="rounded-2xl border border-border bg-card p-5 text-left shadow-soft transition hover:border-vino/40" @click="ir({ tipo: 'todos', estado: 'desactivados', page: undefined })">
                    <div class="flex items-center justify-between"><p class="text-sm text-ink/60">Desactivados</p><UserX class="size-5 text-ink/30" /></div>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(resumen.desactivados) }}</p>
                    <p class="mt-1 text-xs text-ink/50">clientes y colaboradores sin acceso</p>
                </button>
            </div>

            <!-- Filtros -->
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex rounded-xl bg-surface p-0.5">
                    <button
                        v-for="t in [['clientes', 'Clientes'], ['colaboradores', 'Colaboradores'], ['todos', 'Todos']]"
                        :key="t[0]"
                        type="button"
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold transition"
                        :class="filtros.tipo === t[0] ? 'bg-card text-ink shadow-sm' : 'text-ink/60 hover:text-ink'"
                        @click="ir({ tipo: t[0], page: undefined })"
                    >{{ t[1] }}</button>
                </div>
                <select
                    :value="filtros.estado || ''"
                    class="rounded-xl border-border bg-surface py-1.5 text-sm text-ink focus:border-vino focus:ring-vino/30"
                    @change="ir({ estado: $event.target.value || undefined, page: undefined })"
                >
                    <option value="">Cualquier estado</option>
                    <option value="activos">Activos</option>
                    <option value="pendientes">Invitación pendiente</option>
                    <option value="desactivados">Desactivados</option>
                </select>
                <div class="relative ml-auto">
                    <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink/40" />
                    <input v-model="q" type="search" placeholder="Nombre, correo o celular" class="w-64 rounded-xl border-border bg-surface py-1.5 pl-9 text-sm text-ink focus:border-vino focus:ring-vino/30" />
                </div>
            </div>

            <!-- Lista -->
            <div class="overflow-hidden rounded-2xl border border-border bg-card shadow-soft">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[860px] text-sm">
                        <thead class="bg-surface text-xs text-ink/60">
                            <tr>
                                <th class="px-4 py-2.5 text-left font-semibold">Usuario</th>
                                <th class="px-3 py-2.5 text-left font-semibold">{{ filtros.tipo === 'colaboradores' ? 'Cuenta / área' : 'Celular' }}</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Colaboradores</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Dispositivos</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Mensajes enviados</th>
                                <th class="px-3 py-2.5 text-left font-semibold">Registro</th>
                                <th class="px-3 py-2.5 text-left font-semibold">Estado</th>
                                <th class="px-2 py-2.5"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="u in usuarios" :key="u.id">
                                <tr class="border-t border-border" :class="{ 'opacity-60': u.estado === 'desactivado', 'cursor-pointer hover:bg-surface/60': u.esCliente }" @click="u.esCliente && alternar(u.id)">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-3">
                                            <ChevronDown v-if="u.esCliente" class="size-4 shrink-0 text-ink/40 transition" :class="{ '-rotate-90': !abiertos.has(u.id) }" />
                                            <span v-else class="w-4"></span>
                                            <div class="flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white" :class="colorAvatar(u.email)">{{ iniciales(u.nombre) }}</div>
                                            <div class="min-w-0">
                                                <p class="flex items-center gap-2 truncate font-semibold text-ink">
                                                    {{ u.nombre }}
                                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="u.esCliente ? 'bg-vino-subtle text-vino' : 'bg-sky-50 text-sky-700'">{{ u.esCliente ? 'Cliente' : 'Colaborador' }}</span>
                                                </p>
                                                <p class="flex items-center gap-1 truncate text-xs text-ink/50"><Mail class="size-3" /> {{ u.email }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <template v-if="u.esCliente">
                                            <span v-if="u.telefono" class="flex items-center gap-1 tabular-nums text-ink/80"><Phone class="size-3.5 text-ink/40" /> +{{ u.telefono }}</span>
                                            <span v-else class="text-xs text-ink/40">Sin celular</span>
                                        </template>
                                        <template v-else>
                                            <p class="truncate text-ink/80">{{ u.cuenta?.nombre || '—' }}</p>
                                            <p class="text-xs text-ink/50">{{ u.area || 'Sin área' }}</p>
                                        </template>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">
                                        <template v-if="u.esCliente">
                                            <span class="font-semibold text-ink">{{ u.colaboradores }}</span>
                                            <p v-if="u.colaboradores" class="text-[11px] text-ink/50">{{ u.colaboradoresActivos }} activos</p>
                                        </template>
                                        <span v-else class="text-ink/30">—</span>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">
                                        <template v-if="u.esCliente">
                                            <span class="font-semibold text-ink">{{ u.dispositivos }}</span>
                                            <p v-if="u.dispositivos" class="text-[11px] text-ink/50">{{ u.conectados }} conectados</p>
                                        </template>
                                        <span v-else class="text-ink/30">—</span>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">
                                        <template v-if="u.esCliente">
                                            <span class="font-semibold text-ink">{{ fmt(u.enviados) }}</span>
                                            <p v-if="u.ultimoUso" class="text-[11px] text-ink/50">último {{ fecha(u.ultimoUso) }}</p>
                                        </template>
                                        <span v-else class="text-ink/30">—</span>
                                    </td>
                                    <td class="px-3 py-3 text-ink/70">{{ fecha(u.creado) }}</td>
                                    <td class="px-3 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="ESTADOS[u.estado][1]">{{ ESTADOS[u.estado][0] }}</span></td>
                                    <td class="px-2 py-3 text-right" @click.stop>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-surface hover:text-ink" title="Acciones"><MoreHorizontal class="size-5" /></button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" class="min-w-52 border-border bg-card text-ink">
                                                <DropdownMenuItem v-if="u.esCliente && u.telefono" class="cursor-pointer" :disabled="!negocioConectado" @click="reenviarConfirmacion(u)">
                                                    <MessageCircle class="mr-2 size-4" /> Reenviar confirmación por WhatsApp
                                                </DropdownMenuItem>
                                                <DropdownMenuItem v-if="!u.esCliente && u.cuenta" class="cursor-pointer" @click="q = u.cuenta.email; ir({ tipo: 'clientes', q: u.cuenta.email, page: undefined })">
                                                    <Building class="mr-2 size-4" /> Ver su cuenta
                                                </DropdownMenuItem>
                                                <DropdownMenuItem class="cursor-pointer" :class="u.estado === 'desactivado' ? '' : 'text-red-600 focus:text-red-600'" @click="cambiarEstado(u)">
                                                    <UserX class="mr-2 size-4" /> {{ u.estado === 'desactivado' ? 'Activar' : 'Desactivar' }}
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>

                                <!-- Equipo del cliente -->
                                <tr v-if="u.esCliente && abiertos.has(u.id)" class="bg-surface/40">
                                    <td colspan="8" class="px-4 pb-4 pt-1">
                                        <p class="mb-1.5 mt-2 text-[11px] font-semibold uppercase tracking-wide text-ink/40">Equipo de {{ u.nombre }} ({{ u.equipo.length }})</p>
                                        <p v-if="!u.equipo.length" class="flex items-center justify-center gap-2 rounded-xl border border-dashed border-border py-4 text-xs text-ink/50">
                                            <UserPlus class="size-4" /> Aún no agrega colaboradores.
                                        </p>
                                        <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
                                            <div v-for="c in u.equipo" :key="c.id" class="flex flex-wrap items-center gap-3 border-b border-border px-3 py-2 last:border-b-0" :class="{ 'opacity-60': c.estado === 'desactivado' }">
                                                <div class="flex size-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white" :class="colorAvatar(c.email)">{{ iniciales(c.nombre) }}</div>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate font-medium text-ink">{{ c.nombre }}</p>
                                                    <p class="truncate text-xs text-ink/50">{{ c.email }}</p>
                                                </div>
                                                <span class="rounded-full bg-vino-subtle px-2 py-0.5 text-[11px] font-semibold text-vino">{{ c.area || 'Sin área' }}</span>
                                                <span class="w-28 text-xs text-ink/50">desde {{ fecha(c.creado) }}</span>
                                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="ESTADOS[c.estado][1]">{{ ESTADOS[c.estado][0] }}</span>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="!usuarios.length">
                                <td colspan="8" class="px-4 py-10 text-center text-sm text-ink/50">No hay usuarios con esos filtros.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación -->
                <div v-if="paginacion.total" class="flex items-center justify-between border-t border-border px-4 py-3 text-sm text-ink/60">
                    <span>{{ paginacion.desde }}–{{ paginacion.hasta }} de {{ fmt(paginacion.total) }}</span>
                    <div class="flex items-center gap-1">
                        <button type="button" class="rounded-lg p-1.5 hover:bg-surface disabled:opacity-30" :disabled="paginacion.actual <= 1" title="Anterior" @click="ir({ page: paginacion.actual - 1 })"><ChevronLeft class="size-4" /></button>
                        <span class="px-2 tabular-nums">{{ paginacion.actual }} / {{ paginacion.ultima }}</span>
                        <button type="button" class="rounded-lg p-1.5 hover:bg-surface disabled:opacity-30" :disabled="paginacion.actual >= paginacion.ultima" title="Siguiente" @click="ir({ page: paginacion.actual + 1 })"><ChevronRight class="size-4" /></button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
