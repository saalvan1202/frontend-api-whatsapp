<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Bot, ChevronRight, FileText, MessageSquare, Smartphone } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';

defineProps({
    agentes: { type: Array, default: () => [] },
});

const nf = new Intl.NumberFormat('es-PE');

const estado = (a) => {
    if (!a.habilitado) return ['En pausa por Hilead', 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-200'];
    if (a.funcionando) return ['Respondiendo', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-200'];
    if (a.faltantes.length || !a.numeros.length) return ['Por configurar', 'bg-vino-subtle text-vino'];
    return ['Apagado', 'bg-surface text-ink/60'];
};
</script>

<template>
    <Head title="Agentes de IA" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera
                antetitulo="WhatsApp"
                titulo="Agentes"
                acento="de IA"
                descripcion="Asistentes que responden a tus clientes por WhatsApp con la información de tu negocio. Personalízalos a tu manera: lo que configures aquí es solo tuyo."
            />
        </template>

        <div class="space-y-4">
            <AvisoFlash />

            <div v-if="!agentes.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                <Bot class="mx-auto size-10 text-ink/30" />
                <p class="mt-3 font-medium text-ink">Aún no tienes agentes</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink/60">Cuando Hilead te asigne un agente aparecerá aquí para que lo personalices con los datos de tu negocio.</p>
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="a in agentes"
                    :key="a.id"
                    :href="route('agentes.show', a.id)"
                    class="group flex flex-col rounded-2xl border border-border bg-card p-5 shadow-soft transition hover:border-vino/40"
                >
                    <div class="flex items-start gap-3">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-vino-subtle text-vino"><Bot class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-lg font-medium text-ink">{{ a.nombre }}</p>
                            <p class="truncate text-xs text-ink/50">{{ a.plantilla }}</p>
                        </div>
                        <span class="shrink-0 rounded-full px-2 py-0.5 text-xs" :class="estado(a)[1]">{{ estado(a)[0] }}</span>
                    </div>
                    <p v-if="a.descripcion" class="mt-3 line-clamp-2 text-sm text-ink/60">{{ a.descripcion }}</p>

                    <div class="mt-4 flex flex-1 flex-wrap content-end gap-x-4 gap-y-1 text-xs text-ink/55">
                        <span class="flex items-center gap-1"><Smartphone class="size-3.5" /> {{ a.numeros.length ? a.numeros.join(', ') : 'Sin número' }}</span>
                        <span class="flex items-center gap-1"><FileText class="size-3.5" /> {{ a.documentos }} documentos</span>
                        <span class="flex items-center gap-1"><MessageSquare class="size-3.5" /> {{ nf.format(a.respuestas) }} respuestas</span>
                    </div>
                    <p v-if="a.faltantes.length" class="mt-2 text-xs text-vino">Completa: {{ a.faltantes.join(', ') }}</p>

                    <span class="mt-4 flex items-center justify-end gap-1 border-t border-border pt-3 text-sm text-vino">
                        Personalizar <ChevronRight class="size-4 transition group-hover:translate-x-0.5" />
                    </span>
                </Link>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
