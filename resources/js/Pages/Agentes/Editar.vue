<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertTriangle, ArrowLeft, Bot, CheckCircle2, FileText, Loader2, RotateCcw, Send, Smartphone, Trash2, Upload, UserRound,
} from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Estadisticas from './Estadisticas.vue';
import Eventos from './Eventos.vue';
import Registro from './Registro.vue';
import { Switch } from '@/Components/ui/switch';

const props = defineProps({
    agente: { type: Object, required: true },
    documentos: { type: Array, default: () => [] },
    dispositivos: { type: Array, default: () => [] },
    tonos: { type: Array, default: () => [] },
    esperas: { type: Array, default: () => [10] },
    maxEspera: { type: Number, default: 60 },
    limites: { type: Object, default: () => ({}) },
    eventos: { type: Array, default: () => [] },
    recordatorios: { type: Array, default: () => [] },
    cambios: { type: Array, default: () => [] },
    textoRecordatorio: { type: String, default: '' },
});

const puedeEventos = computed(() => (props.agente.capacidades || []).includes('eventos'));
const puedeAdmin = computed(() => (props.agente.capacidades || []).includes('admin'));
// Pestaña abierta (se recuerda en la URL para volver a ella tras guardar).
const pestanas = computed(() => [
    ['configuracion', 'Configuración'],
    ...(puedeEventos.value ? [['eventos', 'Eventos y recordatorios']] : []),
    ['estadisticas', 'Estadísticas'],
    ['registro', 'Registro'],
]);
const pedida = new URLSearchParams(window.location.search).get('pestana');
const pestana = ref(pestanas.value.some((t) => t[0] === pedida) ? pedida : 'configuracion');
watch(pestana, (p) => {
    const url = new URL(window.location.href);
    p !== 'configuracion' ? url.searchParams.set('pestana', p) : url.searchParams.delete('pestana');
    window.history.replaceState(window.history.state, '', url);
});

const campoClase = 'w-full rounded-lg border-input bg-card text-sm text-foreground shadow-sm placeholder:text-muted-foreground focus:border-primary focus:ring-primary';

const datosIniciales = () => {
    const d = { _negocio: props.agente.datos?._negocio || '' };
    props.agente.campos.forEach((c) => { d[c.clave] = props.agente.datos?.[c.clave] || ''; });
    return d;
};

const form = useForm({
    nombre: props.agente.nombre,
    tono: props.agente.tono,
    tono_detalle: props.agente.tono_detalle || '',
    datos: datosIniciales(),
    instrucciones: props.agente.instrucciones || '',
    instancias: [...props.agente.instancias],
    pausa_minutos: props.agente.pausa_minutos,
    espera_segundos: props.agente.espera_segundos,
    dividir_mensajes: props.agente.dividir_mensajes,
    mensaje_derivar: props.agente.mensaje_derivar || '',
    admins: [...(props.agente.admins || [])],
    habituales_minimo: props.agente.habituales_minimo || 3,
});

const guardar = () => form.patch(route('agentes.update', props.agente.id), {
    preserveScroll: true,
    onSuccess: () => form.defaults(),
});

const PAUSAS = [[15, '15 minutos'], [30, '30 minutos'], [60, '1 hora'], [120, '2 horas'], [240, '4 horas'], [480, '8 horas'], [1440, '24 horas']];

// ── Encender / apagar ──
const cambiando = ref(false);
const activar = (valor) => {
    if (form.isDirty) {
        alert('Primero guarda los cambios.');
        return;
    }
    cambiando.value = true;
    router.patch(route('agentes.activar', props.agente.id), { activo: valor }, { preserveScroll: true, onFinish: () => { cambiando.value = false; } });
};

const estado = computed(() => {
    const a = props.agente;
    if (!a.habilitado) return ['En pausa por Hilead', 'Hilead pausó este agente. Escríbenos si necesitas reactivarlo.', 'amber'];
    if (a.funcionando) return ['Respondiendo', 'Responde a los clientes que escriben a los números elegidos.', 'verde'];
    if (a.faltantes.length) return ['Por configurar', `Completa ${a.faltantes.join(', ')} para activarlo.`, 'vino'];
    if (!a.instancias.length) return ['Por configurar', 'Elige al menos un número donde responda.', 'vino'];
    return ['Apagado', 'Está listo. Actívalo cuando quieras que empiece a responder.', 'gris'];
});

