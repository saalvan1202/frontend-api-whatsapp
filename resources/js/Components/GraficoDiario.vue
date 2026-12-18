<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Table2, LineChart } from 'lucide-vue-next';

/**
 * Serie diaria de una o más medidas en el mismo eje (mensajes enviados/recibidos, correos…).
 * Colores de datos validados para claro y oscuro: --chart-1, --chart-2 (app.css). Un solo eje Y.
 */
const props = defineProps({
    serie: { type: Array, required: true }, // [{ fecha: 'YYYY-MM-DD', [clave]: número }]
    series: { type: Array, required: true }, // [{ clave, nombre }] en orden fijo de color
    titulo: { type: String, default: '' },
    alto: { type: Number, default: 220 },
});

const COLORES = ['hsl(var(--chart-1))', 'hsl(var(--chart-2))'];
const nf = new Intl.NumberFormat('es-PE');
const fechaCorta = (f) => new Date(`${f}T12:00:00`).toLocaleDateString('es-PE', { day: 'numeric', month: 'short' });
const fechaLarga = (f) => new Date(`${f}T12:00:00`).toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long' });

const caja = ref(null);
const ancho = ref(600);
let observador = null;
onMounted(() => {
    observador = new ResizeObserver(([e]) => { ancho.value = Math.max(260, e.contentRect.width); });
    observador.observe(caja.value);
});
onBeforeUnmount(() => observador?.disconnect());

const verTabla = ref(false);

const M = { izq: 44, der: 14, arr: 12, aba: 26 };
const plotAncho = computed(() => ancho.value - M.izq - M.der);
const plotAlto = computed(() => props.alto - M.arr - M.aba);

// Máximo "redondo" para que las líneas guía caigan en números legibles.
const maximo = computed(() => {
    const m = Math.max(1, ...props.serie.flatMap((p) => props.series.map((s) => p[s.clave] || 0)));
    if (m <= 4) return 4;
    const paso = 10 ** Math.floor(Math.log10(m));
    return [1, 2, 2.5, 5, 10].map((f) => f * paso).find((v) => v >= m);
});
const guias = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => ({ valor: Math.round(maximo.value * f), y: M.arr + (1 - f) * plotAlto.value })));

const x = (i) => M.izq + (props.serie.length > 1 ? (i * plotAncho.value) / (props.serie.length - 1) : plotAncho.value / 2);
const y = (v) => M.arr + (1 - (v || 0) / maximo.value) * plotAlto.value;

