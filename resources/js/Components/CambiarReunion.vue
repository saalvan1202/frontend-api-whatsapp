<script setup>
// Cambiar la fecha, hora y duración de una reunión de Google Meet ya creada (el enlace se mantiene).
// La usan el chat, el detalle del caso del CRM e Integraciones.
import { ref, watch } from 'vue';
import axios from 'axios';
import { CalendarClock } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    reunion: { type: Object, default: null }, // {id, titulo, inicio, duracion, puedeAvisar}; null = cerrado
});
const emit = defineEmits(['cerrar', 'listo']);

const ZONA = 'America/Lima';
// Igual que Reuniones::MENSAJE_CAMBIO; las variables se llenan en el servidor con la nueva fecha.
const MENSAJE = 'Hola {nombre}, cambiamos la fecha de nuestra reunión: ahora es el {fecha} a las {hora}. El enlace es el mismo:\n{enlace}';
// "2026-12-16 15:00:00" en hora de Lima (sv-SE da el formato ISO).
const partesLima = (iso) => new Date(iso).toLocaleString('sv-SE', { timeZone: ZONA, hour12: false }).split(' ');
const hoy = partesLima(new Date().toISOString())[0];

const form = ref({});
const error = ref('');
const guardando = ref(false);

watch(() => props.reunion?.id, () => {
    if (!props.reunion) return;
    const [fecha, hora] = partesLima(props.reunion.inicio);
    form.value = { fecha, hora: hora.slice(0, 5), duracion: props.reunion.duracion || 30, avisar: !!props.reunion.puedeAvisar, mensaje: MENSAJE };
    error.value = '';
}, { immediate: true });

const DURACIONES = [[15, '15 minutos'], [30, '30 minutos'], [45, '45 minutos'], [60, '1 hora'], [90, '1 hora y media'], [120, '2 horas']];

const guardar = async () => {
    if (guardando.value) return;
    guardando.value = true;
    error.value = '';
    try {
        const { data } = await axios.patch(route('reuniones.update', props.reunion.id), {
            ...form.value, avisar: form.value.avisar && !!props.reunion.puedeAvisar,
        }, { silent: true });
        emit('listo', data.reunion, data.nota, data.aviso || (form.value.avisar && props.reunion.puedeAvisar ? 'Fecha cambiada y cliente avisado por WhatsApp.' : 'Fecha de la reunión cambiada.'));
    } catch (e) {
        const errores = e.response?.data?.errors;
        error.value = errores ? Object.values(errores)[0][0] : (e.response?.data?.message || 'No se pudo cambiar la reunión.');
    } finally {
        guardando.value = false;
    }
};
</script>

<template>
    <Modal :show="!!reunion" max-width="md" @close="emit('cerrar')">
        <form v-if="reunion" class="space-y-4 p-6" @submit.prevent="guardar">
            <div>
                <h3 class="flex items-center gap-2 text-lg font-medium text-ink"><CalendarClock class="size-5 text-vino" /> Cambiar fecha</h3>
                <p class="text-sm text-ink/60">{{ reunion.titulo }} · el enlace de Meet sigue siendo el mismo.</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm">
                    <span class="font-medium text-ink">Fecha</span>
                    <input v-model="form.fecha" type="date" required :min="hoy" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-ink">Hora</span>
                    <input v-model="form.hora" type="time" required class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                </label>
            </div>
            <label class="block text-sm">
                <span class="font-medium text-ink">Duración</span>
                <select v-model.number="form.duracion" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30">
                    <option v-for="[v, t] in DURACIONES" :key="v" :value="v">{{ t }}</option>
                    <option v-if="!DURACIONES.some(([v]) => v === form.duracion)" :value="form.duracion">{{ form.duracion }} minutos</option>
                </select>
            </label>
            <label class="flex items-start gap-2 text-sm" :class="reunion.puedeAvisar ? 'cursor-pointer text-ink' : 'text-ink/40'">
                <input v-model="form.avisar" type="checkbox" :disabled="!reunion.puedeAvisar" class="mt-0.5 rounded border-border text-vino focus:ring-vino/30" />
                <span>
                    Avisar al cliente por WhatsApp
                    <span class="block text-xs text-ink/50">{{ reunion.puedeAvisar ? 'Le llega la nueva fecha con el mismo enlace. Los invitados por correo reciben el cambio de Google.' : 'La reunión no tiene un chat de WhatsApp.' }}</span>
                </span>
            </label>
            <label v-if="form.avisar && reunion.puedeAvisar" class="block text-sm">
                <span class="font-medium text-ink">Mensaje para el cliente</span>
                <textarea v-model="form.mensaje" rows="4" maxlength="1000" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                <span class="mt-1 block text-xs text-ink/50">{nombre}, {fecha}, {hora} y {enlace} se reemplazan al enviar.<template v-if="!form.mensaje?.includes('{enlace}')"> Sin {enlace} el cliente no recibe el enlace.</template></span>
            </label>
            <p class="text-xs text-ink/50">Hora de Lima (GMT-5).</p>
            <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-200">{{ error }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="rounded-full px-4 py-2 text-sm font-semibold text-ink/70 hover:bg-surface" @click="emit('cerrar')">Cancelar</button>
                <button type="submit" class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-vino-fg hover:bg-vino-hover disabled:opacity-50" :disabled="guardando">
                    {{ guardando ? 'Guardando…' : 'Guardar cambio' }}
                </button>
            </div>
        </form>
    </Modal>
</template>
