<script setup>
// Pestaña "Registro" del agente: consola con lo que hizo el bot en cada mensaje y por qué falló o no respondió.
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { AlertTriangle, Loader2, RefreshCw } from 'lucide-vue-next';

const props = defineProps({ agente: { type: Object, required: true } });

const FILTROS = [['', 'Todo'], ['errores', 'Fallas'], ['respondidos', 'Respondidos'], ['omitidos', 'No respondió'], ['pruebas', 'Pruebas']];
const ESTADOS = {
    esperando: ['ESPERANDO', 'text-sky-300'],
    reintentando: ['REINTENTA', 'text-amber-300'],
    respondio: ['RESPONDIÓ', 'text-emerald-300'],
    derivo: ['DERIVÓ', 'text-violet-300'],
    error: ['ERROR', 'text-red-300'],
    atascado: ['ATASCADO', 'text-red-300'],
    omitido: ['OMITIDO', 'text-slate-400'],
};
const MOTIVOS = {
    ia_sin_clave: 'Falta la clave de la IA (GEMINI_API_KEY) en el servidor. Agrégala en la web y en el worker, y vuelve a desplegar.',
    ia_clave: 'La clave de la IA no es válida o no tiene permiso.',
    ia_cuota: 'Se alcanzó el límite de uso de la IA. Espera a que se renueve o amplía el plan.',
    ia_saturada: 'La IA está saturada en este momento. Suele pasar en unos minutos.',
    ia_conexion: 'No se pudo conectar con la IA, o tardó demasiado.',
    ia_error: 'La IA devolvió un error.',
    ia_vacia: 'La IA no devolvió ningún mensaje.',
    envio: 'Falló al preparar o enviar la respuesta.',
    envio_parcial: 'Se envió solo una parte de la respuesta.',
    proceso: 'El proceso se cortó antes de terminar.',
    pausa: 'El bot está en pausa en este chat.',
    persona: 'Una persona del equipo respondió antes que el bot.',
    propio: 'El número se escribió a sí mismo: el bot solo responde a otras personas.',
    sticker: 'Solo envió un sticker.',
    personal: 'El CRM marcó este chat como personal (Descartadas).',
    limite: 'Se llegó al máximo de respuestas del día en este chat.',
    atendido: 'El último mensaje del chat ya era nuestro.',
    sin_texto: 'No se encontró un mensaje del cliente que se pueda leer.',
    vencido: 'Se procesó demasiado tarde y ya no se respondió.',
    apagado: 'El agente se apagó o dejó de atender este número.',
};

const registros = ref([]);
const problemas = ref([]);
const resumen = ref({});
const hayMas = ref(false);
const filtro = ref('');
const limite = ref(50);
const cargando = ref(false);
const error = ref('');
let pedido = 0;

const cargar = async () => {
    const id = ++pedido;
    cargando.value = true;
    try {
        const { data } = await axios.get(route('agentes.registros', props.agente.id), { params: { filtro: filtro.value, limite: limite.value }, silent: true });
        if (id !== pedido) return;
        registros.value = data.registros;
        problemas.value = data.problemas;
        resumen.value = data.resumen;
        hayMas.value = data.hayMas;
        error.value = '';
    } catch {
        if (id === pedido) error.value = 'No se pudo cargar el registro.';
    } finally {
        if (id === pedido) cargando.value = false;
    }
};
watch(filtro, () => { limite.value = 50; cargar(); });
const verMas = () => { limite.value += 50; cargar(); };

// Se actualiza solo mientras la pestaña está a la vista.
let sondeo = null;
onMounted(() => {
    cargar();
    sondeo = setInterval(() => { if (!document.hidden && !cargando.value) cargar(); }, 10000);
});
onBeforeUnmount(() => { pedido++; clearInterval(sondeo); });