// ── Documentos ──
const archivo = ref(null);
const subida = useForm({ archivo: null });
const subir = (e) => {
    const f = e.target.files?.[0];
    if (!f) return;
    subida.archivo = f;
    subida.post(route('agentes.documentos.store', props.agente.id), {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => { subida.reset(); if (archivo.value) archivo.value.value = ''; },
    });
};
const eliminarDocumento = (d) => {
    if (confirm(`¿Eliminar «${d.nombre}»? El agente dejará de usar su información.`)) {
        router.delete(route('agentes.documentos.destroy', [props.agente.id, d.id]), { preserveScroll: true });
    }
};
const tamano = (b) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

// Mientras haya documentos leyéndose, se refresca la lista.
let sondeo = null;
watch(() => props.documentos.some((d) => d.estado === 'procesando'), (hay) => {
    clearInterval(sondeo);
    if (hay) sondeo = setInterval(() => router.reload({ only: ['documentos'], preserveScroll: true }), 4000);
}, { immediate: true });
onBeforeUnmount(() => clearInterval(sondeo));

// ── Números ──
const alternarNumero = (d) => {
    if (d.ocupadoPor) return;
    const i = form.instancias.indexOf(d.instancia);
    i >= 0 ? form.instancias.splice(i, 1) : form.instancias.push(d.instancia);
};

// ── Chat de prueba ──
const turnos = ref([]);
// Probar como cliente o como administrador del bot (consultas y recordatorios; nada se guarda ni se envía).
const como = ref('cliente');
watch(como, () => reiniciarPrueba());
const textoPrueba = ref('');
const pensando = ref(false);
const errorPrueba = ref('');
const lista = ref(null);

const bajar = () => nextTick(() => { if (lista.value) lista.value.scrollTop = lista.value.scrollHeight; });

// Igual que en WhatsApp: espera a que termines de escribir (cada mensaje reinicia la cuenta) y responde en partes.
const esperando = ref(false);
let temporizador = null;
let pedido = 0;
const pausa = (ms) => new Promise((r) => setTimeout(r, ms));

const enviarPrueba = () => {
    const texto = textoPrueba.value.trim();
    if (!texto) return;
    turnos.value.push({ rol: 'cliente', texto });
    textoPrueba.value = '';
    errorPrueba.value = '';
    pedido++; // si estaba pensando, esa respuesta ya no sirve
    pensando.value = false;
    esperando.value = true;
    clearTimeout(temporizador);
    temporizador = setTimeout(pedirRespuesta, (props.agente.espera_segundos || 10) * 1000);
    bajar();
};

const pedirRespuesta = async () => {
    esperando.value = false;
    pensando.value = true;
    const id = ++pedido;
    bajar();
    try {
        const historial = turnos.value.slice(-30).map(({ rol, texto }) => ({ rol, texto }));
        const { data } = await axios.post(route('agentes.probar', props.agente.id), { turnos: historial, como: como.value }, { silent: true });
        for (const [i, parte] of data.mensajes.entries()) {
            if (id !== pedido) return;
            if (i > 0) await pausa(Math.min(600 + parte.length * 12, 2500));
            if (id !== pedido) return;
            turnos.value.push({ rol: 'agente', texto: parte, derivar: data.derivar && i === data.mensajes.length - 1 });
            bajar();
        }
    } catch (e) {
        if (id === pedido) errorPrueba.value = e.response?.data?.error || e.response?.data?.message || 'No se pudo probar. Intenta de nuevo.';
    } finally {
        if (id === pedido) pensando.value = false;
        bajar();
    }
};
const reiniciarPrueba = () => {
    pedido++;
    clearTimeout(temporizador);
    esperando.value = false;
    pensando.value = false;
    turnos.value = [];
    errorPrueba.value = '';
};
onBeforeUnmount(() => clearTimeout(temporizador));
</script>

