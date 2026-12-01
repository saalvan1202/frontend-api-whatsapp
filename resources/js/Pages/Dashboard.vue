<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Send, Inbox, Smartphone, Users, MessagesSquare, RefreshCw, AlertTriangle,
    CheckCircle2, XCircle, Loader2, HelpCircle, ArrowUpRight, Plus, Trophy,
} from 'lucide-vue-next';

const props = defineProps({
    devices: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
    serie: { type: Array, default: () => [] },
    apiOnline: { type: Boolean, default: true },
    actualizado: { type: String, default: '' },
});

// Colores de datos validados (contraste y daltonismo) en cada tema; ver --chart-1/--chart-2 en app.css.
const C_SENT = 'hsl(var(--chart-1))';
const C_RECV = 'hsl(var(--chart-2))';
const C_CARD = 'hsl(var(--card))';

const nf = new Intl.NumberFormat('es-PE');
const fmt = (v) => (v === null || v === undefined ? '—' : nf.format(v));

const refreshing = ref(false);
function refresh() {
    refreshing.value = true;
    router.reload({ onFinish: () => (refreshing.value = false) });
}

// ── Estado de conexión ────────────────────────────────────────────────────────
const STATUS = {
    open: { label: 'Conectado', icon: CheckCircle2, cls: 'bg-emerald-50 text-emerald-700 ring-emerald-200' },
    connecting: { label: 'Conectando', icon: Loader2, cls: 'bg-amber-50 text-amber-700 ring-amber-200' },
    close: { label: 'Desconectado', icon: XCircle, cls: 'bg-surface text-ink/70 ring-border' },
    missing: { label: 'No existe en la API', icon: HelpCircle, cls: 'bg-vino-subtle text-vino ring-vino/20' },
};
const status = (s) => STATUS[s] || STATUS.close;

const conectadosPct = computed(() =>
    props.stats.dispositivos ? Math.round((props.stats.conectados / props.stats.dispositivos) * 100) : 0,
);

// Dispositivo con más mensajes enviados.
const destacado = computed(() =>
    [...props.devices].filter((d) => d.enviados).sort((a, b) => b.enviados - a.enviados)[0] || null,
);

// Conectados primero, luego por mensajes enviados.
const ORDER = { open: 0, connecting: 1, close: 2, missing: 3 };
const sorted = computed(() =>
    [...props.devices].sort((a, b) => (ORDER[a.estado] ?? 9) - (ORDER[b.estado] ?? 9) || (b.enviados ?? 0) - (a.enviados ?? 0)),
);
// Los registros cuya instancia ya no existe en la API se ocultan por defecto.
const showMissing = ref(false);
const missingCount = computed(() => props.devices.filter((d) => d.estado === 'missing').length);
const deviceList = computed(() => (showMissing.value ? sorted.value : sorted.value.filter((d) => d.estado !== 'missing')));

