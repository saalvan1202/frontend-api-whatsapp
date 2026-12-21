<script setup>
// Pestaña "Estadísticas" del agente: cuántos mensajes respondió la IA, derivaciones y fallas por día.
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { Loader2 } from 'lucide-vue-next';
import GraficoDiario from '@/Components/GraficoDiario.vue';

const props = defineProps({ agente: { type: Object, required: true } });

const RANGOS = [[7, '7 días'], [30, '30 días'], [90, '90 días']];
const dias = ref(7);
const datos = ref(null);
const cargando = ref(false);
const error = ref('');
let pedido = 0;

const cargar = async () => {
    const id = ++pedido;
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('agentes.estadisticas', props.agente.id), { params: { dias: dias.value }, silent: true });
        if (id === pedido) datos.value = data;
    } catch {
        if (id === pedido) error.value = 'No se pudieron cargar las estadísticas.';
    } finally {
        if (id === pedido) cargando.value = false;
    }
};
watch(dias, cargar, { immediate: true });

const nf = new Intl.NumberFormat('es-PE');
const tarjetas = computed(() => {
    const t = datos.value.totales;
    return [
        ['Conversaciones atendidas', nf.format(t.conversaciones), 'Un cliente cuenta una vez por día.'],
        ['Derivadas a una persona', nf.format(t.derivados), 'El bot pasó el chat a tu equipo.'],
        ['Mensajes sin respuesta por fallas', nf.format(t.fallas), 'La causa está en Registro.'],
        ['Mensajes que no le tocaban', nf.format(t.sin_responder), 'Chat en pausa, lo atendió una persona, chat personal…'],
        ['Tiempo en responder', t.msPromedio ? `${(t.msPromedio / 1000).toFixed(1)} s` : '—', 'Promedio, sin contar la espera a que el cliente termine.'],
    ];
});
const porcentaje = computed(() => {
    const t = datos.value.totales;
    return t.recibidos ? Math.round((t.respondidos * 100) / t.recibidos) : 0;
});
</script>

<template>
    <section class="min-w-0 rounded-2xl border border-border bg-card p-5 shadow-soft">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="font-medium text-ink">Estadísticas</h3>
                <p class="text-sm text-ink/60">Lo que atendió el agente en tus chats. El chat de prueba no cuenta.</p>
            </div>
            <div class="flex rounded-full bg-surface p-0.5 text-xs">
                <button
                    v-for="r in RANGOS"
                    :key="r[0]"
                    type="button"
                    class="rounded-full px-3 py-1 font-medium transition"
                    :class="dias === r[0] ? 'bg-vino text-vino-fg' : 'text-ink/60 hover:text-ink'"
                    @click="dias = r[0]"
                >{{ r[1] }}</button>
            </div>
        </div>

        <p v-if="error" class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-200">{{ error }}</p>
        <p v-if="!datos && cargando" class="py-16 text-center text-ink/50"><Loader2 class="inline size-5 animate-spin" /></p>

        <div v-if="datos" class="mt-5 space-y-6 transition-opacity" :class="cargando && 'opacity-60'">
            <div>
                <p class="text-3xl tabular-nums text-ink">{{ nf.format(datos.totales.respondidos) }}</p>
                <p class="text-sm text-ink/70">
                    mensajes respondidos por la IA, de {{ nf.format(datos.totales.recibidos) }} recibidos ({{ porcentaje }} %)
                </p>
            </div>

            <GraficoDiario
                titulo="Mensajes por día"
                :serie="datos.serie"
                :series="[{ clave: 'recibidos', nombre: 'Recibidos' }, { clave: 'respondidos', nombre: 'Respondidos por la IA' }]"
            />

            <dl class="divide-y divide-border border-t border-border">
                <div v-for="t in tarjetas" :key="t[0]" class="flex items-baseline justify-between gap-4 py-3">
                    <dt class="min-w-0">
                        <span class="block text-sm text-ink">{{ t[0] }}</span>
                        <span class="block text-xs text-ink/60">{{ t[2] }}</span>
                    </dt>
                    <dd class="shrink-0 text-lg tabular-nums text-ink">{{ t[1] }}</dd>
                </div>
            </dl>

            <p class="text-xs text-ink/60">Desde que se creó, el agente dio {{ nf.format(datos.historico) }} respuestas. El detalle por día empieza cuando se activó el registro.</p>
        </div>
    </section>
</template>
