<script setup>
// Agendar una reunión de Google Meet para un caso: se abre al mover el caso a una etapa con "Agendar reunión"
// (⚡ de la columna), desde el aviso de la tarjeta o desde el detalle. Crea la reunión y, si se marca, envía el enlace.
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { CalendarPlus } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';
import { errorDe } from './util';

const props = defineProps({
    caso: { type: Object, default: null }, // null = cerrado
    etapa: { type: Object, default: null }, // {nombre, reunion, reunionDuracion}
    google: { type: Boolean, default: false },
});
const emit = defineEmits(['cerrar', 'listo']);

const dos = (n) => String(n).padStart(2, '0');
const fechaLocal = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;

const form = ref({});
const error = ref('');
const guardando = ref(false);
const omitiendo = ref(false);

const puedeEnviar = computed(() => !!(props.caso?.instancia && props.caso?.contacto?.jid));
const pendiente = computed(() => !!props.caso?.reunion?.pendiente);

watch(() => props.caso?.id, (id) => {
    if (!id) return;
    // Por defecto: mañana a las 10:00 (o la próxima hora en punto si es temprano hoy).
    const d = new Date();
    d.setDate(d.getDate() + 1);
    form.value = {
        fecha: fechaLocal(d),
        hora: '10:00',
        duracion: props.etapa?.reunionDuracion || 30,
        invitado: '',
        enviar: puedeEnviar.value,
    };
    error.value = '';
}, { immediate: true });

const crear = async () => {
    if (guardando.value) return;
    guardando.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route('crm.casos.reunion', props.caso.id), {
            ...form.value, invitado: form.value.invitado || null, enviar: form.value.enviar && puedeEnviar.value,
        }, { silent: true });
        emit('listo', data.caso, data.aviso || (form.value.enviar && puedeEnviar.value ? 'Reunión creada y enlace enviado por WhatsApp.' : 'Reunión creada en Google Calendar.'));
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        guardando.value = false;
    }
};

// "Omitir": la etapa pedía reunión pero no hace falta; deja de verse como pendiente.
const omitir = async () => {
    if (!pendiente.value) return emit('cerrar');
    omitiendo.value = true;
    try {
        const { data } = await axios.post(route('crm.casos.reunion.omitir', props.caso.id), {}, { silent: true });
        emit('listo', data.caso, null);
    } catch (e) {
        error.value = errorDe(e);
    } finally {
        omitiendo.value = false;
    }
};
</script>

<template>
    <Modal :show="!!caso" max-width="md" @close="emit('cerrar')">
        <form v-if="caso" class="space-y-4 p-6" @submit.prevent="crear">
            <div>
                <h3 class="flex items-center gap-2 text-lg font-medium text-ink"><CalendarPlus class="size-5 text-vino" /> Agendar reunión</h3>
                <p class="text-sm text-ink/60">
                    {{ caso.codigo }} · {{ caso.contacto?.etiqueta || caso.titulo }}<template v-if="etapa?.reunion && pendiente"> · la etapa «{{ etapa.nombre }}» pide agendar una reunión</template>
                </p>
            </div>

            <div v-if="!google" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                Para crear reuniones, el administrador debe conectar Google en <b class="font-medium">Integraciones</b>.
            </div>

            <template v-else>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="font-medium text-ink">Fecha</span>
                        <input v-model="form.fecha" type="date" required :min="fechaLocal(new Date())" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                    <label class="block text-sm">
                        <span class="font-medium text-ink">Hora</span>
                        <input v-model="form.hora" type="time" required class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                    </label>
                </div>
                <label class="block text-sm">
                    <span class="font-medium text-ink">Duración</span>
                    <select v-model.number="form.duracion" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30">
                        <option :value="15">15 minutos</option>
                        <option :value="30">30 minutos</option>
                        <option :value="45">45 minutos</option>
                        <option :value="60">1 hora</option>
                        <option :value="90">1 hora y media</option>
                        <option :value="120">2 horas</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-ink">Correo del cliente (opcional)</span>
                    <input v-model="form.invitado" type="email" maxlength="150" placeholder="Le llega la invitación de Google Calendar" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30" />
                </label>
                <label class="flex items-start gap-2 text-sm" :class="puedeEnviar ? 'cursor-pointer text-ink' : 'text-ink/40'">
                    <input v-model="form.enviar" type="checkbox" :disabled="!puedeEnviar" class="mt-0.5 rounded border-border text-vino focus:ring-vino/30" />
                    <span>
                        Enviar el enlace al cliente por WhatsApp
                        <span class="block text-xs text-ink/50">{{ puedeEnviar ? 'Con el mensaje configurado en la etapa (⚡).' : 'El caso no tiene un chat de WhatsApp.' }}</span>
                    </span>
                </label>
                <p class="text-xs text-ink/50">Hora de Lima (GMT-5). Se agenda en el Google Calendar conectado, con enlace de Meet.</p>
            </template>

            <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-200">{{ error }}</p>

            <div class="flex justify-end gap-2">
                <button type="button" class="rounded-full px-4 py-2 text-sm font-semibold text-ink/70 hover:bg-surface disabled:opacity-50" :disabled="omitiendo" @click="omitir">
                    {{ pendiente ? (omitiendo ? 'Omitiendo…' : 'Omitir') : 'Cancelar' }}
                </button>
                <button v-if="google" type="submit" class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-vino-fg hover:bg-vino-hover disabled:opacity-50" :disabled="guardando">
                    {{ guardando ? 'Creando…' : 'Crear reunión' }}
                </button>
            </div>
        </form>
    </Modal>
</template>
