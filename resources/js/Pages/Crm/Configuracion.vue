<script setup>
// Configuración del pipeline: la cola de entrada. Cada embudo se configura en su propio tablero.
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Archive, ArrowRight, Bell, Inbox, KeyRound, MessageCircle, Sparkles, UserCheck, Users } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import Cabecera from '@/Components/Cabecera.vue';
import { Switch } from '@/Components/ui/switch';
import { MODOS_AVANCE, color } from './util';

const props = defineProps({
    ajustes: { type: Object, default: () => ({ cola_activa: false, ia_activa: false, descartar_personales: true, reevaluar_descartadas: false, id_coordinador: null, derivacion: 'sugerir', minutos_pendiente: 30 }) },
    equipo: { type: Array, default: () => [] },
    pushDisponible: { type: Boolean, default: false },
    iaDisponible: { type: Boolean, default: false },
    colaTotal: { type: Number, default: 0 },
    descartadasTotal: { type: Number, default: 0 },
    embudos: { type: Array, default: () => [] },
});

const ajustes = useForm({ ...props.ajustes });
const guardar = (campo, valor) => {
    ajustes[campo] = valor;
    if (campo === 'cola_activa' && !valor) ajustes.ia_activa = false;
    if (campo === 'descartar_personales' && !valor) ajustes.reevaluar_descartadas = false;
    ajustes.patch(route('crm.ajustes'), { preserveScroll: true });
};

// Coordinador de entrada: qué hace la IA cuando identifica el embudo de un caso.
const DERIVACIONES = {
    manual: { nombre: 'Lo decide el coordinador', ayuda: 'Todos los casos quedan con él; los deriva o los resuelve.' },
    sugerir: { nombre: 'La IA sugiere', ayuda: 'Propone derivarlo al responsable del embudo; el coordinador acepta o lo atiende él.' },
    automatico: { nombre: 'La IA deriva sola', ayuda: 'Pasa directo al responsable del embudo y le llega el aviso.' },
};
const MINUTOS = [[0, 'No avisar'], [15, '15 minutos'], [30, '30 minutos'], [60, '1 hora'], [120, '2 horas']];
const sinResponsable = computed(() => props.embudos.filter((e) => !e.responsable));

const PASOS = [
    { icono: MessageCircle, titulo: 'Llega una conversación', texto: 'Un cliente nuevo escribe a tu WhatsApp y entra como caso sin identificar.' },
    { icono: KeyRound, titulo: 'Palabras clave', texto: 'Si escribe una palabra clave de un embudo, va directo ahí. Sin costo.' },
    { icono: Sparkles, titulo: 'Inteligencia artificial', texto: 'Si no alcanza, la IA lee los mensajes y elige el embudo (y le pone asunto).' },
    { icono: Users, titulo: 'Tu equipo decide', texto: 'Lo dudoso queda en la cola para que alguien lo ubique; las charlas personales van a Descartadas.' },
];
</script>

