<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle, Building, ChevronDown, Download, Inbox, Mail, Phone, RefreshCw, Send, Smartphone, Store, TrendingUp, Users,
} from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import GraficoDiario from '@/Components/GraficoDiario.vue';

const props = defineProps({
    dias: { type: Number, default: 30 },
    periodos: { type: Array, default: () => [7, 30, 90] },
    serie: { type: Array, default: () => [] },
    cuentas: { type: Array, default: () => [] }, // clientes registrados (sin el super admin)
    negocio: { type: Object, default: null }, // número del negocio (super admin)
    totales: { type: Object, default: () => ({}) },
    apiOnline: { type: Boolean, default: true },
    sinHistorial: { type: Boolean, default: false },
});

const nf = new Intl.NumberFormat('es-PE');
const fmt = (v) => (v === null || v === undefined ? '—' : nf.format(v));
const fecha = (f) => (f ? new Date(`${String(f).slice(0, 10)}T12:00:00`).toLocaleDateString('es-PE', { day: 'numeric', month: 'short' }) : '—');

const ESTADOS = {
    open: ['Conectado', 'bg-emerald-50 text-emerald-700'],
    connecting: ['Conectando', 'bg-amber-50 text-amber-700'],
    close: ['Desconectado', 'bg-surface text-ink/60'],
    missing: ['No existe en la API', 'bg-vino-subtle text-vino'],
    unknown: ['Sin datos', 'bg-surface text-ink/60'],
};
const estado = (e) => ESTADOS[e] || ESTADOS.close;

const cambiarPeriodo = (d) => router.get(route('super.panel'), { dias: d }, { preserveScroll: true });
const actualizando = ref(false);
const actualizar = () => {
    actualizando.value = true;
    router.reload({ onFinish: () => { actualizando.value = false; } });
};

const importando = ref(false);
const importar = () => {
    importando.value = true;
    router.post(route('super.importar'), { dias: 30 }, { preserveScroll: true, onFinish: () => { importando.value = false; } });
};

const abiertas = ref(new Set());
const alternar = (id) => {
    const s = new Set(abiertas.value);
    s.has(id) ? s.delete(id) : s.add(id);
    abiertas.value = s;
};

const busqueda = ref('');
const cuentasFiltradas = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    return q ? props.cuentas.filter((c) => `${c.nombre} ${c.email || ''} ${c.telefono || ''}`.toLowerCase().includes(q)) : props.cuentas;
});

const tarjetas = computed(() => [
    { titulo: 'Clientes registrados', valor: fmt(props.totales.cuentas), detalle: `${fmt(props.totales.nuevos)} nuevos en ${props.dias} días · ${fmt(props.totales.colaboradores)} colaboradores`, icono: Building },
    { titulo: 'Dispositivos', valor: `${fmt(props.totales.conectados)} / ${fmt(props.totales.dispositivos)}`, detalle: props.totales.instanciasApi !== null ? `conectados · ${fmt(props.totales.instanciasApi)} instancias en la API` : 'conectados', icono: Smartphone },
    { titulo: `Enviados (${props.dias} días)`, valor: fmt(props.totales.enviados), detalle: `${fmt(props.totales.hoy)} hoy`, icono: Send },
    { titulo: 'Promedio diario', valor: fmt(props.totales.promedio), detalle: 'mensajes enviados por día', icono: TrendingUp },
    { titulo: `Recibidos (${props.dias} días)`, valor: fmt(props.totales.recibidos), detalle: 'mensajes de clientes', icono: Inbox },
    { titulo: `Correos (${props.dias} días)`, valor: fmt(props.totales.correosEnviados), detalle: props.totales.correosFallidos ? `${fmt(props.totales.correosFallidos)} fallidos` : 'sin fallidos', icono: Mail, alerta: props.totales.correosFallidos > 0 },
]);

// Participación de cada cuenta en los envíos (barra fina en la tabla).
const maxEnviados = computed(() => Math.max(1, ...props.cuentas.map((c) => c.enviados)));