const lineas = computed(() => props.series.map((s, k) => ({
    ...s,
    color: COLORES[k],
    total: props.serie.reduce((t, p) => t + (p[s.clave] || 0), 0),
    d: props.serie.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p[s.clave]).toFixed(1)}`).join(' '),
})));

// Etiquetas del eje X: unas 6 fechas repartidas.
const etiquetasX = computed(() => {
    const n = props.serie.length;
    if (!n) return [];
    const cada = Math.max(1, Math.ceil(n / 6));
    return props.serie.map((p, i) => ({ i, texto: fechaCorta(p.fecha) })).filter(({ i }) => i % cada === 0 || i === n - 1)
        .filter((e, k, arr) => !(k === arr.length - 2 && arr[arr.length - 1].i - e.i < cada / 2));
});

// Interacción: el punto más cercano al cursor.
const activo = ref(null);
const mover = (e) => {
    const r = e.currentTarget.getBoundingClientRect();
    const px = ((e.clientX - r.left) / r.width) * ancho.value;
    const n = props.serie.length;
    if (!n) return;
    activo.value = Math.min(n - 1, Math.max(0, Math.round(((px - M.izq) / plotAncho.value) * (n - 1))));
};
const tooltipIzq = computed(() => {
    if (activo.value === null) return 0;
    const px = x(activo.value);
    return px > ancho.value - 180 ? px - 172 : px + 12;
});
</script>

<template>
    <div>
        <div class="mb-3 flex flex-wrap items-center gap-x-5 gap-y-2">
            <p v-if="titulo" class="mr-auto text-sm font-semibold text-ink">{{ titulo }}</p>
            <!-- Leyenda (con 2+ series) -->
            <template v-if="series.length > 1">
                <span v-for="l in lineas" :key="l.clave" class="flex items-center gap-2 text-xs text-ink/70">
                    <span class="h-0.5 w-4 rounded-full" :style="{ background: l.color }"></span>
                    {{ l.nombre }} <span class="font-semibold tabular-nums text-ink">{{ nf.format(l.total) }}</span>
                </span>
            </template>
            <button
                type="button"
                class="flex items-center gap-1 rounded-lg px-2 py-1 text-xs text-ink/60 hover:bg-surface hover:text-ink"
                :title="verTabla ? 'Ver gráfico' : 'Ver tabla'"
                @click="verTabla = !verTabla"
            >
                <component :is="verTabla ? LineChart : Table2" class="size-3.5" /> {{ verTabla ? 'Gráfico' : 'Tabla' }}
            </button>
        </div>

        <div v-show="!verTabla" ref="caja" class="relative">
            <svg :width="ancho" :height="alto" class="block" role="img" :aria-label="titulo || 'Serie diaria'">
                <!-- Guías y eje Y -->
                <g v-for="g in guias" :key="g.y">
                    <line :x1="M.izq" :x2="ancho - M.der" :y1="g.y" :y2="g.y" class="stroke-ink/10" :stroke-dasharray="g.valor ? '2 4' : ''" />
                    <text :x="M.izq - 8" :y="g.y + 4" text-anchor="end" class="fill-ink/50 text-[10px] tabular-nums">{{ nf.format(g.valor) }}</text>
                </g>
                <!-- Eje X -->
                <text v-for="e in etiquetasX" :key="e.i" :x="x(e.i)" :y="alto - 6" text-anchor="middle" class="fill-ink/50 text-[10px]">{{ e.texto }}</text>

                <!-- Líneas -->
                <path v-for="l in lineas" :key="l.clave" :d="l.d" fill="none" :style="{ stroke: l.color }" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />

                <!-- Cruz y puntos del día activo -->
                <g v-if="activo !== null">
                    <line :x1="x(activo)" :x2="x(activo)" :y1="M.arr" :y2="M.arr + plotAlto" class="stroke-ink/30" />
                    <circle
                        v-for="l in lineas"
                        :key="l.clave"
                        :cx="x(activo)"
                        :cy="y(serie[activo][l.clave])"
                        r="4.5"
                        :style="{ fill: l.color }"
                        class="stroke-card"
                        stroke-width="2"
                    />
                </g>

                <rect :x="M.izq - 10" :y="0" :width="plotAncho + 20" :height="alto" fill="transparent" @mousemove="mover" @mouseleave="activo = null" />
            </svg>

            <!-- Tooltip -->
            <div
                v-if="activo !== null"
                class="pointer-events-none absolute top-2 z-10 w-40 rounded-xl border border-border bg-card px-3 py-2 text-xs shadow-lg"
                :style="{ left: `${tooltipIzq}px` }"
            >
                <p class="mb-1 font-semibold capitalize text-ink">{{ fechaLarga(serie[activo].fecha) }}</p>
                <p v-for="l in lineas" :key="l.clave" class="flex items-center gap-2 text-ink/70">
                    <span class="size-2 rounded-full" :style="{ background: l.color }"></span>
                    {{ l.nombre }}
                    <span class="ml-auto font-semibold tabular-nums text-ink">{{ nf.format(serie[activo][l.clave] || 0) }}</span>
                </p>
            </div>
        </div>

        <!-- Vista de tabla -->
        <div v-if="verTabla" class="max-h-72 overflow-y-auto rounded-xl border border-border">
            <table class="w-full text-sm">
                <thead class="sticky top-0 bg-surface text-xs text-ink/60">
                    <tr>
                        <th class="px-3 py-2 text-left font-semibold">Fecha</th>
                        <th v-for="s in series" :key="s.clave" class="px-3 py-2 text-right font-semibold">{{ s.nombre }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in [...serie].reverse()" :key="p.fecha" class="border-t border-border">
                        <td class="px-3 py-1.5 capitalize text-ink/80">{{ fechaLarga(p.fecha) }}</td>
                        <td v-for="s in series" :key="s.clave" class="px-3 py-1.5 text-right tabular-nums text-ink">{{ nf.format(p[s.clave] || 0) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
