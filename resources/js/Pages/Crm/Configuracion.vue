<script setup>
// Configuración del pipeline: la cola de entrada. Cada embudo se configura en su propio tablero.
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowRight, Inbox, KeyRound, MessageCircle, Sparkles, Users } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import Cabecera from '@/Components/Cabecera.vue';
import { Switch } from '@/Components/ui/switch';
import { color } from './util';

const props = defineProps({
    ajustes: { type: Object, default: () => ({ cola_activa: false, ia_activa: false }) },
    iaDisponible: { type: Boolean, default: false },
    colaTotal: { type: Number, default: 0 },
    embudos: { type: Array, default: () => [] },
});

const ajustes = useForm({ ...props.ajustes });
const guardar = (campo, valor) => {
    ajustes[campo] = valor;
    if (campo === 'cola_activa' && !valor) ajustes.ia_activa = false;
    ajustes.patch(route('crm.ajustes'), { preserveScroll: true });
};

const PASOS = [
    { icono: MessageCircle, titulo: 'Llega una conversación', texto: 'Un cliente nuevo escribe a tu WhatsApp y entra como caso sin identificar.' },
    { icono: KeyRound, titulo: 'Palabras clave', texto: 'Si escribe una palabra clave de un embudo, va directo ahí. Sin costo.' },
    { icono: Sparkles, titulo: 'Inteligencia artificial', texto: 'Si no alcanza, la IA lee los mensajes y elige el embudo (y le pone asunto).' },
    { icono: Users, titulo: 'Tu equipo decide', texto: 'Lo que no se identifica queda en la cola para que alguien lo ubique.' },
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
                </div>
            </section>

            <!-- Cómo reconoce cada embudo -->
            <section>
                <p class="antetitulo mb-2">Cómo reconoce cada embudo</p>
                <p class="mb-4 max-w-2xl text-sm text-ink/60">Las palabras clave y la descripción para la IA se editan en el tablero de cada embudo, con «Configurar embudo».</p>
                <p v-if="!embudos.length" class="py-6 text-sm text-ink/50">Aún no tienes embudos activos. Crea uno con el «+» de la sección Embudos del menú.</p>
                <ul class="divide-y divide-border border-y border-border">
                    <li v-for="e in embudos" :key="e.id">
                        <Link :href="route('crm', { embudo: e.id, configurar: 1 })" class="group flex items-center gap-4 py-4">
                            <span class="size-2.5 shrink-0 rounded-full" :class="color(e.color).dot"></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-ink">{{ e.nombre }}</p>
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
