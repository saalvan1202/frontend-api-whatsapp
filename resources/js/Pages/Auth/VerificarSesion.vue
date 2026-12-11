<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MailCheck } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

const props = defineProps({
    email: { type: String, required: true },
    status: { type: String, default: null },
    errorEnvio: { type: String, default: null },
    // Super admin sin correo: primero escribe el correo donde recibirá el código.
    necesitaCorreo: { type: Boolean, default: false },
    puedeRegistrarCorreo: { type: Boolean, default: false },
});

const formCorreo = useForm({ email: props.email || "" });
const registrarCorreo = () => formCorreo.post(route("verificacion.correo"), { preserveScroll: true });

// Seis casillas: se puede escribir o pegar el código completo.
const digitos = ref(['', '', '', '', '', '']);
const casillas = ref([]);

const form = useForm({ codigo: '', recordar: true });
const reenvio = useForm({});

const completo = computed(() => digitos.value.every((d) => d !== ''));

const correoOculto = computed(() => {
    if (!props.email.includes('@')) return props.email;
    const [usuario, dominio] = props.email.split('@');
    return `${usuario.slice(0, 2)}${'•'.repeat(Math.max(usuario.length - 2, 1))}@${dominio}`;
});

const alEscribir = (i, e) => {
    const valor = e.target.value.replace(/\D/g, '');
    if (valor.length > 1) {
        pegar(valor);
        return;
    }
    digitos.value[i] = valor;
    if (valor && i < 5) casillas.value[i + 1]?.focus();
    if (completo.value) enviar();
};

const alBorrar = (i, e) => {
    if (e.key === 'Backspace' && !digitos.value[i] && i > 0) casillas.value[i - 1]?.focus();
};

const pegar = (texto) => {
    const nums = texto.replace(/\D/g, '').slice(0, 6).split('');
    nums.forEach((n, i) => { digitos.value[i] = n; });
    casillas.value[Math.min(nums.length, 5)]?.focus();
    if (completo.value) enviar();
};

const enviar = () => {
    if (form.processing) return;
    form.codigo = digitos.value.join('');
    form.post(route('verificacion.verificar'), {
        onError: () => {
            digitos.value = ['', '', '', '', '', ''];
            nextTick(() => casillas.value[0]?.focus());
        },
    });
};

const reenviar = () => reenvio.post(route('verificacion.reenviar'), { preserveScroll: true });

onMounted(() => { if (!props.necesitaCorreo) casillas.value[0]?.focus(); });
</script>

<template>
    <GuestLayout>
        <Head title="Verifica tu sesión" />

        <!-- Super admin sin correo: lo registra para recibir el código -->
        <template v-if="necesitaCorreo">
            <div class="text-center">
                <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-vino-subtle text-vino">
                    <MailCheck class="size-7" />
                </div>
                <h1 class="font-display text-xl text-ink font-medium">Registra tu correo</h1>
                <p class="mt-2 text-sm text-ink/70">Es tu primer ingreso. Te enviaremos ahí un código para validar la sesión; desde ahora será tu correo de acceso.</p>
            </div>
            <div v-if="errorEnvio" class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-center text-sm text-red-700">{{ errorEnvio }}</div>
            <form v-if="puedeRegistrarCorreo" class="mt-6 space-y-4" @submit.prevent="registrarCorreo">
                <input
                    v-model="formCorreo.email"
                    type="email"
                    required
                    autofocus
                    placeholder="tu-correo@empresa.com"
                    class="block w-full rounded-xl border-border bg-surface text-ink focus:border-vino focus:ring-vino/30"
                />
                <InputError :message="formCorreo.errors.email" />
                <PrimaryButton class="w-full justify-center" :disabled="formCorreo.processing">
                    {{ formCorreo.processing ? 'Enviando…' : 'Enviarme el código' }}
                </PrimaryButton>
            </form>
            <div class="mt-6 text-right text-sm">
                <Link :href="route('logout')" method="post" as="button" class="text-ink/60 hover:text-ink">Cerrar sesión</Link>
            </div>
        </template>

        <template v-else>
        <div class="text-center">
            <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-vino-subtle text-vino">
                <MailCheck class="size-7" />
            </div>
            <h1 class="font-display text-xl text-ink font-medium">Verifica que eres tú</h1>
            <p class="mt-2 text-sm text-ink/70">
                Te enviamos un código de 6 dígitos a <strong class="text-ink">{{ correoOculto }}</strong>.
            </p>
        </div>

        <div v-if="status" class="mt-4 rounded-xl bg-emerald-50 px-3 py-2 text-center text-sm text-emerald-700">{{ status }}</div>
        <div v-if="errorEnvio" class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-center text-sm text-red-700">{{ errorEnvio }}</div>

        <form class="mt-6" @submit.prevent="enviar">
            <div class="flex justify-center gap-2" @paste.prevent="pegar($event.clipboardData.getData('text'))">
                <input
                    v-for="(d, i) in digitos"
                    :key="i"
                    :ref="(el) => (casillas[i] = el)"
                    :value="d"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    class="size-12 rounded-xl border-border bg-surface text-center text-xl font-bold text-ink focus:border-vino focus:ring-vino/30"
                    :aria-label="`Dígito ${i + 1}`"
                    @input="alEscribir(i, $event)"
                    @keydown="alBorrar(i, $event)"
                />
            </div>
            <InputError class="mt-3 text-center" :message="form.errors.codigo" />

            <label class="mt-5 flex items-center justify-center gap-2 text-sm text-ink/70">
                <input v-model="form.recordar" type="checkbox" class="rounded border-border text-vino focus:ring-vino/30" />
                Confiar en este navegador por 30 días
            </label>

            <PrimaryButton class="mt-5 w-full justify-center" :disabled="!completo || form.processing">
                {{ form.processing ? 'Verificando…' : 'Verificar' }}
            </PrimaryButton>
        </form>

        <div class="mt-6 flex items-center justify-between text-sm">
            <button type="button" class="font-semibold text-vino hover:underline disabled:opacity-50" :disabled="reenvio.processing" @click="reenviar">
                Reenviar código
            </button>
            <Link :href="route('logout')" method="post" as="button" class="text-ink/60 hover:text-ink">Cerrar sesión</Link>
        </div>
        </template>
    </GuestLayout>
</template>