// ── Sparkline: enviados por día ──────────────────────────────────────────────
const SW = 320, SH = 96, PAD_X = 8, PAD_T = 10, PAD_B = 6;
const maxSerie = computed(() => Math.max(1, ...props.serie.map((p) => p.enviados)));
const points = computed(() => {
    const n = props.serie.length;
    return props.serie.map((p, i) => ({
        ...p,
        x: n > 1 ? PAD_X + (i * (SW - PAD_X * 2)) / (n - 1) : SW / 2,
        y: PAD_T + (1 - p.enviados / maxSerie.value) * (SH - PAD_T - PAD_B),
    }));
});
const linePath = computed(() => points.value.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const areaPath = computed(() => {
    const pts = points.value;
    if (!pts.length) return '';
    return `${linePath.value} L${pts[pts.length - 1].x.toFixed(1)},${SH} L${pts[0].x.toFixed(1)},${SH} Z`;
});
const hoverIdx = ref(null);
const hovered = computed(() => (hoverIdx.value === null ? null : points.value[hoverIdx.value]));
const lastPoint = computed(() => points.value[points.value.length - 1]);

// ── Dona: enviados vs recibidos ──────────────────────────────────────────────
const R = 64, STROKE = 18, CIRC = 2 * Math.PI * R, GAP = 2;
const donutTotal = computed(() => (props.stats.enviados || 0) + (props.stats.recibidos || 0));
const donut = computed(() => {
    const parts = [
        { key: 'enviados', label: 'Enviados', value: props.stats.enviados || 0, color: C_SENT },
        { key: 'recibidos', label: 'Recibidos', value: props.stats.recibidos || 0, color: C_RECV },
    ];
    const total = donutTotal.value;
    const visible = parts.filter((p) => p.value > 0).length;
    let offset = 0;
    return parts.map((p) => {
        const len = total ? (p.value / total) * CIRC : 0;
        const dash = Math.max(0, len - (visible > 1 ? GAP : 0));
        const seg = { ...p, pct: total ? Math.round((p.value / total) * 100) : 0, dash, offset };
        offset += len;
        return seg;
    });
});
const donutHover = ref(null);
const donutCenter = computed(() => {
    const seg = donut.value.find((s) => s.key === donutHover.value);
    return seg ? { value: seg.value, label: `${seg.label} · ${seg.pct}%` } : { value: donutTotal.value, label: 'Mensajes' };
});
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-3 min-w-0">
                <h2 class="font-display font-bold text-xl text-ink truncate">Dashboard</h2>
                <span v-if="actualizado" class="hidden md:inline text-xs text-ink/50">Actualizado {{ actualizado }}</span>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Título + acciones -->
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-vino">API WhatsApp</p>
                    <h1 class="font-display text-2xl sm:text-3xl font-bold text-ink">Resumen de tus dispositivos</h1>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        @click="refresh"
                        :disabled="refreshing"
                        class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3.5 py-2 text-sm font-semibold text-ink hover:bg-surface transition-colors disabled:opacity-60"
                    >
                        <RefreshCw :class="['size-4', refreshing && 'animate-spin']" /> Actualizar
                    </button>
                    <Link
                        :href="route('dispositivos')"
                        class="inline-flex items-center gap-2 rounded-lg bg-celeste px-3.5 py-2 text-sm font-semibold text-cacao hover:bg-celeste-hover transition-colors"
                    >
                        <Plus class="size-4" /> Nuevo dispositivo
                    </Link>
                </div>
            </div>

            <!-- API caída -->
            <div v-if="!apiOnline" class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                <AlertTriangle class="size-5 shrink-0 mt-0.5" />
                <p><strong>No se pudo consultar la API de WhatsApp.</strong> Se muestran tus dispositivos sin métricas. Intenta actualizar en unos segundos.</p>
            </div>

            <!-- ═══ Fila 1 ═══ -->
            <div class="grid grid-cols-12 gap-5">
                <!-- Enviados últimos 7 días -->
                <div class="col-span-12 md:col-span-6 xl:col-span-4 rounded-2xl bg-card p-5 shadow-soft border border-border/60">
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-ink/60">
                            <Send class="size-3.5" /> Enviados · últimos 7 días
                        </span>
                        <span class="text-xs font-semibold text-ink/50">Hoy: <span class="text-ink">{{ fmt(stats.enviadosHoy) }}</span></span>
                    </div>
                    <p class="mt-2 font-display text-4xl font-bold text-ink">{{ fmt(stats.enviadosSemana) }}</p>

                    <div class="relative mt-3" @mouseleave="hoverIdx = null">
                        <svg :viewBox="`0 0 ${SW} ${SH}`" class="w-full h-24 overflow-visible" role="img"
                             :aria-label="`Mensajes enviados por día: ${serie.map((p) => `${p.label} ${p.enviados}`).join(', ')}`">
                            <line :x1="0" :x2="SW" :y1="SH" :y2="SH" :style="{ stroke: 'hsl(var(--border))' }" stroke-width="1" />
                            <path :d="areaPath" :style="{ fill: C_SENT }" fill-opacity="0.1" />
                            <path :d="linePath" fill="none" :style="{ stroke: C_SENT }" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                            <template v-if="hovered">
                                <line :x1="hovered.x" :x2="hovered.x" :y1="0" :y2="SH" :style="{ stroke: 'rgb(var(--ink))' }" stroke-opacity="0.18" stroke-width="1" />
                                <circle :cx="hovered.x" :cy="hovered.y" r="5" :style="{ fill: C_SENT, stroke: C_CARD }" stroke-width="2" />
                            </template>
                            <circle v-else-if="lastPoint" :cx="lastPoint.x" :cy="lastPoint.y" r="4.5" :style="{ fill: C_SENT, stroke: C_CARD }" stroke-width="2" />
                            <!-- zonas de hover -->
                            <rect v-for="(p, i) in points" :key="p.fecha"
                                  :x="p.x - (SW / points.length) / 2" y="0" :width="SW / points.length" :height="SH"
                                  fill="transparent" @mouseenter="hoverIdx = i" />
                        </svg>
                        <div v-if="hovered"
                             class="pointer-events-none absolute -top-2 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-lg bg-cacao px-2.5 py-1.5 text-xs text-crema shadow-lg"
                             :style="{ left: `${(hovered.x / SW) * 100}%` }">
                            <span class="text-crema/70">{{ hovered.label }}</span>
                            <span class="ml-1.5 font-semibold">{{ fmt(hovered.enviados) }} enviados</span>
                        </div>
                        <div class="mt-1 flex justify-between text-[10px] font-medium text-ink/45">
                            <span>{{ serie[0]?.label }}</span>
                            <span>{{ serie[serie.length - 1]?.label }}</span>
                        </div>
                    </div>
                </div>

                <!-- Dispositivos conectados -->
                <div class="col-span-12 md:col-span-6 xl:col-span-4 rounded-2xl bg-card p-5 shadow-soft border border-border/60 flex flex-col">
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-ink/60">
                        <Smartphone class="size-3.5" /> Dispositivos conectados
                    </span>
                    <p class="mt-2 font-display text-4xl font-bold text-ink">
                        {{ stats.conectados ?? 0 }}<span class="text-xl text-ink/40"> / {{ stats.dispositivos ?? 0 }}</span>
                    </p>
                    <div class="mt-4 h-2 w-full rounded-full bg-surface-2 overflow-hidden" role="progressbar" :aria-valuenow="conectadosPct" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-full rounded-full bg-emerald-500 transition-all" :style="{ width: `${conectadosPct}%` }"></div>
                    </div>
                    <p class="mt-2 text-xs text-ink/55">{{ conectadosPct }}% de tus dispositivos están en línea.</p>

                    <div class="mt-auto pt-4 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-surface px-3 py-2.5">
                            <p class="text-[11px] font-semibold text-ink/55">Mensajes totales</p>
                            <p class="font-display text-lg font-bold text-ink">{{ fmt(stats.mensajes) }}</p>
                        </div>
                        <div class="rounded-xl bg-surface px-3 py-2.5">
                            <p class="text-[11px] font-semibold text-ink/55">Enviados (histórico)</p>
                            <p class="font-display text-lg font-bold text-ink">{{ fmt(stats.enviados) }}</p>
                        </div>
                    </div>
                </div>

                <!-- Dispositivo destacado (tarjeta oscura) -->
                <div class="col-span-12 xl:col-span-4 relative overflow-hidden rounded-2xl bg-cacao p-6 text-crema shadow-navy dark:ring-1 dark:ring-white/10 dark:bg-[#140E0F]">
                    <img src="/images/brand/prime-code-icon-dark.png" alt="" aria-hidden="true"
                         class="pointer-events-none absolute -right-14 -top-10 w-44 opacity-[0.08]" />
                    <p class="font-display text-lg font-semibold">
                        <span class="text-celeste">Dispositivo</span> destacado
                    </p>
                    <p class="text-xs text-crema/60">El que más mensajes ha enviado</p>

                    <template v-if="destacado">
                        <div class="mt-5 flex items-center gap-4">
                            <img v-if="destacado.foto" :src="destacado.foto" alt="" class="size-14 rounded-full object-cover ring-2 ring-vino-claro" referrerpolicy="no-referrer" />
                            <div v-else class="flex size-14 items-center justify-center rounded-full bg-vino-claro font-display text-xl font-bold text-white">
                                {{ (destacado.nombre || '?').charAt(0).toUpperCase() }}
                            </div>
                            <div class="min-w-0">
                                <p class="font-display text-3xl font-bold leading-none">{{ fmt(destacado.enviados) }}</p>
                                <p class="text-xs text-crema/60 mt-1">mensajes enviados</p>
                            </div>
                        </div>
                        <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <span class="font-semibold truncate max-w-full">{{ destacado.nombre || 'Sin nombre' }}</span>
                            <span v-if="destacado.numero" class="text-crema/60">+{{ destacado.numero }}</span>
                        </div>
                        <div class="mt-2 flex items-center gap-4 text-xs text-crema/70">
                            <span class="inline-flex items-center gap-1"><MessagesSquare class="size-3.5" /> {{ fmt(destacado.chats) }} chats</span>
                            <span class="inline-flex items-center gap-1"><Users class="size-3.5" /> {{ fmt(destacado.contactos) }} contactos</span>
                        </div>
                    </template>
                    <div v-else class="mt-6 flex items-center gap-3 text-sm text-crema/70">
                        <Trophy class="size-5 text-vino-claro" />
                        Aún no hay mensajes enviados.
                    </div>
                </div>
            </div>

            <!-- ═══ Fila 2 ═══ -->
            <div class="grid grid-cols-12 gap-5">
                <!-- Mis dispositivos -->
                <div class="col-span-12 xl:col-span-7 rounded-2xl bg-card shadow-soft border border-border/60 flex flex-col">
                    <div class="flex items-center justify-between px-5 pt-5 pb-3">
                        <h3 class="font-display text-lg font-bold text-ink">Mis dispositivos</h3>
                        <Link :href="route('dispositivos')" class="inline-flex items-center gap-1 text-xs font-semibold text-vino hover:underline">
                            Administrar <ArrowUpRight class="size-3.5" />
                        </Link>
                    </div>

                    <div v-if="!sorted.length" class="px-5 pb-8 pt-4 text-center">
                        <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-surface">
                            <Smartphone class="size-6 text-ink/50" />
                        </div>
                        <p class="mt-3 font-semibold text-ink">Todavía no tienes dispositivos</p>
                        <p class="text-sm text-ink/55">Crea uno y conéctalo escaneando el código QR.</p>
                    </div>

                    <ul v-else class="max-h-[26rem] overflow-y-auto custom-scrollbar px-3 pb-3 space-y-2">
                        <li v-for="d in deviceList" :key="d.id"
                            class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border border-border/60 bg-card px-3 py-3 hover:border-border hover:shadow-sm transition">
                            <img v-if="d.foto" :src="d.foto" alt="" class="size-10 rounded-full object-cover" referrerpolicy="no-referrer" />
                            <div v-else class="flex size-10 items-center justify-center rounded-full bg-surface-2 text-ink/70 font-display font-bold">
                                {{ (d.nombre || '?').charAt(0).toUpperCase() }}
                            </div>

                            <div class="min-w-0 flex-1 basis-40">
                                <p class="truncate text-sm font-semibold text-ink">{{ d.nombre || 'Sin nombre' }}</p>
                                <p class="truncate text-xs text-ink/50">
                                    {{ d.numero ? `+${d.numero}` : d.instancia }}
                                </p>
                            </div>

                            <span :class="['inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1', status(d.estado).cls]">
                                <component :is="status(d.estado).icon" :class="['size-3.5', d.estado === 'connecting' && 'animate-spin']" />
                                {{ status(d.estado).label }}
                            </span>

                            <div class="flex items-center gap-4 text-right">
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wide text-ink/45">Enviados</p>
                                    <p class="text-sm font-semibold text-ink tabular-nums">{{ fmt(d.enviados) }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wide text-ink/45">Recibidos</p>
                                    <p class="text-sm font-semibold text-ink tabular-nums">{{ fmt(d.recibidos) }}</p>
                                </div>
                                <div class="hidden sm:block">
                                    <p class="text-[10px] font-semibold uppercase tracking-wide text-ink/45">Chats</p>
                                    <p class="text-sm font-semibold text-ink tabular-nums">{{ fmt(d.chats) }}</p>
                                </div>
                            </div>

                            <Link v-if="d.estado === 'close'" :href="route('dispositivos.conectar', d.instancia)"
                                  class="rounded-lg bg-celeste px-3 py-1.5 text-xs font-semibold text-cacao hover:bg-celeste-hover transition-colors">
                                Conectar
                            </Link>
                        </li>
                    </ul>

                    <button v-if="missingCount && apiOnline" @click="showMissing = !showMissing"
                            class="mx-5 mb-4 mt-1 self-start text-xs font-semibold text-ink/55 hover:text-vino transition-colors">
                        {{ showMissing ? 'Ocultar' : 'Mostrar' }} {{ missingCount }} {{ missingCount === 1 ? 'registro' : 'registros' }} sin instancia en la API
                    </button>
                </div>

                <!-- Columna derecha -->
                <div class="col-span-12 xl:col-span-5 flex flex-col gap-5">
                    <!-- Dona -->
                    <div class="rounded-2xl bg-card p-5 shadow-soft border border-border/60">
                        <h3 class="font-display text-lg font-bold text-ink">Mensajes por tipo</h3>
                        <p class="text-xs text-ink/50">Histórico de todos tus dispositivos</p>

                        <div class="mt-4 flex flex-col sm:flex-row items-center gap-6">
                            <div class="relative size-44 shrink-0">
                                <svg viewBox="0 0 160 160" class="size-full -rotate-90" role="img"
                                     :aria-label="`Enviados ${stats.enviados ?? 0}, recibidos ${stats.recibidos ?? 0}`">
                                    <circle cx="80" cy="80" :r="R" fill="none" :style="{ stroke: 'rgb(var(--surface-2))' }" :stroke-width="STROKE" />
                                    <circle v-for="s in donut" :key="s.key" v-show="s.value > 0"
                                            cx="80" cy="80" :r="R" fill="none" :style="{ stroke: s.color }" :stroke-width="STROKE"
                                            :stroke-dasharray="`${s.dash} ${CIRC}`" :stroke-dashoffset="-s.offset"
                                            :opacity="donutHover && donutHover !== s.key ? 0.35 : 1"
                                            class="cursor-pointer transition-opacity"
                                            @mouseenter="donutHover = s.key" @mouseleave="donutHover = null" />
                                </svg>
                                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span class="font-display text-2xl font-bold text-ink">{{ fmt(donutCenter.value) }}</span>
                                    <span class="text-[11px] font-medium text-ink/55">{{ donutCenter.label }}</span>
                                </div>
                            </div>

                            <ul class="w-full space-y-3">
                                <li v-for="s in donut" :key="s.key"
                                    class="flex items-center gap-3 rounded-lg px-2 py-1.5 transition-colors"
                                    :class="donutHover === s.key && 'bg-surface'"
                                    @mouseenter="donutHover = s.key" @mouseleave="donutHover = null">
                                    <span class="size-3 rounded-full" :style="{ background: s.color }"></span>
                                    <component :is="s.key === 'enviados' ? Send : Inbox" class="size-4 text-ink/50" />
                                    <span class="text-sm font-medium text-ink">{{ s.label }}</span>
                                    <span class="ml-auto text-sm font-semibold text-ink tabular-nums">{{ fmt(s.value) }}</span>
                                    <span class="w-10 text-right text-xs text-ink/50 tabular-nums">{{ s.pct }}%</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Contactos / Chats -->
                    <div class="grid grid-cols-2 gap-5">
                        <div class="relative overflow-hidden rounded-2xl bg-vino p-5 text-white shadow-cta">
                            <Users class="absolute -right-3 -bottom-3 size-20 text-white/10" />
                            <p class="text-xs font-semibold text-white/75">Contactos</p>
                            <p class="mt-2 font-display text-3xl font-bold">{{ fmt(stats.contactos) }}</p>
                        </div>
                        <div class="relative overflow-hidden rounded-2xl bg-celeste p-5 text-cacao">
                            <MessagesSquare class="absolute -right-3 -bottom-3 size-20 text-cacao/10" />
                            <p class="text-xs font-semibold text-cacao/70">Chats</p>
                            <p class="mt-2 font-display text-3xl font-bold">{{ fmt(stats.chats) }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Vista de tabla accesible de la serie -->
            <table class="sr-only">
                <caption>Mensajes enviados por día (últimos 7 días)</caption>
                <thead><tr><th>Día</th><th>Enviados</th></tr></thead>
                <tbody><tr v-for="p in serie" :key="p.fecha"><td>{{ p.label }}</td><td>{{ p.enviados }}</td></tr></tbody>
            </table>
        </div>
    </AuthenticatedLayout>
</template>
