<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, ExternalLink, Link2, Unplug, Video } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import Cabecera from '@/Components/Cabecera.vue';
import Modal from '@/Components/Modal.vue';
import CambiarReunion from '@/Components/CambiarReunion.vue';

const props = defineProps({
    google: { type: Object, default: () => ({}) },
    reuniones: { type: Array, default: () => [] },
});

const confirmando = ref(false);

// Cambiar la fecha de una reunión (el enlace de Meet se mantiene).
const cambiando = ref(null);
const aviso = ref('');
const alCambiar = (r, nota, mensaje) => {
    cambiando.value = null;
    aviso.value = mensaje || '';
    router.reload({ only: ['reuniones'] });
};

const desconectar = () => {
    router.delete(route('integraciones.google.desconectar'), {
        preserveScroll: true,
        onFinish: () => (confirmando.value = false),
    });
};

const fecha = (iso) => new Date(iso).toLocaleString('es-PE', {
    weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
});
const pasada = (r) => new Date(r.fin) < new Date();
</script>

<template>
    <Head title="Integraciones" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Integraciones" titulo="Servicios" acento="conectados" descripcion="Conecta servicios externos para usarlos desde el chat y el CRM." />
        </template>

        <div class="space-y-6">
            <AvisoFlash />
            <p v-if="aviso" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">{{ aviso }}</p>

            <!-- Google -->
            <section class="rounded-2xl border border-border bg-card p-6 shadow-sm">
                <div class="flex flex-wrap items-start gap-4">
                    <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-surface ring-1 ring-border">
                        <!-- "G" neutra (sin logos de marca) -->
                        <span class="text-xl font-medium text-ink">G</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-lg font-medium text-ink">Google · Calendar y Meet</h3>
                            <span v-if="google.conectado" class="flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <CheckCircle2 class="size-3.5" /> Conectado
                            </span>
                            <span v-else class="rounded-full bg-surface px-2.5 py-0.5 text-xs font-semibold text-ink/60">Sin conectar</span>
                        </div>
                        <p class="mt-1 max-w-2xl text-sm text-ink/60">
                            Crea reuniones de Google Meet desde un chat: eliges la fecha y la hora, se agenda en tu calendario
                            y con un botón le envías el enlace al cliente por WhatsApp.
                        </p>
                        <p v-if="google.conectado" class="mt-2 text-sm text-ink/80">
                            Cuenta: <b class="font-medium">{{ google.email || 'Cuenta de Google' }}</b>
                            <span class="text-ink/50"> · las reuniones se crean en su calendario principal.</span>
                        </p>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <template v-if="google.configurado">
                            <a
                                :href="route('integraciones.google.conectar')"
                                class="flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold"
                                :class="google.conectado ? 'text-ink/70 hover:bg-surface' : 'bg-vino text-vino-fg hover:bg-vino-hover'"
                            >
                                <Link2 class="size-4" /> {{ google.conectado ? 'Cambiar cuenta' : 'Conectar con Google' }}
                            </a>
                            <button
                                v-if="google.conectado"
                                type="button"
                                class="flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10"
                                @click="confirmando = true"
                            ><Unplug class="size-4" /> Desconectar</button>
                        </template>
                    </div>
                </div>

                <div v-if="!google.configurado" class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                    <p class="font-semibold">Falta configurar Google en el servidor</p>
                    <ol class="mt-1 list-decimal space-y-0.5 pl-5">
                        <li>En Google Cloud Console habilita la <b>Google Calendar API</b>.</li>
                        <li>Crea un cliente OAuth de tipo «Aplicación web» con esta URI de redirección:
                            <code class="break-all rounded bg-white/60 px-1 dark:bg-black/20">{{ google.redirectUri }}</code></li>
                        <li>Pon <code>GOOGLE_CLIENT_ID</code> y <code>GOOGLE_CLIENT_SECRET</code> en el <code>.env</code>.</li>
                    </ol>
                </div>
            </section>

            <!-- Reuniones -->
            <section class="rounded-2xl border border-border bg-card shadow-sm">
                <div class="flex items-center gap-2 border-b border-border px-6 py-4">
                    <CalendarClock class="size-5 text-vino" />
                    <h3 class="font-medium text-ink">Reuniones creadas</h3>
                </div>
                <p v-if="!reuniones.length" class="px-6 py-8 text-center text-sm text-ink/50">
                    Aún no hay reuniones. Créalas desde un chat con el botón <b class="font-medium">Reunión</b>.
                </p>
                <ul v-else class="divide-y divide-border">
                    <li v-for="r in reuniones" :key="r.id" class="flex flex-wrap items-center gap-3 px-6 py-3" :class="{ 'opacity-60': pasada(r) }">
                        <Video class="size-4 shrink-0 text-ink/50" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm text-ink">{{ r.titulo }}</p>
                            <p class="text-xs capitalize text-ink/55">
                                {{ fecha(r.inicio) }}<span v-if="r.creadaPor" class="normal-case"> · {{ r.creadaPor }}</span>
                            </p>
                        </div>
                        <span v-if="r.enviado" class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">Enlace enviado</span>
                        <button
                            v-if="r.futura && google.conectado"
                            type="button"
                            class="text-sm font-semibold text-ink/60 hover:text-vino hover:underline"
                            @click="cambiando = r"
                        >Cambiar fecha</button>
                        <a v-if="r.enlace" :href="r.enlace" target="_blank" rel="noopener" class="flex items-center gap-1 text-sm font-semibold text-vino hover:underline">
                            Meet <ExternalLink class="size-3.5" />
                        </a>
                        <a v-if="r.enlaceCalendario" :href="r.enlaceCalendario" target="_blank" rel="noopener" class="flex items-center gap-1 text-sm text-ink/60 hover:text-vino">
                            Calendario <ExternalLink class="size-3.5" />
                        </a>
                    </li>
                </ul>
            </section>
        </div>

        <CambiarReunion :reunion="cambiando" @cerrar="cambiando = null" @listo="alCambiar" />

        <Modal :show="confirmando" max-width="md" @close="confirmando = false">
            <div class="space-y-4 p-6">
                <h3 class="text-lg font-medium text-ink">¿Desconectar Google?</h3>
                <p class="text-sm text-ink/60">Ya no se podrán crear reuniones desde el chat. Las reuniones ya agendadas siguen en el calendario.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-full px-4 py-2 text-sm font-semibold text-ink/70 hover:bg-surface" @click="confirmando = false">Cancelar</button>
                    <button type="button" class="rounded-full bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700" @click="desconectar">Desconectar</button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
