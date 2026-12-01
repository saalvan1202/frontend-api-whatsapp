<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { 
    Code2, 
    Cpu, 
    Layers, 
    ShieldCheck, 
    Zap, 
    ArrowRight, 
    Sparkles, 
    Globe, 
    CheckCircle2,
    Database
} from 'lucide-vue-next';

defineProps({
    canLogin: {
        type: Boolean,
        default: true
    },
    canRegister: {
        type: Boolean,
        default: true
    },
    laravelVersion: {
        type: String,
        default: '10.x'
    },
    phpVersion: {
        type: String,
        default: '8.2'
    },
});

const features = [
    {
        icon: Code2,
        title: 'Arquitectura Escalable',
        desc: 'Construimos sistemas con estándares limpios, microservicios y código modular con tolerancia a fallos empresarial.'
    },
    {
        icon: Zap,
        title: 'Integraciones en Tiempo Real',
        desc: 'Conectores API de alta velocidad, webhooks y pasarelas de mensajería unificadas para máxima eficiencia.'
    },
    {
        icon: ShieldCheck,
        title: 'Seguridad & Control de Roles',
        desc: 'Políticas avanzadas de permisos, autenticación reforzada y trazabilidad completa de eventos en tu plataforma.'
    },
    {
        icon: Database,
        title: 'Infraestructura Cloud',
        desc: 'Despliegues automatizados con alta disponibilidad (99.99%) y optimización continua de recursos.'
    }
];
</script>

