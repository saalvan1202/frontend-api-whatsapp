<script setup>
import Cabecera from '@/Components/Cabecera.vue';
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { UserRound, KeyRound, Trash2, BadgeCheck, MailWarning, CalendarDays } from 'lucide-vue-next';

defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
});

const user = computed(() => usePage().props.auth.user);

const nombreCompleto = computed(() =>
    [user.value.name, user.value.apellido_paterno, user.value.apellido_materno].filter(Boolean).join(' '),
);
const iniciales = computed(() =>
    [user.value.name, user.value.apellido_paterno]
        .filter(Boolean)
        .map((p) => p.trim().charAt(0).toUpperCase())
        .join('') || '?',
);
const miembroDesde = computed(() =>
    user.value.created_at
        ? new Date(user.value.created_at).toLocaleDateString('es-PE', { day: 'numeric', month: 'long', year: 'numeric' })
        : null,
);

const secciones = [
    { id: 'informacion', label: 'Información personal', icon: UserRound },
    { id: 'seguridad', label: 'Contraseña', icon: KeyRound },
    { id: 'eliminar', label: 'Eliminar cuenta', icon: Trash2 },
];
</script>

<template>
    <Head title="Mi perfil" />

    <AuthenticatedLayout>
        <template #cabecera>
            <Cabecera antetitulo="Cuenta" titulo="Mi" acento="perfil" descripcion="Tus datos, tu contraseña y la seguridad de tu cuenta." />
        </template>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Resumen -->
            <aside class="lg:sticky lg:top-0 self-start space-y-4">
                <div class="rounded-2xl bg-card border border-border/60 shadow-soft overflow-hidden">
                    <div class="h-20 bg-gradient-to-r from-vino via-vino-claro to-celeste"></div>
                    <div class="px-6 pb-6 -mt-10">
                        <div class="flex size-20 items-center justify-center rounded-2xl bg-cacao text-crema font-display text-2xl font-bold ring-4 ring-card dark:bg-vino-claro dark:text-white">
                            {{ iniciales }}
                        </div>
                        <h1 class="mt-4 font-display text-xl text-ink break-words font-medium">{{ nombreCompleto }}</h1>
                        <p class="text-sm text-ink/60 break-all">{{ user.email }}</p>

                        <div class="mt-4 flex flex-wrap gap-2">
                            <span v-if="user.email_verified_at"
                                  class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">
                                <BadgeCheck class="size-3.5" /> Correo verificado
                            </span>
                            <span v-else
                                  class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">
                                <MailWarning class="size-3.5" /> Correo sin verificar
                            </span>
                        </div>

                        <p v-if="miembroDesde" class="mt-4 flex items-center gap-2 text-xs text-ink/55">
                            <CalendarDays class="size-4" /> Miembro desde el {{ miembroDesde }}
                        </p>
                    </div>
                </div>

                <nav class="hidden lg:block rounded-2xl bg-card border border-border/60 shadow-soft p-2" aria-label="Secciones del perfil">
                    <a v-for="s in secciones" :key="s.id" :href="`#${s.id}`"
                       :class="['flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
                                s.id === 'eliminar' ? 'text-destructive hover:bg-destructive/10' : 'text-ink/75 hover:bg-surface hover:text-ink']">
                        <component :is="s.icon" class="size-4" />
                        {{ s.label }}
                    </a>
                </nav>
            </aside>

            <!-- Secciones -->
            <div class="lg:col-span-2 space-y-6">
                <UpdateProfileInformationForm id="informacion" :must-verify-email="mustVerifyEmail" :status="status" class="scroll-mt-24" />
                <UpdatePasswordForm id="seguridad" class="scroll-mt-24" />
                <DeleteUserForm id="eliminar" class="scroll-mt-24" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
