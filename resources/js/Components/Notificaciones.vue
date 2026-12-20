<script setup>
// Campanita: notificaciones del CRM (casos nuevos, para ti, sugerencias de derivación, asignaciones y pendientes)
// y el interruptor de notificaciones push de este dispositivo (celular o computadora).
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowRight, Bell, BellOff, BellRing, Bot, CheckCheck, Clock, Inbox, Loader2, MessageCircle, Share, Sparkles, Tag, UserCheck, UserPlus,
} from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { hace } from '@/Pages/Crm/util';
import { marcarLeida, marcarTodas, soltarNotificaciones, usarNotificaciones } from '@/lib/notificaciones';
import * as push from '@/lib/push';

const props = defineProps({
    // Dónde se abre la lista: a la derecha del menú lateral o debajo de la barra del celular.
    lado: { type: String, default: 'right' },
    compacta: { type: Boolean, default: false },
});

const estado = usarNotificaciones();
onBeforeUnmount(soltarNotificaciones);

const ICONOS = {
    caso_nuevo: Inbox, para_ti: UserCheck, derivar: Sparkles, derivado: ArrowRight, clasificado: Tag,
    asignacion: UserPlus, chat: MessageCircle, pendiente: Clock, prueba: BellRing, agente: Bot,
};
const URGENTES = ['caso_nuevo', 'para_ti', 'derivar', 'pendiente', 'asignacion', 'chat'];

const abrir = (n) => {
    marcarLeida(n);
    if (n.url) router.visit(n.url);
};

// ── Push en este dispositivo ──
const clave = computed(() => usePage().props.push?.clave);
const pushEstado = ref(null);
const pushError = ref('');
const pushOcupado = ref(false);
const probado = ref(false);

const leerPush = async () => {
    pushEstado.value = await push.estado().catch(() => 'no-soportado');
};

onMounted(async () => {
    await leerPush();
    // Si ya estaba activo (p. ej. otra persona usó este navegador antes), se asocia a quien está conectado.
    if (pushEstado.value === 'activo') push.sincronizar();
    // El aviso de bienvenida (AvisoNotificaciones) también puede activarlas.
    window.addEventListener('hilead:push', leerPush);
});
onBeforeUnmount(() => window.removeEventListener('hilead:push', leerPush));

const cambiarPush = async () => {
    pushError.value = '';
    pushOcupado.value = true;
    try {
        pushEstado.value = pushEstado.value === 'activo' ? await push.desactivar() : await push.activar(clave.value);
    } catch (e) {
        pushError.value = e.message || 'No se pudieron activar las notificaciones.';
        pushEstado.value = await push.estado().catch(() => 'no-soportado');
    } finally {
        pushOcupado.value = false;
    }
};