<template>
    <Head :title="agente.nombre" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Link :href="route('agentes')" class="mb-3 inline-flex items-center gap-1 text-sm text-ink/55 hover:text-vino"><ArrowLeft class="size-4" /> Agentes</Link>
            <Cabecera :antetitulo="agente.plantilla" :titulo="agente.nombre" :descripcion="agente.descripcion || ''">
                <label class="flex items-center gap-3 rounded-full bg-card py-1.5 pl-4 pr-2 shadow-soft">
                    <span class="text-sm text-ink/70">{{ agente.activo ? 'Encendido' : 'Apagado' }}</span>
                    <Switch :model-value="agente.activo" :disabled="cambiando || !agente.habilitado" @update:model-value="activar" />
                </label>
            </Cabecera>
        </template>

        <div class="space-y-5">
            <AvisoFlash />

            <div
                class="flex items-start gap-3 rounded-2xl border p-4 text-sm"
                :class="{
                    'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100': estado[2] === 'verde',
                    'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100': estado[2] === 'amber',
                    'border-vino/30 bg-vino-subtle text-vino': estado[2] === 'vino',
                    'border-border bg-card text-ink/70': estado[2] === 'gris',
                }"
            >
                <CheckCircle2 v-if="estado[2] === 'verde'" class="mt-0.5 size-4 shrink-0" />
                <AlertTriangle v-else class="mt-0.5 size-4 shrink-0" />
                <p><span class="font-medium">{{ estado[0] }}.</span> {{ estado[1] }}</p>
            </div>

            <div class="flex w-fit max-w-full overflow-x-auto rounded-full bg-card p-1 shadow-soft">
                <button
                    v-for="t in pestanas"
                    :key="t[0]"
                    type="button"
                    class="whitespace-nowrap rounded-full px-4 py-1.5 text-sm font-medium transition"
                    :class="pestana === t[0] ? 'bg-vino text-vino-fg' : 'text-ink/60 hover:text-ink'"
                    @click="pestana = t[0]"
                >{{ t[1] }}</button>
            </div>

            <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
                <!-- ═════ Configuración ═════ -->
                <Eventos v-if="pestana === 'eventos'" :agente="agente" :eventos="eventos" :recordatorios="recordatorios" :texto-recordatorio="textoRecordatorio" />
                <Estadisticas v-if="pestana === 'estadisticas'" :agente="agente" />
                <Registro v-if="pestana === 'registro'" :agente="agente" />
                <form v-show="pestana === 'configuracion'" class="space-y-5" @submit.prevent="guardar">
                    <!-- Identidad -->
                    <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">Identidad</h3>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="nombre" value="Nombre del agente" />
                                <TextInput id="nombre" v-model="form.nombre" class="mt-1 block w-full" required placeholder="Ej: Sofía" />
                                <p class="mt-1 text-xs text-ink/50">Así se presenta con tus clientes.</p>
                                <InputError class="mt-1" :message="form.errors.nombre" />
                            </div>
                            <div>
                                <InputLabel for="negocio" value="Nombre de tu negocio" />
                                <TextInput id="negocio" v-model="form.datos._negocio" class="mt-1 block w-full" placeholder="Ej: TT Fitness Club" />
                            </div>
                        </div>
                    </section>

                    <!-- Tono -->
                    <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">Tono</h3>
                        <p class="text-sm text-ink/60">Cómo le habla a tus clientes.</p>
                        <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <label
                                v-for="t in tonos"
                                :key="t.clave"
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition"
                                :class="form.tono === t.clave ? 'border-vino/50 bg-vino-subtle/60' : 'border-border hover:bg-surface'"
                            >
                                <input v-model="form.tono" type="radio" :value="t.clave" class="mt-0.5 border-border text-vino focus:ring-vino/30" />
                                <span>
                                    <span class="block text-sm font-medium text-ink">{{ t.nombre }}</span>
                                    <span class="block text-xs text-ink/60">{{ t.descripcion }}</span>
                                </span>
                            </label>
                        </div>
                        <div class="mt-4">
                            <InputLabel for="tono_detalle" :value="form.tono === 'personalizado' ? 'Describe el tono' : 'Algo más sobre cómo debe hablar (opcional)'" />
                            <textarea
                                id="tono_detalle"
                                v-model="form.tono_detalle"
                                rows="2"
                                :class="campoClase"
                                class="mt-1"
                                maxlength="500"
                                placeholder="Ej: Motivador, como un entrenador. Usa 💪 de vez en cuando. Llama a los clientes «campeón»."
                            ></textarea>
                            <InputError class="mt-1" :message="form.errors.tono_detalle" />
                        </div>
                    </section>

                    <!-- Datos del negocio -->
                    <section v-if="agente.campos.length" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">Datos de tu negocio</h3>
                        <p class="text-sm text-ink/60">El agente responde solo con esta información y la de tus documentos. Los marcados con * son obligatorios para activarlo.</p>
                        <div class="mt-4 space-y-4">
                            <div v-for="c in agente.campos" :key="c.clave">
                                <InputLabel :for="`campo-${c.clave}`">{{ c.etiqueta }}<span v-if="c.requerido" class="text-vino"> *</span></InputLabel>
                                <textarea
                                    v-if="c.tipo === 'largo'"
                                    :id="`campo-${c.clave}`"
                                    v-model="form.datos[c.clave]"
                                    rows="4"
                                    :class="campoClase"
                                    class="mt-1"
                                    maxlength="5000"
                                    :placeholder="c.ayuda"
                                ></textarea>
                                <TextInput v-else :id="`campo-${c.clave}`" v-model="form.datos[c.clave]" class="mt-1 block w-full" :placeholder="c.ayuda" />
                                <InputError class="mt-1" :message="form.errors[`datos.${c.clave}`]" />
                            </div>
                        </div>
                    </section>

                    <!-- Indicaciones -->
                    <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">Indicaciones</h3>
                        <p class="text-sm text-ink/60">Lo que quieras que haga o evite. Escríbelo como se lo dirías a alguien nuevo en tu equipo.</p>
                        <textarea
                            v-model="form.instrucciones"
                            rows="5"
                            :class="campoClase"
                            class="mt-3"
                            maxlength="5000"
                            placeholder="Ej: Ofrece siempre la clase de prueba gratis. No hagas descuentos. Si preguntan por clases de box, diles que empiezan en marzo."
                        ></textarea>
                        <InputError class="mt-1" :message="form.errors.instrucciones" />
                    </section>

                    <!-- Números y comportamiento -->
                    <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">Dónde responde</h3>
                        <p class="text-sm text-ink/60">Cada número puede tener un solo agente.</p>
                        <div class="mt-4 space-y-2">
                            <button
                                v-for="d in dispositivos"
                                :key="d.instancia"
                                type="button"
                                class="flex w-full items-center gap-3 rounded-xl border p-3 text-left transition disabled:cursor-not-allowed disabled:opacity-50"
                                :class="form.instancias.includes(d.instancia) ? 'border-vino/50 bg-vino-subtle/60' : 'border-border hover:bg-surface'"
                                :disabled="!!d.ocupadoPor"
                                @click="alternarNumero(d)"
                            >
                                <input type="checkbox" :checked="form.instancias.includes(d.instancia)" :disabled="!!d.ocupadoPor" tabindex="-1" class="pointer-events-none rounded border-border text-vino focus:ring-vino/30" />
                                <Smartphone class="size-4 shrink-0 text-ink/50" />
                                <span class="min-w-0 flex-1 truncate text-sm text-ink">{{ d.etiqueta }}</span>
                                <span v-if="d.ocupadoPor" class="shrink-0 text-xs text-ink/50">Lo usa «{{ d.ocupadoPor }}»</span>
                                <span v-else-if="!d.conectado" class="shrink-0 text-xs text-amber-700 dark:text-amber-300">Desconectado</span>
                            </button>
                            <p v-if="!dispositivos.length" class="rounded-xl border border-dashed border-border p-4 text-center text-sm text-ink/50">
                                Aún no tienes números. <Link :href="route('dispositivos')" class="text-vino hover:underline">Conecta uno</Link>.
                            </p>
                        </div>
                        <InputError class="mt-1" :message="form.errors.instancias" />

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="pausa" value="Si alguien del equipo responde, el agente espera" />
                                <select id="pausa" v-model.number="form.pausa_minutos" :class="campoClase" class="mt-1">
                                    <option v-for="p in PAUSAS" :key="p[0]" :value="p[0]">{{ p[1] }}</option>
                                </select>
                                <p class="mt-1 text-xs text-ink/50">Así no interrumpe cuando una persona toma la conversación (desde Hilead o el celular).</p>
                            </div>
                            <div>
                                <InputLabel for="derivar" value="Mensaje al pasar con una persona (opcional)" />
                                <textarea id="derivar" v-model="form.mensaje_derivar" rows="2" :class="campoClase" class="mt-1" maxlength="500" placeholder="Te comunico con alguien del equipo, en breve te responde 🙌"></textarea>
                                <p class="mt-1 text-xs text-ink/50">Cuando no sabe algo o el cliente pide hablar con una persona, deja de responder ese chat y te avisa.</p>
                            </div>
                        </div>
                    </section>

                    <!-- Administradores del bot y habituales -->
                    <section v-if="puedeAdmin || puedeEventos" class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">{{ puedeAdmin ? 'Administradores del bot' : 'Habituales' }}</h3>
                        <p v-if="puedeAdmin" class="text-sm text-ink/60">
                            Desde estos números puedes escribirle al bot por WhatsApp para cambiar los datos de tu negocio
                            («cambia la dirección a…», «agrega esta oferta…»)<template v-if="puedeEventos">, crear o editar eventos, consultar inscritos y
                            pedirle que envíe recordatorios («mándales un recordatorio a las 8:30»)</template>. Siempre te pedirá confirmar antes de guardar o enviar.
                        </p>
                        <div v-if="puedeAdmin" class="mt-3 space-y-2">
                            <div v-for="(_, i) in form.admins" :key="i" class="flex items-center gap-2">
                                <TextInput v-model="form.admins[i]" class="block w-full max-w-xs text-sm" placeholder="Ej: 999 888 777" />
                                <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-red-50 hover:text-red-600" title="Quitar" @click="form.admins.splice(i, 1)"><Trash2 class="size-4" /></button>
                            </div>
                            <button v-if="form.admins.length < 10" type="button" class="text-sm text-vino hover:underline" @click="form.admins.push('')">+ Agregar número</button>
                            <InputError :message="form.errors.admins || Object.entries(form.errors).find(([k]) => k.startsWith('admins.'))?.[1]" />
                        </div>
                        <details v-if="cambios.length" class="mt-4 rounded-xl border border-border p-3">
                            <summary class="cursor-pointer text-sm text-ink">Cambios hechos por WhatsApp ({{ cambios.length }})</summary>
                            <ul class="mt-3 max-h-80 space-y-3 overflow-y-auto">
                                <li v-for="c in cambios" :key="c.id" class="border-t border-border pt-3 text-sm first:border-0 first:pt-0">
                                    <p class="text-ink">{{ c.tipo === 'evento' ? 'Evento: ' : '' }}{{ c.que }}</p>
                                    <p class="text-xs text-ink/55">{{ new Date(c.fecha).toLocaleString('es-PE', { dateStyle: 'medium', timeStyle: 'short' }) }}<template v-if="c.autor"> · {{ c.autor }}</template></p>
                                    <div class="mt-1 grid gap-2 text-xs sm:grid-cols-2">
                                        <p class="whitespace-pre-line rounded-lg bg-surface p-2 text-ink/60"><span class="block font-medium">Antes</span>{{ c.antes || '(vacío)' }}</p>
                                        <p class="whitespace-pre-line rounded-lg bg-surface p-2 text-ink/80"><span class="block font-medium">Ahora</span>{{ c.despues || '(vacío)' }}</p>
                                    </div>
                                </li>
                            </ul>
                        </details>
                        <div v-if="puedeEventos" class="mt-4 max-w-xs">
                            <InputLabel for="habituales" value="Es habitual quien vino al menos" />
                            <select id="habituales" v-model.number="form.habituales_minimo" :class="campoClase" class="mt-1">
                                <option v-for="n in [1, 2, 3, 4, 5, 6, 8, 10, 12, 15, 20]" :key="n" :value="n">{{ n }} {{ n === 1 ? 'vez' : 'veces' }} en 30 días</option>
                            </select>
                        </div>
                    </section>

                    <!-- Cómo conversa -->
                    <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <h3 class="font-medium text-ink">Cómo conversa</h3>
                        <p class="text-sm text-ink/60">Para que se sienta como una persona y no como un robot.</p>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="espera" value="Espera a que el cliente termine de escribir" />
                                <select id="espera" v-model.number="form.espera_segundos" :class="campoClase" class="mt-1">
                                    <option v-for="s in esperas" :key="s" :value="s">{{ s }} segundos</option>
                                </select>
                                <p class="mt-1 text-xs text-ink/50">
                                    Muchos clientes escriben en varios mensajes. Cada mensaje nuevo reinicia la espera y responde a todo junto.
                                    Si no para de escribir, responde igual a los {{ maxEspera }} segundos.
                                </p>
                            </div>
                            <div>
                                <InputLabel value="Respuestas largas" />
                                <label class="mt-1 flex cursor-pointer items-start gap-3 rounded-xl border border-border p-3 hover:bg-surface">
                                    <Switch v-model="form.dividir_mensajes" class="mt-0.5 shrink-0" />
                                    <span class="text-sm text-ink/75">Dividirlas en 2 o 3 mensajes, con «escribiendo…» entre cada uno, como lo haría una persona.</span>
                                </label>
                            </div>
                        </div>
                    </section>

                    <div class="sticky bottom-4 z-10 flex items-center justify-end gap-3 rounded-full border border-border bg-card/95 p-2 pl-5 shadow-soft backdrop-blur">
                        <span class="mr-auto text-sm" :class="form.isDirty ? 'text-vino' : 'text-ink/50'">{{ form.isDirty ? 'Tienes cambios sin guardar' : 'Todo guardado' }}</span>
                        <PrimaryButton :disabled="form.processing || !form.isDirty">Guardar cambios</PrimaryButton>
                    </div>
                </form>

                <!-- ═════ Documentos + prueba ═════ -->
                <div class="space-y-5 lg:sticky lg:top-6">
                    <section class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="font-medium text-ink">Documentos</h3>
                            <label class="flex cursor-pointer items-center gap-1.5 rounded-full bg-vino px-3 py-1 text-sm text-vino-fg hover:opacity-90" :class="{ 'pointer-events-none opacity-60': subida.processing || documentos.length >= limites.maxDocumentos }">
                                <Loader2 v-if="subida.processing" class="size-3.5 animate-spin" />
                                <Upload v-else class="size-3.5" />
                                Subir
                                <input ref="archivo" type="file" class="hidden" :accept="limites.extensiones.map((e) => '.' + e).join(',')" @change="subir" />
                            </label>
                        </div>
                        <p class="mt-1 text-xs text-ink/55">Cartas, listas de precios, reglamentos, preguntas frecuentes… PDF, Word, TXT o CSV de hasta {{ Math.round(limites.maxKb / 1024) }} MB.</p>
                        <InputError class="mt-2" :message="subida.errors.archivo" />

                        <ul class="mt-3 space-y-1.5">
                            <li v-for="d in documentos" :key="d.id" class="flex items-center gap-3 rounded-xl border border-border px-3 py-2">
                                <FileText class="size-4 shrink-0 text-ink/45" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm text-ink" :title="d.nombre">{{ d.nombre }}</p>
                                    <p class="text-xs" :class="d.estado === 'error' ? 'text-red-600 dark:text-red-400' : 'text-ink/50'">
                                        <template v-if="d.estado === 'procesando'"><Loader2 class="inline size-3 animate-spin" /> Leyendo…</template>
                                        <template v-else-if="d.estado === 'error'">{{ d.error || 'No se pudo leer' }}</template>
                                        <template v-else>{{ tamano(d.tamano) }} · listo</template>
                                    </p>
                                </div>
                                <button type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-red-50 hover:text-red-600" title="Eliminar" @click="eliminarDocumento(d)"><Trash2 class="size-4" /></button>
                            </li>
                            <li v-if="!documentos.length" class="rounded-xl border border-dashed border-border p-4 text-center text-xs text-ink/50">Sin documentos.</li>
                        </ul>
                    </section>

                    <section class="flex h-[520px] flex-col rounded-2xl border border-border bg-card shadow-soft">
                        <div class="flex items-center justify-between gap-2 border-b border-border px-5 py-3">
                            <div>
                                <h3 class="font-medium text-ink">Probar</h3>
                                <p class="text-xs text-ink/50">{{ como === 'admin' ? 'Escribe como administrador. Nada se guarda ni se envía.' : 'Escribe como un cliente. No se envía nada por WhatsApp.' }}</p>
                                <div v-if="puedeAdmin" class="mt-2 flex w-fit rounded-full bg-surface p-0.5 text-xs">
                                    <button v-for="c in [['cliente', 'Cliente'], ['admin', 'Administrador']]" :key="c[0]" type="button" class="rounded-full px-3 py-1 transition" :class="como === c[0] ? 'bg-vino text-vino-fg' : 'text-ink/60'" @click="como = c[0]">{{ c[1] }}</button>
                                </div>
                            </div>
                            <button v-if="turnos.length" type="button" class="rounded-lg p-1.5 text-ink/50 hover:bg-surface hover:text-ink" title="Empezar de nuevo" @click="reiniciarPrueba"><RotateCcw class="size-4" /></button>
                        </div>

                        <div ref="lista" class="flex-1 space-y-2 overflow-y-auto bg-surface/60 p-4">
                            <p v-if="form.isDirty" class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-100">Guarda los cambios para probarlos: la prueba usa lo guardado.</p>
                            <p v-if="!turnos.length" class="py-10 text-center text-sm text-ink/45">Escribe por ejemplo «Hola, ¿cuánto cuesta el plan mensual?»</p>
                            <div v-for="(t, i) in turnos" :key="i" class="flex" :class="t.rol === 'cliente' ? 'justify-end' : 'justify-start'">
                                <div
                                    class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl px-3 py-2 text-sm"
                                    :class="t.rol === 'cliente' ? 'rounded-br-md bg-vino text-vino-fg' : 'rounded-bl-md bg-card text-ink ring-1 ring-border'"
                                >
                                    <p v-if="t.rol === 'agente'" class="mb-0.5 flex items-center gap-1 text-[11px] text-ink/45"><Bot class="size-3" /> {{ agente.nombre }}</p>
                                    <p v-else class="mb-0.5 flex items-center justify-end gap-1 text-[11px] opacity-70"><UserRound class="size-3" /> Cliente</p>
                                    {{ t.texto }}
                                    <p v-if="t.derivar" class="mt-1.5 rounded-lg bg-amber-50 px-2 py-1 text-[11px] text-amber-800 dark:bg-amber-500/15 dark:text-amber-100">Aquí pasaría la conversación a tu equipo y dejaría de responder.</p>
                                </div>
                            </div>
                            <div v-if="esperando" class="text-xs text-ink/45">Esperando a que termines de escribir ({{ agente.espera_segundos }} s)…</div>
                            <div v-if="pensando" class="flex items-center gap-2 text-xs text-ink/50"><Loader2 class="size-3.5 animate-spin" /> {{ agente.nombre }} está escribiendo…</div>
                            <p v-if="errorPrueba" class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-200">{{ errorPrueba }}</p>
                        </div>

                        <form class="flex items-center gap-2 border-t border-border p-3" @submit.prevent="enviarPrueba">
                            <TextInput v-model="textoPrueba" class="block w-full text-sm" placeholder="Escribe un mensaje…" />
                            <button type="submit" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-vino text-vino-fg hover:opacity-90 disabled:opacity-50" :disabled="!textoPrueba.trim()" aria-label="Enviar"><Send class="size-4" /></button>
                        </form>
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