<template>
    <Head title="Prime Code | Software Solutions" />

    <div class="min-h-screen bg-white text-prime-navy font-sans antialiased selection:bg-prime-red selection:text-white flex flex-col">
        <!-- Ambient Header Background Effect -->
        <div class="absolute top-0 left-1/2 -translate-x-1/2 w-full max-w-7xl h-96 bg-gradient-to-b from-prime-navy/5 via-transparent to-transparent blur-3xl pointer-events-none -z-10"></div>
        <div class="absolute top-20 right-10 w-80 h-80 bg-prime-red/5 blur-[120px] rounded-full pointer-events-none -z-10"></div>

        <!-- Header / Navigation -->
        <header class="h-20 border-b border-gray-100 bg-white/90 backdrop-blur-md sticky top-0 z-50 transition-all">
            <div class="max-w-7xl mx-auto px-6 h-full flex items-center justify-between">
                <!-- Brand Logo -->
                <Link href="/" class="flex items-center gap-3 group">
                    <img
                        src="/images/brand/prime-code-logo.png"
                        alt="Prime Code Software Solutions"
                        class="h-12 w-auto object-contain transition-transform group-hover:scale-105 duration-200"
                    />
                </Link>

                <!-- Navigation Links (Desktop) -->
                <nav class="hidden md:flex items-center gap-8 text-sm font-semibold">
                    <a href="#soluciones" class="text-prime-navy hover:text-prime-red transition-colors">Soluciones</a>
                    <a href="#arquitectura" class="text-prime-navy hover:text-prime-red transition-colors">Arquitectura</a>
                    <a href="#infraestructura" class="text-prime-navy hover:text-prime-red transition-colors">Infraestructura</a>
                    <a href="#empresa" class="text-prime-navy hover:text-prime-red transition-colors">Nosotros</a>
                </nav>

                <!-- Auth Action Buttons -->
                <div class="flex items-center gap-3">
                    <template v-if="$page.props.auth?.user">
                        <Link
                            :href="route('dashboard')"
                            class="px-5 py-2.5 bg-prime-navy text-white text-sm font-bold rounded-lg hover:bg-prime-navy-soft transition-all duration-200 shadow-md"
                        >
                            Ir al Panel
                        </Link>
                    </template>
                    <template v-else>
                        <Link
                            v-if="canLogin"
                            :href="route('login')"
                            class="px-4 py-2 text-sm font-semibold text-prime-navy hover:text-prime-red transition-colors"
                        >
                            Acceder
                        </Link>
                        <Link
                            v-if="canRegister"
                            :href="route('register')"
                            class="btn-cta px-5 py-2.5 text-sm"
                        >
                            <span>Comenzar Ahora</span>
                            <ArrowRight class="w-4 h-4" />
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <!-- Hero Section -->
        <section class="py-16 md:py-24 max-w-7xl mx-auto px-6 grid lg:grid-cols-12 gap-12 items-center flex-1">
            <div class="lg:col-span-7 flex flex-col items-start">
                <!-- Badge Tag -->
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 bg-prime-navy/5 border border-prime-navy/10 rounded-full text-xs font-bold tracking-wider text-prime-navy uppercase mb-6">
                    <span class="w-2 h-2 rounded-full bg-prime-red animate-pulse"></span>
                    INGENIERÍA DE SOFTWARE CORPORATIVO
                </div>

                <!-- Main Title -->
                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-[1.12] text-prime-navy mb-6">
                    Desarrollo de <span class="text-prime-red">alto impacto</span> para negocios en expansión.
                </h1>

                <!-- Brand Red Accent Divider -->
                <div class="divider-brand mb-6"></div>

                <!-- Subtitle / Lead -->
                <p class="text-lg text-prime-gray-text leading-relaxed mb-8 max-w-2xl">
                    Diseñamos y desplegamos soluciones tecnológicas escalables, arquitectura robusta y plataformas seguras enfocadas en maximizar resultados y automatizar procesos empresariales.
                </p>

                <!-- Actions -->
                <div class="flex flex-wrap gap-4 items-center">
                    <Link :href="route('register')" class="btn-cta px-7 py-3.5 text-base font-bold shadow-cta">
                        <span>Solicitar Propuesta</span>
                        <ArrowRight class="w-5 h-5" />
                    </Link>
                    <a href="#soluciones" class="inline-flex items-center justify-center px-6 py-3.5 border-2 border-prime-navy/80 text-prime-navy text-sm font-semibold rounded-lg hover:bg-prime-navy/5 transition-colors">
                        Explorar Soluciones
                    </a>
                </div>

                <!-- Mini Social Proof / Trust Indicators -->
                <div class="mt-12 flex items-center gap-6 pt-6 border-t border-gray-100 text-xs font-medium text-prime-gray-text">
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-emerald-600" />
                        <span>Disponibilidad 99.99%</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-emerald-600" />
                        <span>Soporte Empresarial 24/7</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-emerald-600" />
                        <span>Seguridad End-to-End</span>
                    </div>
                </div>
            </div>

            <!-- Right Showcase Card -->
            <div class="lg:col-span-5">
                <div class="relative bg-gradient-to-br from-prime-navy via-[#2E2225] to-[#160F11] text-white p-8 sm:p-10 rounded-2xl shadow-2xl border border-white/10 overflow-hidden">
                    <!-- Glow Accents -->
                    <div class="absolute -top-20 -right-20 w-48 h-48 bg-prime-red/20 rounded-full blur-3xl pointer-events-none"></div>
                    
                    <div class="flex items-center justify-between mb-8">
                        <span class="text-xs font-bold uppercase tracking-widest text-prime-red bg-white/10 px-3 py-1 rounded-md">
                            PRIME SUITE 2.0
                        </span>
                        <!-- Infinity Loader Component -->
                        <div class="infinity-loader bg-white/5 px-3 py-1.5 rounded-full border border-white/10">
                            <div class="wave-dot wave-dot-red"></div>
                            <div class="wave-dot wave-dot-navy !bg-white"></div>
                            <span class="text-[11px] font-semibold text-gray-200 ml-1.5">En línea</span>
                        </div>
                    </div>

                    <h3 class="text-2xl font-bold mb-3 tracking-tight">Rendimiento continuo y arquitectura sin fricción</h3>
                    <p class="text-sm text-gray-300 leading-relaxed mb-6">
                        Optimización continua de consultas, distribución equilibrada de tráfico y trazabilidad de eventos con la velocidad y consistencia que tu empresa requiere.
                    </p>

                    <!-- Feature metric pills -->
                    <div class="grid grid-cols-2 gap-3 pt-4 border-t border-white/10">
                        <div class="bg-white/5 p-3 rounded-xl border border-white/5">
                            <span class="text-xs text-gray-400 block mb-1">Rendimiento</span>
                            <span class="text-xl font-extrabold text-white">+45% Velocidad</span>
                        </div>
                        <div class="bg-white/5 p-3 rounded-xl border border-white/5">
                            <span class="text-xs text-gray-400 block mb-1">Uptime</span>
                            <span class="text-xl font-extrabold text-prime-red">99.99%</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features Grid Section -->
        <section id="soluciones" class="py-20 bg-[#FAF6F0] border-t border-gray-200">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center max-w-3xl mx-auto mb-16">
                    <span class="text-xs font-bold text-prime-red tracking-widest uppercase mb-2 block">
                        CAPACIDADES CLAVE
                    </span>
                    <h2 class="text-3xl sm:text-4xl font-extrabold text-prime-navy tracking-tight mb-4">
                        Tecnología diseñada para escalar sin límites.
                    </h2>
                    <p class="text-prime-gray-text text-base leading-relaxed">
                        Cada componente de nuestras soluciones está construido siguiendo estrictos estándares de ingeniería de software para asegurar longevidad y máxima compatibilidad.
                    </p>
                </div>

                <!-- Cards Grid -->
                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div
                        v-for="feature in features"
                        :key="feature.title"
                        class="prime-card p-6 flex flex-col items-start bg-white"
                    >
                        <div class="w-12 h-12 rounded-xl bg-prime-navy/5 text-prime-navy flex items-center justify-center mb-5 transition-colors group-hover:bg-prime-red/10 group-hover:text-prime-red">
                            <component :is="feature.icon" class="w-6 h-6 stroke-[2.5]" />
                        </div>
                        <h3 class="text-lg font-bold text-prime-navy mb-2">{{ feature.title }}</h3>
                        <p class="text-sm text-prime-gray-text leading-relaxed">{{ feature.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- CTA Callout Footer Banner -->
        <section class="py-16 bg-prime-navy text-white relative overflow-hidden">
            <div class="absolute right-0 top-0 w-96 h-96 bg-prime-red/10 blur-[120px] rounded-full pointer-events-none"></div>
            <div class="max-w-7xl mx-auto px-6 flex flex-col md:flex-row items-center justify-between gap-8 relative z-10">
                <div>
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight mb-2">
                        ¿Listo para modernizar la infraestructura de tu negocio?
                    </h2>
                    <p class="text-gray-300 text-sm max-w-xl">
                        Descubre cómo **Prime Code Software Solutions** puede impulsar la productividad de tu organización con soluciones a medida.
                    </p>
                </div>
                <div class="flex items-center gap-4 shrink-0">
                    <Link :href="route('register')" class="btn-cta px-6 py-3.5 text-sm font-bold shadow-cta">
                        Crear Cuenta Gratis
                    </Link>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="py-10 bg-[#241A1C] text-gray-400 text-xs border-t border-white/5">
            <div class="max-w-7xl mx-auto px-6 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <img
                        src="/images/brand/prime-code-logo-dark.png"
                        alt="Prime Code"
                        class="h-8 w-auto object-contain"
                    />
                    <span>© 2026 PRIME CODE SOFTWARE SOLUTIONS. Todos los derechos reservados.</span>
                </div>
                <div class="flex items-center gap-6">
                    <a href="#" class="hover:text-white transition-colors">Términos de Servicio</a>
                    <a href="#" class="hover:text-white transition-colors">Privacidad</a>
                    <a href="#" class="hover:text-white transition-colors">Soporte</a>
                </div>
            </div>
        </footer>
    </div>
</template>
