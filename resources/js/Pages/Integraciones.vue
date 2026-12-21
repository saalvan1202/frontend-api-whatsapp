<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { AlertTriangle, CalendarClock, CheckCircle2, ExternalLink, Link2, Plus, Unplug, Video } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import Cabecera from '@/Components/Cabecera.vue';
import Modal from '@/Components/Modal.vue';
import CambiarReunion from '@/Components/CambiarReunion.vue';

const props = defineProps({
    google: { type: Object, default: () => ({}) },
    instagram: { type: Object, default: () => ({ cuentas: [] }) },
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

// Instagram: quitar una cuenta conectada.
const quitandoIg = ref(null);
const desconectarIg = () => {
    router.delete(route('integraciones.instagram.desconectar', quitandoIg.value.instancia), {
        preserveScroll: true,
        onFinish: () => (quitandoIg.value = null),
    });
};
const dia = (iso) => (iso ? new Date(iso).toLocaleDateString('es-PE', { day: 'numeric', month: 'short', year: 'numeric' }) : '');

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

            <!-- Instagram -->
            <section class="rounded-2xl border border-border bg-card p-6 shadow-sm">
                <div class="flex flex-wrap items-start gap-4">
                    <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-surface ring-1 ring-border">
                        <!-- "IG" neutra (sin logos de marca) -->
                        <span class="text-base font-medium text-ink">IG</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-lg font-medium text-ink">Instagram · Mensajes directos</h3>
                            <span v-if="instagram.cuentas.length" class="flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <CheckCircle2 class="size-3.5" /> {{ instagram.cuentas.length }} {{ instagram.cuentas.length === 1 ? 'cuenta' : 'cuentas' }}
                            </span>
                            <span v-else class="rounded-full bg-surface px-2.5 py-0.5 text-xs font-semibold text-ink/60">Sin conectar</span>
                        </div>
                        <p class="mt-1 max-w-2xl text-sm text-ink/60">
                            Los mensajes directos de tu cuenta llegan al Chat junto a WhatsApp: puedes responderlos, derivarlos,
                            llevarlos al Pipeline y activar un agente de IA. La cuenta debe ser profesional (Empresa o Creador).
                        </p>
                        <p class="mt-1 max-w-2xl text-xs text-ink/50">
                            Instagram solo permite escribirle a un cliente hasta 24 horas después de su último mensaje.
                        </p>
                    </div>

                    <a
                        v-if="instagram.configurado"
                        :href="route('integraciones.instagram.conectar')"
                        class="flex shrink-0 items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold"
                        :class="instagram.cuentas.length ? 'text-ink/70 hover:bg-surface' : 'bg-vino text-vino-fg hover:bg-vino-hover'"
                    >
                        <component :is="instagram.cuentas.length ? Plus : Link2" class="size-4" /> {{ instagram.cuentas.length ? 'Conectar otra' : 'Conectar Instagram' }}
                    </a>
                </div>

                <ul v-if="instagram.cuentas.length" class="mt-5 divide-y divide-border rounded-xl border border-border">
                    <li v-for="c in instagram.cuentas" :key="c.instancia" class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <img v-if="c.foto" :src="c.foto" alt="" class="size-9 rounded-full object-cover" referrerpolicy="no-referrer" />
                        <span v-else class="flex size-9 items-center justify-center rounded-full bg-surface text-xs text-ink/60">IG</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink">@{{ c.usuario }}</p>
                            <p class="text-xs text-ink/55">
                                <template v-if="c.conectada">Conectada{{ c.venceEn ? ` · permiso hasta el ${dia(c.venceEn)}` : '' }}</template>
                                <span v-else class="flex items-center gap-1 text-amber-700 dark:text-amber-300"><AlertTriangle class="size-3.5" /> El permiso venció: vuelve a conectarla.</span>
                            </p>
                        </div>
                        <a v-if="!c.conectada && instagram.configurado" :href="route('integraciones.instagram.conectar')" class="text-sm font-semibold text-vino hover:underline">Reconectar</a>
                        <button
                            type="button"
                            class="flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10"
                            @click="quitandoIg = c"
                        ><Unplug class="size-4" /> Desconectar</button>
                    </li>
                </ul>

                <div v-if="!instagram.configurado" class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                    <p class="font-semibold">Falta configurar Instagram en el servidor</p>
                    <ol class="mt-1 list-decimal space-y-0.5 pl-5">
                        <li>En Meta for Developers agrega a tu app el caso de uso de <b>Instagram</b> y crea la configuración en <b>API setup with Unified login</b>.</li>
                        <li>Agrega esta URI de redirección:
                            <code class="break-all rounded bg-white/60 px-1 dark:bg-black/20">{{ instagram.redirectUri }}</code></li>
                        <li>Pon <code>INSTAGRAM_APP_ID</code> e <code>INSTAGRAM_APP_SECRET</code> (los de Configuración de la app → Básica), <code>INSTAGRAM_CONFIG_ID</code> e <code>INSTAGRAM_WEBHOOK_VERIFY_TOKEN</code> en el <code>.env</code>.</li>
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
        <Modal :show="!!quitandoIg" max-width="md" @close="quitandoIg = null">
            <div class="space-y-4 p-6">
                <h3 class="text-lg font-medium text-ink">¿Desconectar @{{ quitandoIg?.usuario }}?</h3>
                <p class="text-sm text-ink/60">Dejarán de llegar sus mensajes directos y se borrarán las conversaciones guardadas en Hilead. Los casos del Pipeline se mantienen.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-full px-4 py-2 text-sm font-semibold text-ink/70 hover:bg-surface" @click="quitandoIg = null">Cancelar</button>
                    <button type="button" class="rounded-full bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700" @click="desconectarIg">Desconectar</button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
