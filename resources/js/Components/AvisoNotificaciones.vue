<script setup>
// Aviso al entrar: invita a activar las notificaciones push en este dispositivo (celular o computadora).
// El navegador solo deja pedir el permiso tras un toque (en iPhone es obligatorio), por eso no se pide solo.
// En un iPhone sin Hilead en la pantalla de inicio explica cómo instalarla (sin eso iOS no da push).
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { BellRing, Loader2, Share, X } from 'lucide-vue-next';
import * as push from '@/lib/push';

const CLAVE = 'hilead:aviso-push';
const DIAS_ESPERA = 3;

const clave = computed(() => usePage().props.push?.clave);
const tipo = ref(null); // 'activar' | 'instalar' | null
const ocupado = ref(false);
const error = ref('');
const listo = ref(false);

const pospuesto = () => {
    const hasta = Number(localStorage.getItem(CLAVE) || 0);
    return hasta > Date.now();
};

onMounted(() => {
    // Se espera un momento para no tapar la página mientras carga.
    setTimeout(async () => {
        // Una vez por sesión del navegador (el diseño se monta de nuevo en cada página).
        if (pospuesto() || sessionStorage.getItem(CLAVE)) return;
        const estado = await push.estado().catch(() => 'no-soportado');
        if (estado === 'inactivo' && clave.value) tipo.value = 'activar';
        else if (estado === 'ios-instalar') tipo.value = 'instalar';
        if (tipo.value) sessionStorage.setItem(CLAVE, '1');
    }, 1500);
});

const ahoraNo = () => {
    localStorage.setItem(CLAVE, String(Date.now() + DIAS_ESPERA * 86400000));
    tipo.value = null;
};

const activar = async () => {
    error.value = '';
    ocupado.value = true;
    try {
        await push.activar(clave.value);
        listo.value = true;
        window.dispatchEvent(new CustomEvent('hilead:push'));
        setTimeout(() => { tipo.value = null; }, 2500);
    } catch (e) {
        error.value = e.message || 'No se pudieron activar las notificaciones.';
        // Si las negó en el navegador ya no se puede volver a preguntar: se pospone el aviso.
        if (typeof Notification !== 'undefined' && Notification.permission === 'denied') {
            localStorage.setItem(CLAVE, String(Date.now() + 30 * 86400000));
        }
    } finally {
        ocupado.value = false;
    }
};
</script>

<template>
    <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="translate-y-4 opacity-0"
        leave-active-class="transition duration-200 ease-in"
        leave-to-class="translate-y-4 opacity-0"
    >
        <div
            v-if="tipo"
            role="dialog"
            aria-label="Notificaciones"
            class="fixed inset-x-3 bottom-3 z-50 rounded-2xl border border-border bg-popover p-4 text-ink shadow-soft sm:inset-x-auto sm:right-5 sm:bottom-5 sm:w-[22rem]"
            style="padding-bottom: max(1rem, env(safe-area-inset-bottom))"
        >
            <button
                type="button"
                class="absolute right-2.5 top-2.5 inline-flex size-7 items-center justify-center rounded-full text-ink/45 transition hover:bg-surface hover:text-ink"
                aria-label="Cerrar"
                @click="ahoraNo"
            ><X class="size-4" /></button>

            <div class="flex gap-3 pr-6">
                <span class="mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-crema text-vino">
                    <BellRing class="size-[18px]" />
                </span>

                <div v-if="tipo === 'activar'" class="min-w-0">
                    <p class="text-sm font-medium">{{ listo ? 'Notificaciones activadas' : 'Activa las notificaciones' }}</p>
                    <p class="mt-1 text-xs leading-relaxed text-ink/60">
                        {{ listo
                            ? 'Te avisaremos aquí de los casos nuevos, los que te asignen y los que esperan respuesta.'
                            : 'Recibe un aviso cuando entre un caso nuevo, te asignen uno o un cliente espere respuesta, aunque Hilead esté cerrado.' }}
                    </p>
                    <p v-if="error" class="mt-2 text-xs text-red-600 dark:text-red-400">{{ error }}</p>
                    <div v-if="!listo" class="mt-3 flex items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full bg-vino px-4 py-1.5 text-xs font-medium text-vino-fg transition hover:opacity-90 disabled:opacity-60"
                            :disabled="ocupado"
                            @click="activar"
                        >
                            <Loader2 v-if="ocupado" class="size-3.5 animate-spin" />
                            Activar
                        </button>
                        <button type="button" class="rounded-full px-3 py-1.5 text-xs text-ink/60 transition hover:bg-surface hover:text-ink" @click="ahoraNo">
                            Ahora no
                        </button>
                    </div>
                </div>

                <div v-else class="min-w-0">
                    <p class="text-sm font-medium">Instala Hilead para recibir avisos</p>
                    <p class="mt-1 text-xs leading-relaxed text-ink/60">
                        En Safari toca <Share class="inline size-3.5 -translate-y-px" /> <span class="font-medium text-ink">Compartir</span> →
                        <span class="font-medium text-ink">Agregar a inicio</span>. Luego abre Hilead desde ese ícono y activa las notificaciones (iOS 16.4 o superior).
                    </p>
                    <button type="button" class="mt-3 rounded-full px-3 py-1.5 text-xs text-ink/60 transition hover:bg-surface hover:text-ink" @click="ahoraNo">
                        Entendido
                    </button>
                </div>
            </div>
        </div>
    </Transition>
</template>
