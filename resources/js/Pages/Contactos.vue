<script setup>
// Módulo Contactos: lista paginada en el servidor (50 por página) con búsqueda, filtros y orden; la ficha se abre al lado.
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Search, UserRound, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Cabecera from '@/Components/Cabecera.vue';
import FichaContacto from './Contactos/FichaContacto.vue';
import { color, hace } from './Crm/util';

const props = defineProps({
    contactos: { type: Object, required: true }, // {datos, pagina, ultima, total, desde, hasta}
    filtros: { type: Object, default: () => ({}) },
    totalCuenta: { type: Number, default: 0 },
    dispositivos: { type: Array, default: () => [] },
    embudos: { type: Array, default: () => [] },
    puedeEditar: { type: Boolean, default: false },
});

const FILTROS = [[null, 'Todos'], ['abierto', 'Con caso abierto'], ['sin_casos', 'Sin casos'], ['sin_nombre', 'Sin nombre']];

const q = ref(props.filtros.q || '');
const abiertoId = ref(null);

// Recarga la lista con los filtros (mantiene la ficha abierta y el scroll de la página).
const ir = (cambios = {}) => {
    const params = { q: q.value || undefined, filtro: props.filtros.filtro || undefined, orden: props.filtros.orden !== 'reciente' ? props.filtros.orden : undefined, ...cambios };
    Object.keys(params).forEach((k) => (params[k] === undefined || params[k] === null || params[k] === '') && delete params[k]);
    router.get(route('contactos'), params, { preserveState: true, preserveScroll: true, replace: true, only: ['contactos', 'filtros'] });
};

let espera = null;
watch(q, () => {
    clearTimeout(espera);
    espera = setTimeout(() => ir({ page: undefined }), 300);
});

const limpiar = () => { q.value = ''; };

// La ficha guardó cambios: se refresca la fila sin recargar la página.
const alGuardar = (c) => {
    const fila = props.contactos.datos.find((x) => x.id === c.id);
    if (fila) Object.assign(fila, { nombre: c.nombre, etiqueta: c.etiqueta, telefono: c.telefono, correo: c.correo });
};

const enlaceCaso = (c) => route('crm', { embudo: c.idEmbudo ?? 'cola', caso: c.id });
</script>