const numeroNegocio = computed(() => props.negocio?.dispositivos?.[0] || null);
const TIPOS_NOTIF = { confirmacion: 'Confirmaciones de cuenta', recordatorio: 'Recordatorios', otp: 'Códigos', prueba: 'Pruebas' };
const ESTADO_EQUIPO = { activo: ['Activo', 'text-emerald-700'], pendiente: ['Invitación enviada', 'text-amber-700'], desactivado: ['Desactivado', 'text-ink/50'] };
const telefono = (t) => (t ? `+${t}` : '—');
</script>

<template>
    <Head title="Panel general" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="font-display text-xl text-ink font-medium">Panel general</h2>
                <span class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs font-semibold text-vino">Super admin</span>
                <div class="ml-auto flex items-center gap-2">
                    <div class="flex rounded-xl bg-surface p-0.5">
                        <button
                            v-for="p in periodos"
                            :key="p"
                            type="button"
                            class="rounded-lg px-3 py-1 text-xs font-semibold transition"
                            :class="p === dias ? 'bg-card text-ink shadow-sm' : 'text-ink/60 hover:text-ink'"
                            @click="cambiarPeriodo(p)"
                        >{{ p }} días</button>
                    </div>
                    <button type="button" class="rounded-xl p-2 text-ink/60 hover:bg-surface hover:text-ink" title="Actualizar" @click="actualizar">
                        <RefreshCw class="size-4" :class="{ 'animate-spin': actualizando }" />
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <AvisoFlash />

            <div v-if="!apiOnline" class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                <AlertTriangle class="size-5 shrink-0" /> La API de WhatsApp no responde: el estado de los dispositivos es el último conocido.
            </div>

            <div v-if="sinHistorial" class="flex flex-wrap items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                <p class="flex-1">
                    El conteo de mensajes empieza ahora (lo registra el webhook). Puedes traer de la API los últimos 30 días para no partir de cero.
                </p>
                <button type="button" class="flex items-center gap-1.5 rounded-xl bg-sky-700 px-3 py-2 font-semibold text-white hover:bg-sky-800 disabled:opacity-50" :disabled="importando" @click="importar">
                    <Download class="size-4" /> {{ importando ? 'Importando…' : 'Importar historial' }}
                </button>
            </div>

            <!-- Indicadores -->
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div v-for="t in tarjetas" :key="t.titulo" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-ink/60">{{ t.titulo }}</p>
                        <component :is="t.icono" class="size-5 text-ink/30" />
                    </div>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ t.valor }}</p>
                    <p class="mt-1 flex items-center gap-1 text-xs" :class="t.alerta ? 'font-semibold text-red-600' : 'text-ink/50'">
                        <AlertTriangle v-if="t.alerta" class="size-3.5" /> {{ t.detalle }}
                    </p>
                </div>
            </div>

            <!-- Número del negocio -->
            <div class="rounded-2xl border border-vino/30 bg-card p-5 shadow-soft">
                <div class="flex flex-wrap items-start gap-4">
                    <div class="flex size-11 items-center justify-center rounded-xl bg-vino-subtle text-vino"><Store class="size-5" /></div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-ink">Número del negocio</p>
                        <p v-if="numeroNegocio" class="text-sm text-ink/70">
                            {{ numeroNegocio.nombre }} · <span class="tabular-nums">{{ numeroNegocio.numero ? `+${numeroNegocio.numero}` : 'sin número' }}</span>
                            <span class="ml-1 rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="estado(numeroNegocio.estado)[1]">{{ estado(numeroNegocio.estado)[0] }}</span>
                        </p>
                        <p v-else class="text-sm text-amber-700">Aún no conectas el número del negocio: el sistema no puede enviar confirmaciones ni recordatorios.</p>
                        <p class="mt-1 text-xs text-ink/50">Lo usa el sistema para escribir a los clientes (confirmación de cuenta, recordatorios). Tu equipo lo atiende desde el chat.</p>
                    </div>
                    <div class="grid grid-cols-3 gap-4 text-right">
                        <div>
                            <p class="text-xs text-ink/50">Avisos del sistema</p>
                            <p class="font-display text-2xl font-bold tabular-nums text-ink">{{ fmt(negocio?.notificaciones?.enviadas) }}</p>
                            <p v-if="negocio?.notificaciones?.fallidas" class="text-[11px] font-semibold text-red-600">{{ negocio.notificaciones.fallidas }} fallidos</p>
                        </div>
                        <div>
                            <p class="text-xs text-ink/50">Enviados</p>
                            <p class="font-display text-2xl font-bold tabular-nums text-ink">{{ fmt(negocio?.enviados) }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-ink/50">Equipo</p>
                            <p class="font-display text-2xl font-bold tabular-nums text-ink">{{ fmt(negocio?.colaboradores) }}</p>
                        </div>
                    </div>
                </div>
                <div v-if="negocio?.notificaciones?.porTipo && Object.keys(negocio.notificaciones.porTipo).length" class="mt-3 flex flex-wrap gap-2 border-t border-border pt-3 text-xs">
                    <span v-for="(n, t) in negocio.notificaciones.porTipo" :key="t" class="rounded-full bg-surface px-2.5 py-0.5 text-ink/70">{{ TIPOS_NOTIF[t] || t }}: <b class="tabular-nums text-ink">{{ n }}</b></span>
                </div>
            </div>

            <!-- Serie diaria -->
            <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                <GraficoDiario
                    titulo="Mensajes de WhatsApp por día (toda la plataforma)"
                    :serie="serie"
                    :series="[{ clave: 'enviados', nombre: 'Enviados' }, { clave: 'recibidos', nombre: 'Recibidos' }]"
                />
                <div class="mt-2 flex justify-end">
                    <button v-if="!sinHistorial" type="button" class="flex items-center gap-1 text-xs text-ink/50 hover:text-vino disabled:opacity-50" :disabled="importando" @click="importar">
                        <Download class="size-3.5" /> {{ importando ? 'Importando…' : 'Volver a importar los últimos 30 días desde la API' }}
                    </button>
                </div>
            </div>

            <!-- Consumo por cuenta -->
            <div class="overflow-hidden rounded-2xl border border-border bg-card shadow-soft">
                <div class="flex flex-wrap items-center gap-3 border-b border-border p-4">
                    <div>
                        <p class="font-semibold text-ink">Clientes registrados</p>
                        <p class="text-xs text-ink/50">Cada cliente con su equipo, sus números y los mensajes que envió. Toca una fila para ver el detalle.</p>
                    </div>
                    <input v-model="busqueda" type="search" placeholder="Buscar cliente, correo o celular" class="ml-auto w-56 rounded-xl border-border bg-surface py-1.5 text-sm text-ink focus:border-vino focus:ring-vino/30" />
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-sm">
                        <thead class="bg-surface text-xs text-ink/60">
                            <tr>
                                <th class="px-4 py-2.5 text-left font-semibold">Cliente</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Equipo</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Dispositivos</th>
                                <th class="px-3 py-2.5 text-left font-semibold">Enviados</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Promedio/día</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Recibidos</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Último uso</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="c in cuentasFiltradas" :key="c.id">
                                <tr class="cursor-pointer border-t border-border hover:bg-surface/60" :class="{ 'opacity-60': !c.activo }" @click="alternar(c.id)">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <ChevronDown class="size-4 shrink-0 text-ink/40 transition" :class="{ '-rotate-90': !abiertas.has(c.id) }" />
                                            <div class="min-w-0">
                                                <p class="flex items-center gap-2 truncate font-semibold text-ink">
                                                    {{ c.nombre }}
                                                    <span v-if="c.superAdmin" class="rounded-full bg-vino-subtle px-2 py-0.5 text-[10px] font-semibold text-vino">Sistema</span>
                                                </p>
                                                <p class="truncate text-xs text-ink/50">{{ c.email || 'Sin correo' }} · <span class="tabular-nums">{{ telefono(c.telefono) }}</span> · desde {{ fecha(c.creado) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums text-ink">
                                        <span class="inline-flex items-center gap-1"><Users class="size-3.5 text-ink/40" /> {{ c.colaboradores }}</span>
                                        <p v-if="c.colaboradores" class="text-[11px] text-ink/50">{{ c.colaboradoresActivos }} activos</p>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums text-ink">
                                        {{ c.conectados }} / {{ c.dispositivos.length }}
                                        <p class="text-[11px] text-ink/50">conectados</p>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="flex items-center gap-2">
                                            <span class="w-14 text-right font-semibold tabular-nums text-ink">{{ fmt(c.enviados) }}</span>
                                            <span class="h-1.5 w-24 overflow-hidden rounded-full bg-surface">
                                                <span class="block h-full rounded-full" :style="{ width: `${(c.enviados / maxEnviados) * 100}%`, background: 'hsl(var(--chart-1))' }"></span>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums text-ink">{{ fmt(c.promedio) }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums text-ink">{{ fmt(c.recibidos) }}</td>
                                    <td class="px-4 py-3 text-right text-ink/70">{{ fecha(c.ultimo) }}</td>
                                </tr>
                                <tr v-if="abiertas.has(c.id)" class="bg-surface/40">
                                    <td colspan="7" class="px-4 pb-4 pt-1">
                                        <p class="mb-1.5 mt-2 text-[11px] font-semibold uppercase tracking-wide text-ink/40">Dispositivos ({{ c.dispositivos.length }})</p>
                                        <p v-if="!c.dispositivos.length" class="rounded-xl border border-dashed border-border py-3 text-center text-xs text-ink/50">Aún no conecta dispositivos.</p>
                                        <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
                                            <div v-for="d in c.dispositivos" :key="d.instancia" class="flex flex-wrap items-center gap-3 border-b border-border px-3 py-2 last:border-b-0">
                                                <Smartphone class="size-4 text-ink/40" />
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate font-medium text-ink">{{ d.nombre }}</p>
                                                    <p class="text-xs tabular-nums text-ink/50">{{ d.numero ? `+${d.numero}` : 'Sin número' }}</p>
                                                </div>
                                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="estado(d.estado)[1]">{{ estado(d.estado)[0] }}</span>
                                                <span class="w-28 text-right text-xs text-ink/60"><b class="tabular-nums text-ink">{{ fmt(d.enviados) }}</b> enviados</span>
                                                <span class="w-28 text-right text-xs text-ink/60"><b class="tabular-nums text-ink">{{ fmt(d.recibidos) }}</b> recibidos</span>
                                                <span class="w-20 text-right text-xs text-ink/50">{{ fecha(d.ultimo) }}</span>
                                            </div>
                                        </div>

                                        <p class="mb-1.5 mt-3 text-[11px] font-semibold uppercase tracking-wide text-ink/40">Equipo ({{ c.equipo.length }})</p>
                                        <p v-if="!c.equipo.length" class="rounded-xl border border-dashed border-border py-3 text-center text-xs text-ink/50">Sin colaboradores.</p>
                                        <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
                                            <div v-for="u in c.equipo" :key="u.email" class="flex flex-wrap items-center gap-3 border-b border-border px-3 py-2 last:border-b-0">
                                                <Users class="size-4 text-ink/40" />
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate font-medium text-ink">{{ u.nombre }}</p>
                                                    <p class="truncate text-xs text-ink/50">{{ u.email }}</p>
                                                </div>
                                                <span class="rounded-full bg-vino-subtle px-2 py-0.5 text-[11px] font-semibold text-vino">{{ u.area || 'Sin área' }}</span>
                                                <span class="w-32 text-right text-xs font-semibold" :class="ESTADO_EQUIPO[u.estado][1]">{{ ESTADO_EQUIPO[u.estado][0] }}</span>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="!cuentasFiltradas.length">
                                <td colspan="7" class="px-4 py-8 text-center text-sm text-ink/50">Aún no hay clientes registrados.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
