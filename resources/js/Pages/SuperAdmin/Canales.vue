<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle, CheckCircle2, Mail, Pencil, Plus, Power, Send, Server, Smartphone, Trash2, XCircle,
} from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import GraficoDiario from '@/Components/GraficoDiario.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Whatsapp from '@/Icons/Whatsapp.vue';

const props = defineProps({
    proveedores: { type: Object, default: () => ({}) },
    correo: { type: Object, default: () => ({}) },
    whatsapp: { type: Object, default: () => ({}) },
});

const nf = new Intl.NumberFormat('es-PE');
const fmt = (v) => (v === null || v === undefined ? '—' : nf.format(v));
const fechaHora = (f) => (f ? new Date(f).toLocaleString('es-PE', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—');

const tab = ref('correo');

const TIPOS = { otp: 'Código de acceso', invitacion: 'Invitación', restablecer: 'Restablecer contraseña', prueba: 'Prueba', otro: 'Otro' };
const ESTADOS_WA = {
    open: ['Conectado', 'bg-emerald-50 text-emerald-700'],
    connecting: ['Conectando', 'bg-amber-50 text-amber-700'],
    close: ['Desconectado', 'bg-surface text-ink/60'],
    missing: ['No existe en la API', 'bg-vino-subtle text-vino'],
    unknown: ['Sin datos', 'bg-surface text-ink/60'],
};

const activo = computed(() => props.correo.canales?.find((c) => c.activo));

// ── Formulario de canal ──
const modal = ref(false);
const editando = ref(null);
const form = useForm({
    nombre: '', proveedor: 'mailtrap', host: '', puerto: 587, usuario: '', password: '', cifrado: 'tls', remitente_correo: '', remitente_nombre: 'Prime Code',
});

const aplicarProveedor = (p) => {
    const base = props.proveedores[p];
    if (!base) return;
    form.proveedor = p;
    form.host = base.host;
    form.puerto = base.puerto;
    form.cifrado = base.cifrado;
    if (!editando.value) {
        form.usuario = base.usuario;
        form.nombre = form.nombre || base.nombre;
    }
};

const abrir = (c = null) => {
    editando.value = c;
    form.clearErrors();
    if (c) {
        Object.assign(form, {
            nombre: c.nombre, proveedor: c.proveedor, host: c.host, puerto: c.puerto, usuario: c.usuario || '', password: '',
            cifrado: c.cifrado || '', remitente_correo: c.remitente_correo, remitente_nombre: c.remitente_nombre || '',
        });
    } else {
        form.reset();
        aplicarProveedor('mailtrap');
    }
    modal.value = true;
};

const guardar = () => {
    const opciones = { preserveScroll: true, onSuccess: () => { modal.value = false; } };
    const datos = (d) => ({ ...d, cifrado: d.cifrado || null });
    editando.value
        ? form.transform(datos).patch(route('super.canales.update', editando.value.id), opciones)
        : form.transform(datos).post(route('super.canales.store'), opciones);
};

const activar = (id) => router.post(route('super.canales.activar'), { id }, { preserveScroll: true });

const eliminar = (c) => {
    if (confirm(`¿Eliminar el canal "${c.nombre}"?${c.activo ? ' Es el activo: los correos volverán a salir con la configuración del .env.' : ''}`)) {
        router.delete(route('super.canales.destroy', c.id), { preserveScroll: true });
    }
};

// ── Número del negocio ──
const TIPOS_WA = { confirmacion: 'Confirmación de cuenta', recordatorio: 'Recordatorio', otp: 'Código', prueba: 'Prueba' };
const formWa = useForm({ numero: '51', texto: '' });
const probarWhatsapp = () => formWa.post(route('super.canales.whatsapp.probar'), { preserveScroll: true, onSuccess: () => formWa.reset('texto') });

// ── Prueba ──
const prueba = ref(null);
const formPrueba = useForm({ destino: usePage().props.auth.user?.email?.endsWith('.local') ? '' : (usePage().props.auth.user?.email || '') });
const probar = () => formPrueba.post(route('super.canales.probar', prueba.value.id), {
    preserveScroll: true,
    onSuccess: () => { prueba.value = null; },
    // Si el envío falla, el error se muestra arriba en la página; un correo mal escrito queda en el modal.
    onError: (e) => { if (e.error) prueba.value = null; },
});
</script>

<template>
    <Head title="Canales" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Super admin" titulo="Canales de" acento="envío" descripcion="Desde dónde salen los correos y mensajes de WhatsApp del sistema.">
                <div class="flex rounded-full bg-card p-1 shadow-soft">
                    <button
                        v-for="t in [['correo', 'Correo', Mail], ['whatsapp', 'WhatsApp', Whatsapp]]"
                        :key="t[0]"
                        type="button"
                        class="flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium transition"
                        :class="tab === t[0] ? 'bg-vino text-vino-fg' : 'text-ink/60 hover:text-ink'"
                        @click="tab = t[0]"
                    ><component :is="t[2]" class="size-4" /> {{ t[1] }}</button>
                </div>
            </Cabecera>
        </template>

        <div class="space-y-6">
            <AvisoFlash />

            <!-- ═════ Correo ═════ -->
            <template v-if="tab === 'correo'">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">Canal activo</p>
                        <p class="mt-2 truncate font-display text-2xl font-bold text-ink">{{ activo?.nombre || 'Configuración del .env' }}</p>
                        <p class="mt-1 truncate text-xs text-ink/50">{{ activo ? activo.remitente_correo : `${correo.respaldo?.host || correo.respaldo?.mailer} · ${correo.respaldo?.remitente}` }}</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">Enviados (30 días)</p>
                        <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(correo.enviados) }}</p>
                        <p class="mt-1 flex flex-wrap gap-x-3 text-xs text-ink/50">
                            <span v-for="(n, t) in correo.porTipo" :key="t">{{ TIPOS[t] || t }}: <b class="tabular-nums text-ink/70">{{ n }}</b></span>
                        </p>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">Fallidos (30 días)</p>
                        <p class="mt-2 flex items-center gap-2 font-display text-3xl font-bold tabular-nums" :class="correo.fallidos ? 'text-red-600' : 'text-ink'">
                            <XCircle v-if="correo.fallidos" class="size-6" /> {{ fmt(correo.fallidos) }}
                        </p>
                        <p class="mt-1 text-xs text-ink/50">{{ correo.fallidos ? 'Revisa el registro de envíos más abajo.' : 'Todos los correos salieron bien.' }}</p>
                    </div>
                </div>

                <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <GraficoDiario titulo="Correos enviados por día" :serie="correo.serie" :series="[{ clave: 'enviados', nombre: 'Enviados' }]" :alto="180" />
                </div>

                <!-- Canales -->
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <div>
                            <p class="font-semibold text-ink">Cuentas de correo</p>
                            <p class="text-xs text-ink/50">Los códigos de acceso, invitaciones y recordatorios salen por el canal activo. Sin canal activo se usa el .env.</p>
                        </div>
                        <PrimaryButton @click="abrir()"><Plus class="mr-1.5 size-4" /> Agregar canal</PrimaryButton>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <!-- Respaldo .env -->
                        <div class="flex flex-col rounded-2xl border bg-card p-5 shadow-soft" :class="activo ? 'border-border' : 'border-vino/40 ring-1 ring-vino/20'">
                            <div class="flex items-start gap-3">
                                <Server class="size-5 text-ink/40" />
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-ink">Configuración del .env</p>
                                    <p class="truncate text-xs text-ink/50">{{ correo.respaldo?.mailer }} · {{ correo.respaldo?.host }} · {{ correo.respaldo?.remitente }}</p>
                                </div>
                                <span v-if="!activo" class="rounded-full bg-vino-subtle px-2 py-0.5 text-xs font-semibold text-vino">En uso</span>
                            </div>
                            <p class="mt-3 flex-1 text-xs text-ink/50">Respaldo: se usa cuando no hay ningún canal activo. Se cambia en las variables del servidor.</p>
                            <div class="mt-3 flex justify-end border-t border-border pt-3">
                                <button v-if="activo" type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-ink/70 hover:bg-surface" @click="activar(null)">
                                    <Power class="size-4" /> Usar este
                                </button>
                            </div>
                        </div>

                        <div
                            v-for="c in correo.canales"
                            :key="c.id"
                            class="flex flex-col rounded-2xl border bg-card p-5 shadow-soft"
                            :class="c.activo ? 'border-vino/40 ring-1 ring-vino/20' : 'border-border'"
                        >
                            <div class="flex items-start gap-3">
                                <Mail class="size-5 text-ink/40" />
                                <div class="min-w-0 flex-1">
                                    <p class="flex items-center gap-2 font-semibold text-ink">
                                        {{ c.nombre }}
                                        <span class="rounded-full bg-surface px-2 py-0.5 text-[10px] font-semibold uppercase text-ink/60">{{ proveedores[c.proveedor]?.nombre || c.proveedor }}</span>
                                    </p>
                                    <p class="truncate text-xs text-ink/50">{{ c.host }}:{{ c.puerto }} · {{ c.usuario || 'sin usuario' }}</p>
                                    <p class="truncate text-xs text-ink/50">De: {{ c.remitente_nombre ? `${c.remitente_nombre} <${c.remitente_correo}>` : c.remitente_correo }}</p>
                                </div>
                                <span v-if="c.activo" class="rounded-full bg-vino-subtle px-2 py-0.5 text-xs font-semibold text-vino">En uso</span>
                            </div>

                            <div class="mt-3 flex flex-1 flex-wrap items-start gap-2 text-xs">
                                <span class="rounded-full bg-surface px-2 py-0.5 text-ink/70"><b class="tabular-nums text-ink">{{ fmt(c.enviados) }}</b> enviados</span>
                                <span class="rounded-full bg-surface px-2 py-0.5" :class="c.fallidos ? 'text-red-600' : 'text-ink/70'"><b class="tabular-nums">{{ fmt(c.fallidos) }}</b> fallidos</span>
                                <span v-if="c.pruebaOk === true" class="flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700">
                                    <CheckCircle2 class="size-3.5" /> Prueba correcta · {{ fechaHora(c.probadoEn) }}
                                </span>
                                <span v-else-if="c.pruebaOk === false" class="flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 font-semibold text-red-700" :title="c.pruebaError">
                                    <XCircle class="size-3.5" /> Prueba fallida · {{ fechaHora(c.probadoEn) }}
                                </span>
                                <span v-else class="flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 font-semibold text-amber-700">
                                    <AlertTriangle class="size-3.5" /> Sin probar
                                </span>
                            </div>
                            <p v-if="c.pruebaOk === false && c.pruebaError" class="mt-2 line-clamp-2 text-xs text-red-600">{{ c.pruebaError }}</p>

                            <div class="mt-3 flex flex-wrap justify-end gap-1 border-t border-border pt-3">
                                <button type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-ink/70 hover:bg-surface" @click="prueba = c">
                                    <Send class="size-4" /> Probar
                                </button>
                                <button v-if="!c.activo" type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-vino hover:bg-vino-subtle" @click="activar(c.id)">
                                    <Power class="size-4" /> Activar
                                </button>
                                <button type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-ink/70 hover:bg-surface" @click="abrir(c)">
                                    <Pencil class="size-4" /> Editar
                                </button>
                                <button type="button" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-ink/70 hover:bg-red-50 hover:text-red-600" @click="eliminar(c)">
                                    <Trash2 class="size-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Registro -->
                <div class="overflow-hidden rounded-2xl border border-border bg-card shadow-soft">
                    <p class="border-b border-border p-4 font-semibold text-ink">Últimos 50 correos</p>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-sm">
                            <thead class="bg-surface text-xs text-ink/60">
                                <tr>
                                    <th class="px-4 py-2 text-left font-semibold">Fecha</th>
                                    <th class="px-3 py-2 text-left font-semibold">Tipo</th>
                                    <th class="px-3 py-2 text-left font-semibold">Para</th>
                                    <th class="px-3 py-2 text-left font-semibold">Canal</th>
                                    <th class="px-4 py-2 text-left font-semibold">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in correo.recientes" :key="r.id" class="border-t border-border">
                                    <td class="whitespace-nowrap px-4 py-2 text-ink/70">{{ fechaHora(r.fecha) }}</td>
                                    <td class="px-3 py-2 text-ink">{{ TIPOS[r.tipo] || r.tipo }}</td>
                                    <td class="max-w-56 truncate px-3 py-2 text-ink/80" :title="r.asunto">{{ r.destinatario }}</td>
                                    <td class="px-3 py-2 text-ink/70">{{ r.canal }}</td>
                                    <td class="px-4 py-2">
                                        <span v-if="r.estado === 'enviado'" class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700"><CheckCircle2 class="size-3.5" /> Enviado</span>
                                        <span v-else class="inline-flex items-center gap-1 text-xs font-semibold text-red-600"><XCircle class="size-3.5" /> Fallido</span>
                                    </td>
                                </tr>
                                <tr v-if="!correo.recientes?.length">
                                    <td colspan="5" class="px-4 py-8 text-center text-sm text-ink/50">Aún no se ha enviado ningún correo.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- ═════ WhatsApp ═════ -->
            <template v-else>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">API de WhatsApp</p>
                        <p class="mt-2 flex items-center gap-2 text-lg font-bold" :class="whatsapp.apiOnline ? 'text-emerald-700' : 'text-red-600'">
                            <component :is="whatsapp.apiOnline ? CheckCircle2 : XCircle" class="size-5" />
                            {{ whatsapp.apiOnline ? 'En línea' : 'No responde' }}
                        </p>
                        <p class="mt-1 truncate text-xs text-ink/50">{{ whatsapp.url }}</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">Instancias</p>
                        <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(whatsapp.conectadas) }} / {{ fmt(whatsapp.instancias) }}</p>
                        <p class="mt-1 text-xs text-ink/50">conectadas en la API</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">Enviados (30 días)</p>
                        <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(whatsapp.enviados) }}</p>
                        <p class="mt-1 text-xs text-ink/50">{{ fmt(Math.round((whatsapp.enviados / 30) * 10) / 10) }} por día en promedio</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                        <p class="text-sm text-ink/60">Recibidos (30 días)</p>
                        <p class="mt-2 font-display text-3xl font-bold tabular-nums text-ink">{{ fmt(whatsapp.recibidos) }}</p>
                        <p class="mt-1 text-xs text-ink/50">mensajes de clientes</p>
                    </div>
                </div>

                <div class="rounded-2xl border border-border bg-card p-5 shadow-soft">
                    <GraficoDiario
                        titulo="Uso de la API por día (todas las cuentas)"
                        :serie="whatsapp.serie"
                        :series="[{ clave: 'enviados', nombre: 'Enviados' }, { clave: 'recibidos', nombre: 'Recibidos' }]"
                    />
                </div>

                <!-- Número del negocio -->
                <div class="rounded-2xl border border-vino/30 bg-card p-5 shadow-soft">
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        <div class="flex-1">
                            <p class="font-semibold text-ink">Número del negocio</p>
                            <p class="text-xs text-ink/50">Tu único número: con él la plataforma escribe a los clientes (confirmación de cuenta, recordatorios). Tu equipo lo atiende desde el chat.</p>
                        </div>
                        <Link v-if="!whatsapp.sistema?.length" :href="route('dispositivos')" class="flex items-center gap-1.5 rounded-full bg-vino px-3 py-2 text-sm font-semibold text-white hover:bg-vino-hover">
                            <Plus class="size-4" /> Conectar número
                        </Link>
                    </div>
                    <p v-if="!whatsapp.sistema?.length" class="rounded-xl border border-dashed border-amber-300 bg-amber-50 p-6 text-center text-sm text-amber-800">
                        Aún no conectas el número del negocio: los clientes no recibirán la confirmación de su cuenta.
                    </p>
                    <template v-else>
                        <div v-for="d in whatsapp.sistema" :key="d.instancia" class="flex items-center gap-3 rounded-xl border border-border px-3 py-2.5">
                            <Smartphone class="size-4 text-ink/40" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-ink">{{ d.nombre }}</p>
                                <p class="text-xs tabular-nums text-ink/50">{{ d.numero ? `+${d.numero}` : 'Sin número' }}</p>
                            </div>
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="(ESTADOS_WA[d.estado] || ESTADOS_WA.close)[1]">{{ (ESTADOS_WA[d.estado] || ESTADOS_WA.close)[0] }}</span>
                            <Link v-if="d.estado !== 'open'" :href="route('dispositivos.conectar', d.instancia)" class="text-xs font-semibold text-vino hover:underline">Conectar</Link>
                        </div>

                        <!-- Prueba -->
                        <form class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="probarWhatsapp">
                            <div class="w-48">
                                <InputLabel for="wa-num" value="Probar: enviar a" />
                                <TextInput id="wa-num" v-model="formWa.numero" type="tel" class="mt-1 block w-full" placeholder="51 999 999 999" required />
                            </div>
                            <div class="min-w-48 flex-1">
                                <InputLabel for="wa-txt" value="Mensaje (opcional)" />
                                <TextInput id="wa-txt" v-model="formWa.texto" class="mt-1 block w-full" placeholder="Mensaje de prueba del número del negocio" />
                            </div>
                            <PrimaryButton :disabled="formWa.processing"><Send class="mr-1.5 size-4" /> {{ formWa.processing ? 'Enviando…' : 'Enviar prueba' }}</PrimaryButton>
                        </form>
                    </template>
                </div>

                <!-- Avisos enviados por el sistema -->
                <div class="overflow-hidden rounded-2xl border border-border bg-card shadow-soft">
                    <p class="border-b border-border p-4 font-semibold text-ink">Últimos mensajes del sistema</p>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-sm">
                            <thead class="bg-surface text-xs text-ink/60">
                                <tr>
                                    <th class="px-4 py-2 text-left font-semibold">Fecha</th>
                                    <th class="px-3 py-2 text-left font-semibold">Tipo</th>
                                    <th class="px-3 py-2 text-left font-semibold">Para</th>
                                    <th class="px-4 py-2 text-left font-semibold">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="n in whatsapp.notificaciones" :key="n.id" class="border-t border-border">
                                    <td class="whitespace-nowrap px-4 py-2 text-ink/70">{{ fechaHora(n.fecha) }}</td>
                                    <td class="px-3 py-2 text-ink">{{ TIPOS_WA[n.tipo] || n.tipo }}</td>
                                    <td class="px-3 py-2 text-ink/80"><span class="tabular-nums">+{{ n.destinatario }}</span><span v-if="n.usuario" class="text-ink/50"> · {{ n.usuario }}</span></td>
                                    <td class="px-4 py-2">
                                        <span v-if="n.estado === 'enviado'" class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700"><CheckCircle2 class="size-3.5" /> Enviado</span>
                                        <span v-else class="inline-flex items-center gap-1 text-xs font-semibold text-red-600" :title="n.error"><XCircle class="size-3.5" /> Fallido</span>
                                    </td>
                                </tr>
                                <tr v-if="!whatsapp.notificaciones?.length">
                                    <td colspan="4" class="px-4 py-8 text-center text-sm text-ink/50">El sistema aún no ha enviado mensajes.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>

        <!-- Formulario de canal -->
        <Modal :show="modal" max-width="lg" @close="modal = false">
            <form class="space-y-4 p-6" @submit.prevent="guardar">
                <h3 class="text-lg text-ink font-medium">{{ editando ? 'Editar canal de correo' : 'Nuevo canal de correo' }}</h3>

                <div class="flex gap-2">
                    <button
                        v-for="(p, clave) in proveedores"
                        :key="clave"
                        type="button"
                        class="flex-1 rounded-xl border px-3 py-2 text-sm font-semibold transition"
                        :class="form.proveedor === clave ? 'border-vino bg-vino-subtle text-vino' : 'border-border text-ink/70 hover:bg-surface'"
                        @click="aplicarProveedor(clave)"
                    >{{ p.nombre }}</button>
                </div>

                <p v-if="form.proveedor === 'gmail'" class="rounded-xl bg-sky-50 p-3 text-xs text-sky-900">
                    En Gmail usa una <b>contraseña de aplicación</b>, no la de tu cuenta: Cuenta de Google → Seguridad → Verificación en 2 pasos → Contraseñas de aplicaciones.
                    El remitente debe ser ese mismo Gmail (o un alias verificado). Gmail permite unos 500 correos al día.
                </p>
                <p v-else-if="form.proveedor === 'mailtrap'" class="rounded-xl bg-sky-50 p-3 text-xs text-sky-900">
                    Mailtrap (envío real): usuario <b>api</b> y como contraseña el <b>API token</b>. El remitente debe ser de un dominio verificado en Mailtrap.
                </p>

                <div>
                    <InputLabel for="c-nombre" value="Nombre del canal" />
                    <TextInput id="c-nombre" v-model="form.nombre" class="mt-1 block w-full" required placeholder="Ej: Mailtrap producción" />
                    <InputError class="mt-1" :message="form.errors.nombre" />
                </div>
                <div class="grid gap-3 sm:grid-cols-[1fr_6rem_7rem]">
                    <div>
                        <InputLabel for="c-host" value="Servidor SMTP" />
                        <TextInput id="c-host" v-model="form.host" class="mt-1 block w-full" required />
                        <InputError class="mt-1" :message="form.errors.host" />
                    </div>
                    <div>
                        <InputLabel for="c-puerto" value="Puerto" />
                        <TextInput id="c-puerto" v-model="form.puerto" type="number" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <InputLabel for="c-cifrado" value="Cifrado" />
                        <select id="c-cifrado" v-model="form.cifrado" class="mt-1 block w-full rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30">
                            <option value="tls">TLS</option>
                            <option value="ssl">SSL</option>
                            <option value="">Ninguno</option>
                        </select>
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <InputLabel for="c-usuario" value="Usuario" />
                        <TextInput id="c-usuario" v-model="form.usuario" class="mt-1 block w-full" autocomplete="off" />
                    </div>
                    <div>
                        <InputLabel for="c-pass" :value="form.proveedor === 'mailtrap' ? 'API token' : 'Contraseña'" />
                        <TextInput id="c-pass" v-model="form.password" type="password" class="mt-1 block w-full" autocomplete="new-password" :required="!editando" :placeholder="editando ? 'Vacío = mantener la actual' : ''" />
                        <InputError class="mt-1" :message="form.errors.password" />
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <InputLabel for="c-de" value="Correo remitente" />
                        <TextInput id="c-de" v-model="form.remitente_correo" type="email" class="mt-1 block w-full" required />
                        <InputError class="mt-1" :message="form.errors.remitente_correo" />
                    </div>
                    <div>
                        <InputLabel for="c-den" value="Nombre del remitente" />
                        <TextInput id="c-den" v-model="form.remitente_nombre" class="mt-1 block w-full" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="modal = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">{{ editando ? 'Guardar' : 'Crear canal' }}</PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- Prueba -->
        <Modal :show="!!prueba" max-width="md" @close="prueba = null">
            <form class="space-y-4 p-6" @submit.prevent="probar">
                <h3 class="text-lg text-ink font-medium">Probar "{{ prueba?.nombre }}"</h3>
                <p class="text-sm text-ink/60">Se envía un correo real por este canal, aunque no esté activo.</p>
                <div>
                    <InputLabel for="p-destino" value="Enviar a" />
                    <TextInput id="p-destino" v-model="formPrueba.destino" type="email" class="mt-1 block w-full" required autofocus />
                    <InputError class="mt-1" :message="formPrueba.errors.destino" />
                </div>
                <div class="flex justify-end gap-2">
                    <SecondaryButton type="button" @click="prueba = null">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="formPrueba.processing">{{ formPrueba.processing ? 'Enviando…' : 'Enviar prueba' }}</PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