<template>
    <Head title="Contactos" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera
                antetitulo="CRM"
                titulo="Tus"
                acento="contactos"
                :descripcion="`${totalCuenta} ${totalCuenta === 1 ? 'persona' : 'personas'} que escribieron a tus números o tienen un caso.`"
            />
        </template>

        <div class="space-y-4">
            <!-- Búsqueda, filtros y orden -->
            <div class="flex flex-wrap items-center gap-3">
                <label class="relative min-w-[16rem] flex-1 sm:max-w-sm">
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink/40" />
                    <input
                        v-model="q"
                        type="search"
                        placeholder="Buscar por nombre, número o correo"
                        class="w-full rounded-full border-border bg-card py-2 pl-9 pr-9 text-sm text-ink focus:border-vino focus:ring-vino/30"
                    />
                    <button v-if="q" type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full p-1 text-ink/40 hover:text-ink" title="Limpiar" @click="limpiar"><X class="size-4" /></button>
                </label>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="[valor, texto] in FILTROS"
                        :key="texto"
                        type="button"
                        class="rounded-full px-3 py-1.5 text-xs font-semibold transition"
                        :class="(filtros.filtro || null) === valor ? 'bg-vino text-vino-fg' : 'bg-surface text-ink/70 hover:text-ink'"
                        @click="ir({ filtro: valor || undefined, page: undefined })"
                    >{{ texto }}</button>
                </div>
                <select
                    :value="filtros.orden || 'reciente'"
                    class="ml-auto rounded-full border-border bg-card py-1.5 pl-3 pr-8 text-xs font-semibold text-ink focus:border-vino focus:ring-vino/30"
                    @change="ir({ orden: $event.target.value === 'reciente' ? undefined : $event.target.value, page: undefined })"
                >
                    <option value="reciente">Último mensaje</option>
                    <option value="nombre">Nombre (A-Z)</option>
                </select>
            </div>

            <!-- Lista -->
            <section class="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
                <table v-if="contactos.datos.length" class="w-full text-sm">
                    <thead class="border-b border-border bg-surface/60 text-left text-xs font-semibold uppercase tracking-wide text-ink/50">
                        <tr>
                            <th class="px-4 py-2.5">Contacto</th>
                            <th class="hidden px-4 py-2.5 md:table-cell">Correo</th>
                            <th class="hidden px-4 py-2.5 sm:table-cell">Último mensaje</th>
                            <th class="px-4 py-2.5">Casos</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="c in contactos.datos"
                            :key="c.id"
                            class="cursor-pointer transition hover:bg-surface/60"
                            :class="abiertoId === c.id && 'bg-surface/80'"
                            @click="abiertoId = c.id"
                        >
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-vino-subtle text-sm font-semibold text-vino">
                                        <template v-if="c.nombre">{{ c.nombre.trim().charAt(0).toUpperCase() }}</template>
                                        <UserRound v-else class="size-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink" :class="!c.nombre && 'text-ink/50'">{{ c.nombre || 'Sin nombre' }}</p>
                                        <p class="truncate text-xs tabular-nums text-ink/55">{{ c.telefono ? `+${c.telefono}` : 'Sin número conocido' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden max-w-[14rem] truncate px-4 py-3 text-ink/70 md:table-cell">{{ c.correo || '—' }}</td>
                            <td class="hidden px-4 py-3 text-ink/60 sm:table-cell">{{ c.ultimoMensaje ? `hace ${hace(c.ultimoMensaje)}` : '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <Link
                                        v-if="c.casoAbierto"
                                        :href="enlaceCaso(c.casoAbierto)"
                                        class="flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold hover:underline"
                                        :class="color(c.casoAbierto.etapa?.color).suave"
                                        @click.stop
                                    >
                                        <span class="size-1.5 rounded-full" :class="color(c.casoAbierto.etapa?.color).dot" />
                                        {{ c.casoAbierto.codigo }} · {{ c.casoAbierto.etapa?.nombre || 'En cola' }}
                                    </Link>
                                    <span v-if="c.totalCasos > (c.casoAbierto ? 1 : 0)" class="text-xs text-ink/50">
                                        {{ c.casoAbierto ? `+${c.totalCasos - 1}` : `${c.totalCasos} ${c.totalCasos === 1 ? 'caso' : 'casos'}` }}
                                    </span>
                                    <span v-if="!c.totalCasos" class="text-xs text-ink/40">Sin casos</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-else class="px-6 py-14 text-center text-sm text-ink/55">
                    <template v-if="filtros.q || filtros.filtro">Ningún contacto coincide con la búsqueda.</template>
                    <template v-else>Aún no hay contactos. Aparecen solos cuando alguien escribe a tus números o creas un caso.</template>
                </div>

                <!-- Páginas -->
                <div v-if="contactos.ultima > 1" class="flex items-center justify-between gap-3 border-t border-border px-4 py-2.5 text-xs text-ink/60">
                    <span>{{ contactos.desde }}–{{ contactos.hasta }} de {{ contactos.total }}</span>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            class="flex items-center gap-1 rounded-full px-3 py-1.5 font-semibold hover:bg-surface disabled:opacity-40"
                            :disabled="contactos.pagina <= 1"
                            @click="ir({ page: contactos.pagina - 1 })"
                        ><ChevronLeft class="size-4" /> Anterior</button>
                        <span class="px-2 tabular-nums">{{ contactos.pagina }} / {{ contactos.ultima }}</span>
                        <button
                            type="button"
                            class="flex items-center gap-1 rounded-full px-3 py-1.5 font-semibold hover:bg-surface disabled:opacity-40"
                            :disabled="contactos.pagina >= contactos.ultima"
                            @click="ir({ page: contactos.pagina + 1 })"
                        >Siguiente <ChevronRight class="size-4" /></button>
                    </div>
                </div>
            </section>
        </div>

        <FichaContacto
            :contacto-id="abiertoId"
            :dispositivos="dispositivos"
            :embudos="embudos"
            :puede-editar="puedeEditar"
            @cerrar="abiertoId = null"
            @guardado="alGuardar"
        />
    </AuthenticatedLayout>
</template>