const hora = (f) => new Date(f).toLocaleString('es-PE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
const explicacion = (r) => (r.estado === 'atascado' ? 'La cola no lo procesó. Revisa que el worker esté corriendo.' : MOTIVOS[r.motivo] || '');
</script>

<template>
    <section class="min-w-0 rounded-2xl border border-border bg-card p-5 shadow-soft">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="font-medium text-ink">Registro del bot</h3>
                <p class="text-sm text-ink/60">Qué hizo con cada mensaje y por qué falló o no respondió. Se guardan los últimos {{ resumen.dias || 14 }} días.</p>
            </div>
            <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-surface hover:text-ink" title="Actualizar" aria-label="Actualizar" @click="cargar">
                <RefreshCw class="size-4" :class="cargando && 'animate-spin'" />
            </button>
        </div>

        <ul v-if="problemas.length" class="mt-4 space-y-1.5 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-100">
            <li v-for="p in problemas" :key="p" class="flex items-start gap-2"><AlertTriangle class="mt-0.5 size-4 shrink-0" /> {{ p }}</li>
        </ul>

        <p class="mt-4 text-sm text-ink/70">
            Últimas 24 h: {{ resumen.respondidos || 0 }} respondidos · {{ resumen.errores || 0 }} con falla · {{ resumen.omitidos || 0 }} sin responder
        </p>

        <div class="mt-3 flex flex-wrap gap-1">
            <button
                v-for="f in FILTROS"
                :key="f[0]"
                type="button"
                class="rounded-full px-3 py-1 text-xs font-medium transition"
                :class="filtro === f[0] ? 'bg-vino text-vino-fg' : 'bg-surface text-ink/60 hover:text-ink'"
                @click="filtro = f[0]"
            >{{ f[1] }}</button>
        </div>

        <div class="mt-3 max-h-[620px] overflow-y-auto rounded-xl bg-slate-950 p-3 font-mono text-xs leading-relaxed text-slate-200">
            <p v-if="error" class="text-red-300">{{ error }}</p>
            <p v-else-if="!registros.length" class="py-8 text-center text-slate-400">
                <Loader2 v-if="cargando" class="inline size-4 animate-spin" />
                <template v-else>{{ filtro ? 'Nada con este filtro.' : 'Aún no hay actividad. Escríbele al bot o usa el chat de prueba.' }}</template>
            </p>
            <div v-for="r in registros" :key="r.id" class="border-b border-slate-800 py-2 last:border-0">
                <p class="flex flex-wrap items-baseline gap-x-3">
                    <span class="text-slate-400">{{ hora(r.fecha) }}</span>
                    <span class="font-semibold" :class="ESTADOS[r.estado]?.[1]">{{ ESTADOS[r.estado]?.[0] || r.estado }}</span>
                    <Link v-if="r.origen === 'chat' && r.jid" :href="route('chat', { instancia: r.instancia, jid: r.jid })" class="underline decoration-slate-600 underline-offset-2 hover:decoration-slate-200">{{ r.cliente || 'Ver chat' }}</Link>
                    <span v-else>{{ r.cliente }}</span>
                    <span v-if="r.mensajes > 1" class="text-slate-400">{{ r.mensajes }} mensajes</span>
                    <span v-if="r.ms" class="text-slate-400">{{ (r.ms / 1000).toFixed(1) }} s</span>
                </p>
                <p v-if="explicacion(r)" class="break-words" :class="['error', 'atascado', 'reintentando'].includes(r.estado) ? ESTADOS[r.estado][1] : 'text-slate-300'">{{ explicacion(r) }}</p>
                <p v-if="r.detalle" class="break-words text-slate-400">{{ r.detalle }}</p>
                <p v-if="r.pregunta" class="whitespace-pre-wrap break-words"><span class="text-slate-400">Cliente:</span> {{ r.pregunta }}</p>
                <p v-if="r.respuesta" class="whitespace-pre-wrap break-words"><span class="text-slate-400">Bot:</span> {{ r.respuesta }}</p>
            </div>
            <button v-if="hayMas" type="button" class="mt-2 w-full rounded-lg py-2 text-slate-300 hover:bg-slate-900" @click="verMas">Ver más</button>
        </div>
    </section>
</template>