<template>
    <Head title="Cola de entrada" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera
                antetitulo="Pipeline · Configuración"
                titulo="Cola de"
                acento="entrada"
                descripcion="Cada conversación nueva se convierte en un caso y se ordena sola en el embudo que le corresponde."
            >
                <Link :href="route('crm', { embudo: 'cola' })" class="inline-flex items-center gap-2 rounded-full border border-vino px-5 py-2 text-sm font-medium text-vino transition hover:bg-vino-subtle">
                    <Inbox class="size-4" /> Ver la cola
                    <span v-if="colaTotal" class="rounded-full bg-vino px-1.5 text-[11px] tabular-nums text-vino-fg">{{ colaTotal }}</span>
                </Link>
                <Link :href="route('crm', { embudo: 'cola', bandeja: 'descartadas' })" class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium text-ink/60 transition hover:bg-surface hover:text-ink">
                    <Archive class="size-4" /> Descartadas
                    <span v-if="descartadasTotal" class="tabular-nums text-ink/40">{{ descartadasTotal }}</span>
                </Link>
            </Cabecera>
        </template>

        <div class="space-y-12 pb-10">
            <AvisoFlash />

            <!-- Cómo funciona: cuatro pasos numerados unidos por una línea punteada -->
            <section>
                <p class="antetitulo mb-6">Cómo funciona</p>
                <ol class="relative grid gap-8 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
                    <div aria-hidden="true" class="absolute left-5 right-5 top-5 hidden border-t-2 border-dotted border-vino/25 lg:block"></div>
                    <li v-for="(p, i) in PASOS" :key="i" class="relative">
                        <span class="relative flex size-10 items-center justify-center rounded-full bg-vino text-vino-fg ring-8 ring-surface">
                            <component :is="p.icono" class="size-[18px]" />
                        </span>
                        <p class="mt-4 text-[11px] tabular-nums tracking-[0.2em] text-ink/40">0{{ i + 1 }}</p>
                        <p class="mt-1 text-base font-medium text-ink">{{ p.titulo }}</p>
                        <p class="mt-1 text-sm leading-relaxed text-ink/60">{{ p.texto }}</p>
                    </li>
                </ol>
            </section>

            <!-- Ajustes: filas con interruptor, separadas por líneas -->
            <section>
                <p class="antetitulo mb-2">Ajustes</p>
                <div class="divide-y divide-border border-y border-border">
                    <div class="flex items-center gap-6 py-6">
                        <div class="min-w-0 flex-1">
                            <p class="text-base font-medium text-ink">Crear un caso por cada conversación nueva</p>
                            <p class="mt-1 max-w-2xl text-sm text-ink/60">Solo si el contacto no tiene ya un caso abierto. Los casos entran a la cola hasta que se identifique su embudo.</p>
                        </div>
                        <Switch
                            :model-value="ajustes.cola_activa"
                            :disabled="ajustes.processing"
                            class="data-[state=checked]:bg-vino"
                            aria-label="Crear un caso por cada conversación nueva"
                            @update:model-value="guardar('cola_activa', $event)"
                        />
                    </div>
                    <div class="flex items-center gap-6 py-6" :class="{ 'opacity-50': !ajustes.cola_activa }">
                        <div class="min-w-0 flex-1">
                            <p class="flex items-center gap-2 text-base font-medium text-ink"><Sparkles class="size-4 text-vino" /> Clasificar con IA</p>
                            <p class="mt-1 max-w-2xl text-sm text-ink/60">Google Gemini, como máximo 3 consultas por caso. Los saludos («hola», «buenas») no la usan: espera a que el cliente diga qué necesita.</p>
                            <p v-if="ajustes.ia_activa && !iaDisponible" class="mt-2 text-sm text-amber-700 dark:text-amber-300">
                                Falta configurar la clave de la IA en el servidor (GEMINI_API_KEY). Mientras tanto solo se usan las palabras clave.
                            </p>
                        </div>
                        <Switch
                            :model-value="ajustes.ia_activa"
                            :disabled="!ajustes.cola_activa || ajustes.processing"
                            class="data-[state=checked]:bg-vino"
                            aria-label="Clasificar con IA"
                            @update:model-value="guardar('ia_activa', $event)"
                        />
                    </div>
                    <div class="flex items-center gap-6 py-6" :class="{ 'opacity-50': !ajustes.ia_activa }">
                        <div class="min-w-0 flex-1">
                            <p class="flex items-center gap-2 text-base font-medium text-ink"><Archive class="size-4 text-vino" /> Apartar las charlas personales</p>
                            <p class="mt-1 max-w-2xl text-sm text-ink/60">«¿Cómo estás?», «¿qué haces?», amigos o familia: si la IA ve que no es un tema del negocio, el caso pasa a <span class="font-medium text-ink">Descartadas</span> y no ensucia la cola. Puedes devolverlo cuando quieras.</p>
                        </div>
                        <Switch
                            :model-value="ajustes.descartar_personales"
                            :disabled="!ajustes.ia_activa || ajustes.processing"
                            class="data-[state=checked]:bg-vino"
                            aria-label="Apartar las charlas personales"
                            @update:model-value="guardar('descartar_personales', $event)"
                        />
                    </div>
                    <div class="flex items-center gap-6 py-6" :class="{ 'opacity-50': !ajustes.ia_activa || !ajustes.descartar_personales }">
                        <div class="min-w-0 flex-1">
                            <p class="text-base font-medium text-ink">Volver a evaluar si la persona escribe de nuevo</p>
                            <p class="mt-1 max-w-2xl text-sm text-ink/60">Apagado: lo descartado queda así hasta que alguien de tu equipo lo cambie. Encendido: cuando vuelve a escribir, regresa a la cola y se clasifica otra vez.</p>
                        </div>
                        <Switch
                            :model-value="ajustes.reevaluar_descartadas"
                            :disabled="!ajustes.ia_activa || !ajustes.descartar_personales || ajustes.processing"
                            class="data-[state=checked]:bg-vino"
                            aria-label="Volver a evaluar si la persona escribe de nuevo"
                            @update:model-value="guardar('reevaluar_descartadas', $event)"
                        />
                    </div>
                </div>
            </section>

            <!-- Coordinador de entrada y avisos -->
            <section>
                <p class="antetitulo mb-2">Coordinador de entrada</p>
                <div class="divide-y divide-border border-y border-border">
                    <div class="flex flex-col gap-4 py-6 sm:flex-row sm:items-center sm:gap-6">
                        <div class="min-w-0 flex-1">
                            <p class="flex items-center gap-2 text-base font-medium text-ink"><UserCheck class="size-4 text-vino" /> Quién recibe los casos nuevos</p>
                            <p class="mt-1 max-w-2xl text-sm text-ink/60">Cada caso que entra a la cola queda a su cargo (y su chat también): lo deriva a otra persona o lo resuelve él. Puede ver la cola y cambiar responsables aunque su área no lo tenga. Necesita acceso al número de WhatsApp para responder.</p>
                        </div>
                        <select
                            :value="ajustes.id_coordinador ?? ''"
                            :disabled="ajustes.processing"
                            class="w-full rounded-full border-border bg-card py-2 pl-4 pr-9 text-sm text-ink focus:border-vino focus:ring-vino/30 sm:w-64"
                            aria-label="Coordinador de entrada"
                            @change="guardar('id_coordinador', $event.target.value ? Number($event.target.value) : null)"
                        >
                            <option value="">Nadie (quedan sin responsable)</option>
                            <option v-for="p in equipo" :key="p.id" :value="p.id">{{ p.nombre }}{{ p.esAdmin ? ' (admin)' : p.area ? ` · ${p.area}` : '' }}</option>
                        </select>
                    </div>

                    <div class="py-6">
                        <p class="flex items-center gap-2 text-base font-medium text-ink"><Sparkles class="size-4 text-vino" /> Cuando se identifica el embudo del caso</p>
                        <p class="mt-1 max-w-2xl text-sm text-ink/60">Se deriva al <span class="font-medium text-ink">responsable del embudo</span> (se elige en «Configurar embudo»). Si el embudo no tiene responsable, o es el mismo coordinador, se le avisa que el caso es para él.</p>
                        <div class="mt-4 grid gap-2 sm:grid-cols-3">
                            <button
                                v-for="(m, k) in DERIVACIONES"
                                :key="k"
                                type="button"
                                class="rounded-xl border p-3 text-left transition"
                                :class="ajustes.derivacion === k ? 'border-vino bg-vino-subtle/60 ring-1 ring-vino/30' : 'border-border bg-card hover:border-vino/40'"
                                :disabled="ajustes.processing"
                                @click="guardar('derivacion', k)"
                            >
                                <p class="text-sm font-medium" :class="ajustes.derivacion === k ? 'text-vino' : 'text-ink'">{{ m.nombre }}</p>
                                <p class="mt-0.5 text-xs leading-snug text-ink/55">{{ m.ayuda }}</p>
                            </button>
                        </div>
                        <p v-if="ajustes.derivacion !== 'manual' && sinResponsable.length" class="mt-3 text-sm text-amber-700 dark:text-amber-300">
                            Sin responsable: {{ sinResponsable.map((e) => e.nombre).join(', ') }}. Sus casos se quedan con el coordinador.
                        </p>
                    </div>

                    <div class="flex flex-col gap-4 py-6 sm:flex-row sm:items-center sm:gap-6">
                        <div class="min-w-0 flex-1">
                            <p class="flex items-center gap-2 text-base font-medium text-ink"><Bell class="size-4 text-vino" /> Avisar casos sin atender</p>
                            <p class="mt-1 max-w-2xl text-sm text-ink/60">Si el cliente escribió y nadie le respondió, o el caso sigue en la cola sin derivar, se avisa a su responsable (o al coordinador). Se repite cada tanto, hasta 3 veces. Los casos nuevos siempre se avisan al momento.</p>
                            <p v-if="!pushDisponible" class="mt-2 text-sm text-amber-700 dark:text-amber-300">Las notificaciones push no están configuradas en el servidor (VAPID): por ahora solo se verán en la campanita.</p>
                        </div>
                        <select
                            :value="ajustes.minutos_pendiente"
                            :disabled="ajustes.processing"
                            class="w-full rounded-full border-border bg-card py-2 pl-4 pr-9 text-sm text-ink focus:border-vino focus:ring-vino/30 sm:w-64"
                            aria-label="Avisar casos sin atender después de"
                            @change="guardar('minutos_pendiente', Number($event.target.value))"
                        >
                            <option v-for="[v, t] in MINUTOS" :key="v" :value="v">{{ v ? `Después de ${t}` : t }}</option>
                        </select>
                    </div>
                </div>
            </section>

            <!-- Cómo reconoce cada embudo -->
            <section>
                <p class="antetitulo mb-2">Cómo reconoce cada embudo</p>
                <p class="mb-4 max-w-2xl text-sm text-ink/60">Las palabras clave, la descripción para la IA, el avance de etapas con IA y los mensajes automáticos se editan en el tablero de cada embudo, con «Configurar embudo».</p>
                <p v-if="!embudos.length" class="py-6 text-sm text-ink/50">Aún no tienes embudos activos. Crea uno con el «+» de la sección Embudos del menú.</p>
                <ul class="divide-y divide-border border-y border-border">
                    <li v-for="e in embudos" :key="e.id">
                        <Link :href="route('crm', { embudo: e.id, configurar: 1 })" class="group flex items-center gap-4 py-4">
                            <span class="size-2.5 shrink-0 rounded-full" :class="color(e.color).dot"></span>
                            <div class="min-w-0 flex-1">
                                <p class="flex items-center gap-2 text-sm font-medium text-ink">
                                    {{ e.nombre }}
                                    <span v-if="e.avance && e.avance !== 'apagado'" class="inline-flex items-center gap-1 rounded-full bg-surface px-2 py-0.5 text-[11px] font-normal text-ink/60" title="Avance de etapas con IA">
                                        <Sparkles class="size-3 text-vino" /> {{ MODOS_AVANCE[e.avance].nombre }}
                                    </span>
                                    <span class="inline-flex items-center gap-1 rounded-full bg-surface px-2 py-0.5 text-[11px] font-normal" :class="e.responsable ? 'text-ink/60' : 'text-ink/35'" title="Responsable del embudo">
                                        <UserCheck class="size-3" /> {{ e.responsable || 'Sin responsable' }}
                                    </span>
                                </p>
                                <p class="mt-1 flex flex-wrap gap-1.5">
                                    <span v-for="p in e.palabras.slice(0, 8)" :key="p" class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs text-vino">{{ p }}</span>
                                    <span v-if="e.palabras.length > 8" class="px-1 text-xs text-ink/40">+{{ e.palabras.length - 8 }}</span>
                                    <span v-if="!e.palabras.length" class="text-xs text-ink/40">Sin palabras clave</span>
                                </p>
                                <p v-if="e.descripcionIa" class="mt-1.5 flex items-start gap-1.5 text-xs text-ink/50"><Sparkles class="mt-0.5 size-3 shrink-0" />{{ e.descripcionIa }}</p>
                            </div>
                            <ArrowRight class="size-4 shrink-0 text-ink/30 transition group-hover:translate-x-0.5 group-hover:text-vino" />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