const probar = async () => {
    pushError.value = '';
    try {
        await axios.post(route('notificaciones.push.prueba'), {}, { silent: true });
        probado.value = true;
        setTimeout(() => { probado.value = false; }, 4000);
    } catch (e) {
        pushError.value = e.response?.data?.message || 'No se pudo enviar la prueba.';
    }
};
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger
            class="relative inline-flex size-9 shrink-0 items-center justify-center rounded-full text-ink/60 outline-none transition hover:bg-surface hover:text-ink focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:bg-surface data-[state=open]:text-ink"
            :aria-label="estado.noLeidas ? `Notificaciones: ${estado.noLeidas} sin leer` : 'Notificaciones'"
            title="Notificaciones"
        >
            <Bell class="size-[18px]" />
            <span
                v-if="estado.noLeidas"
                class="absolute -right-0.5 -top-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-vino px-1 text-[10px] font-medium tabular-nums text-vino-fg ring-2 ring-sidebar"
            >{{ estado.noLeidas > 99 ? '99+' : estado.noLeidas }}</span>
        </DropdownMenuTrigger>

        <DropdownMenuContent
            :side="lado"
            align="end"
            :side-offset="12"
            class="flex max-h-[min(36rem,80vh)] w-[min(24rem,calc(100vw-1.5rem))] flex-col overflow-hidden rounded-2xl border-border bg-popover p-0 text-ink shadow-soft"
        >
            <div class="flex items-center justify-between gap-2 border-b border-border px-4 py-3">
                <p class="text-sm font-medium text-ink">Notificaciones</p>
                <button
                    v-if="estado.noLeidas"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs text-ink/55 transition hover:bg-surface hover:text-ink"
                    @click="marcarTodas"
                ><CheckCheck class="size-3.5" /> Marcar todas</button>
            </div>

            <!-- Push en este dispositivo -->
            <div v-if="pushEstado && pushEstado !== 'no-soportado'" class="border-b border-border bg-surface/60 px-4 py-3 text-xs">
                <template v-if="pushEstado === 'ios-instalar'">
                    <p class="font-medium text-ink">Recibe los avisos en tu iPhone</p>
                    <p class="mt-1 leading-relaxed text-ink/60">
                        En Safari toca <Share class="inline size-3.5 -translate-y-px" /> <span class="font-medium text-ink">Compartir</span> →
                        <span class="font-medium text-ink">Agregar a inicio</span>. Abre Hilead desde ese ícono y activa aquí las notificaciones (iOS 16.4 o superior).
                    </p>
                </template>
                <template v-else-if="pushEstado === 'bloqueado'">
                    <p class="flex items-center gap-1.5 font-medium text-ink"><BellOff class="size-3.5" /> Notificaciones bloqueadas</p>
                    <p class="mt-1 text-ink/60">Las negaste en este navegador. Actívalas desde el candado de la barra de direcciones (o los ajustes del celular) y vuelve a abrir esto.</p>
                </template>
                <div v-else class="flex items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-ink">{{ pushEstado === 'activo' ? 'Avisos activos en este dispositivo' : 'Avisos en este dispositivo' }}</p>
                        <p class="mt-0.5 text-ink/55">
                            {{ pushEstado === 'activo' ? 'Te llegan aunque Hilead esté cerrado.' : 'Casos nuevos y pendientes, aunque Hilead esté cerrado.' }}
                            <button v-if="pushEstado === 'activo'" type="button" class="font-medium text-vino hover:underline" @click="probar">{{ probado ? 'Enviada ✓' : 'Probar' }}</button>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition disabled:opacity-60"
                        :class="pushEstado === 'activo' ? 'border border-border text-ink/70 hover:bg-card' : 'bg-vino text-vino-fg hover:opacity-90'"
                        :disabled="pushOcupado || (!clave && pushEstado !== 'activo')"
                        @click="cambiarPush"
                    >
                        <Loader2 v-if="pushOcupado" class="size-3.5 animate-spin" />
                        {{ pushEstado === 'activo' ? 'Desactivar' : 'Activar' }}
                    </button>
                </div>
                <p v-if="!clave && pushEstado === 'inactivo'" class="mt-1.5 text-amber-700 dark:text-amber-300">Falta configurar las claves VAPID en el servidor.</p>
                <p v-if="pushError" class="mt-1.5 text-red-600 dark:text-red-400">{{ pushError }}</p>
            </div>

            <!-- Lista -->
            <div class="min-h-0 flex-1 overflow-y-auto">
                <p v-if="!estado.lista.length" class="px-4 py-10 text-center text-sm text-ink/45">Aún no tienes notificaciones.</p>
                <button
                    v-for="n in estado.lista"
                    :key="n.id"
                    type="button"
                    class="flex w-full items-start gap-3 border-b border-border/60 px-4 py-3 text-left transition last:border-0 hover:bg-surface"
                    @click="abrir(n)"
                >
                    <span
                        class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full"
                        :class="!n.leida && URGENTES.includes(n.tipo) ? 'bg-vino text-vino-fg' : 'bg-surface text-ink/50'"
                    >
                        <component :is="ICONOS[n.tipo] || Bell" class="size-4" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-start gap-2">
                            <span class="min-w-0 flex-1 text-sm" :class="n.leida ? 'text-ink/70' : 'font-medium text-ink'">{{ n.titulo }}</span>
                            <span class="shrink-0 text-[11px] tabular-nums text-ink/40">{{ hace(n.creada) }}</span>
                        </span>
                        <span v-if="n.texto" class="mt-0.5 line-clamp-2 block text-xs text-ink/55">{{ n.texto }}</span>
                    </span>
                    <span v-if="!n.leida" class="mt-2 size-2 shrink-0 rounded-full bg-vino" aria-label="Sin leer"></span>
                </button>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
