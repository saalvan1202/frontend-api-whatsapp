<template>
    <AuthenticatedLayout>
        <!-- <template #header>
            <h2 class="font-bold text-2xl text-slate-900 leading-tight tracking-tight">Vincular Dispositivo</h2>
        </template> -->

        <div class="py-8 px-4 sm:px-6 lg:px-8">
            <div class="max-w-4xl mx-auto">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="grid grid-cols-1 md:grid-cols-2">
                        <!-- Instructions Column -->
                        <div class="p-8 border-b md:border-b-0 md:border-r border-slate-100 bg-slate-50/30">
                            <h3 class="text-xl font-bold text-slate-900 mb-6 flex items-center gap-2">
                                <Smartphone class="size-5 text-accent" />

                                Pasos para conectar
                            </h3>

                            <div class="space-y-8 relative">
                                <!-- Step 1 -->
                                <div class="flex gap-4 relative z-10">
                                    <div class="flex-shrink-0 w-8 h-8 bg-white border-2 border-accent text-accent font-bold rounded-full flex items-center justify-center text-sm shadow-sm">1</div>
                                    <div>
                                        <p class="font-bold text-slate-900">Abre WhatsApp</p>
                                        <p class="text-sm text-slate-600">En tu teléfono móvil.</p>
                                    </div>
                                </div>

                                <!-- Step 2 -->
                                <div class="flex gap-4 relative z-10">
                                    <div class="flex-shrink-0 w-8 h-8 bg-white border-2 border-slate-200 text-slate-400 font-bold rounded-full flex items-center justify-center text-sm">2</div>
                                    <div>
                                        <p class="font-bold text-slate-900">Menú o Configuración</p>
                                        <p class="text-sm text-slate-600">Selecciona <span class="font-semibold text-slate-800">Dispositivos vinculados</span>.</p>
                                    </div>
                                </div>

                                <!-- Step 3 -->
                                <div class="flex gap-4 relative z-10">
                                    <div class="flex-shrink-0 w-8 h-8 bg-white border-2 border-slate-200 text-slate-400 font-bold rounded-full flex items-center justify-center text-sm">3</div>
                                    <div>
                                        <p class="font-bold text-slate-900">Vincular dispositivo</p>
                                        <p class="text-sm text-slate-600">Toca el botón para iniciar el escáner.</p>
                                    </div>
                                </div>

                                <!-- Step 4 -->
                                <div class="flex gap-4 relative z-10">
                                    <div class="flex-shrink-0 w-8 h-8 bg-white border-2 border-slate-200 text-slate-400 font-bold rounded-full flex items-center justify-center text-sm">4</div>
                                    <div>
                                        <p class="font-bold text-slate-900">Escanea el código</p>
                                        <p class="text-sm text-slate-600">Apunta la cámara a esta pantalla.</p>
                                    </div>
                                </div>

                                <!-- Decorative vertical line -->
                                <div class="absolute left-4 top-4 bottom-4 w-0.5 bg-slate-100 -z-0"></div>
                            </div>

                            <div class="mt-10 p-4 bg-white border border-accent/20 rounded-xl flex items-start gap-3 shadow-sm shadow-accent/5">
                                <Info class="size-5 text-accent mt-0.5 shrink-0" />
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Mantén tu teléfono conectado a internet durante el proceso. El código se actualizará periódicamente por seguridad.
                                </p>
                            </div>
                        </div>

                        <!-- QR Column -->
                        <div class="p-8 flex flex-col items-center justify-center bg-white relative">
                            <Transition
                                enter-active-class="transition duration-300 ease-out"
                                enter-from-class="opacity-0 scale-95"
                                enter-to-class="opacity-100 scale-100"
                                leave-active-class="transition duration-200 ease-in"
                                leave-from-class="opacity-100 scale-100"
                                leave-to-class="opacity-0 scale-95"
                            >
                                <div v-if="conectado" class="flex flex-col items-center text-center p-6">
                                    <div class="w-20 h-20 bg-emerald-50 rounded-full flex items-center justify-center mb-4 border border-emerald-100">
                                        <CheckCircle2 class="size-10 text-emerald-500" />
                                    </div>
                                    <h4 class="text-lg font-bold text-slate-900">¡Dispositivo conectado!</h4>
                                    <p v-if="numero" class="text-sm text-slate-500 tabular-nums">+{{ numero }}</p>
                                    <p class="text-sm text-slate-500 mt-2">Volviendo a tus dispositivos...</p>
                                </div>

                                <div v-else-if="showQR" class="flex flex-col items-center">
                                    <div class="relative p-4 bg-white border-4 border-slate-50 rounded-2xl shadow-xl shadow-slate-200/50" :class="{ 'opacity-50 pointer-events-none': isLoading }">
                                        <img 
                                            :src="currentQr.startsWith('data:') ? currentQr : `data:image/png;base64,${currentQr}`" 
                                            alt="QR Code" 
                                            class="w-56 h-56 rounded-lg"
                                        />
                                        <!-- Animated corners -->
                                        <div class="absolute top-0 left-0 w-8 h-8 border-t-4 border-l-4 border-accent rounded-tl-2xl"></div>
                                        <div class="absolute top-0 right-0 w-8 h-8 border-t-4 border-r-4 border-accent rounded-tr-2xl"></div>
                                        <div class="absolute bottom-0 left-0 w-8 h-8 border-b-4 border-l-4 border-accent rounded-bl-2xl"></div>
                                        <div class="absolute bottom-0 right-0 w-8 h-8 border-b-4 border-r-4 border-accent rounded-br-2xl"></div>

                                        <!-- Loading indicator -->
                                        <div v-if="isLoading" class="absolute inset-0 flex items-center justify-center bg-white/60 backdrop-blur-[1px] rounded-2xl">
                                            <LoadingSpinner size="lg" variant="red" label="Generando nuevo QR..." />
                                        </div>
                                    </div>

                                    <div class="mt-8 flex flex-col items-center">
                                        <div class="flex items-center gap-3 bg-slate-50 px-4 py-2 rounded-full border border-slate-100">
                                            <div class="flex gap-1">
                                                <div class="w-1.5 h-1.5 bg-prime-red rounded-full animate-pulse"></div>
                                                <div class="w-1.5 h-1.5 bg-prime-red/60 rounded-full animate-pulse delay-75"></div>
                                                <div class="w-1.5 h-1.5 bg-prime-red/30 rounded-full animate-pulse delay-150"></div>
                                            </div>
                                            <span class="text-sm font-bold text-slate-700 tabular-nums">El código expira en {{ timer }}s</span>
                                        </div>
                                        <button @click="generateNewQR" class="mt-4 text-xs font-bold text-prime-red hover:underline flex items-center gap-1.5" :disabled="isLoading">
                                            <RefreshCw class="size-3" :class="{ 'animate-spin': isLoading }" />
                                            Actualizar ahora
                                        </button>
                                    </div>
                                </div>

                                <div v-else class="flex flex-col items-center text-center p-6">
                                    <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mb-4 border border-slate-100">
                                        <RefreshCw class="size-10 text-slate-300" />
                                    </div>
                                    <h4 class="text-lg font-bold text-slate-900">Código expirado</h4>
                                    <p class="text-sm text-slate-500 mb-8 max-w-[200px]">Por seguridad, el código QR ha expirado. Genera uno nuevo.</p>
                                    
                                    <PrimaryButton @click="generateNewQR" :disabled="isLoading" class="w-full flex items-center justify-center gap-2 group">
                                        <span v-if="!isLoading">Generar QR</span>
                                        <span v-else>Generando...</span>
                                        <QrCode v-if="!isLoading" class="size-4 group-hover:rotate-12 transition-transform" />
                                        <RefreshCw v-else class="size-4 animate-spin" />
                                    </PrimaryButton>
                                </div>
                            </Transition>

                            <!-- Background patterns (subtle) -->
                            <div class="absolute inset-0 opacity-[0.03] pointer-events-none overflow-hidden -z-0">
                                <div class="absolute top-0 right-0 transform translate-x-1/2 -translate-y-1/2">
                                    <QrCode class="size-64" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import LoadingSpinner from '@/Components/LoadingSpinner.vue';
import { Smartphone, Info, RefreshCw, QrCode, CheckCircle2 } from 'lucide-vue-next';
import { router } from '@inertiajs/vue3';
import axios from 'axios';

const props = defineProps({
    instanceName: String,
    qr: String,
    conectado: Boolean,
    error: String
});

const currentQr = ref(props.qr);
const QR_SEGUNDOS = 45; // La API (Baileys, qrTimeout) renueva el QR cada 45 s.
const timer = ref(QR_SEGUNDOS);
const showQR = ref(!!props.qr);
const isLoading = ref(false);
const conectado = ref(props.conectado);
const numero = ref(null);
let intervalId = null;
let pollId = null;

const startTimer = () => {
    timer.value = QR_SEGUNDOS;
    showQR.value = true;
    
    if (intervalId) clearInterval(intervalId);
    
    intervalId = setInterval(() => {
        if (timer.value > 0) {
            timer.value--;
        } else {
            showQR.value = false;
            clearInterval(intervalId);
        }
    }, 1000);
};

const generateNewQR = async () => {
    isLoading.value = true;
    try {
        const response = await axios.get(route('dispositivos.qr', props.instanceName));
        if (response.data.conectado) {
            marcarConectado();
        } else if (response.data.success && response.data.base64) {
            currentQr.value = response.data.base64;
            startTimer();
            startPolling();
        } else {
            showQR.value = false;
        }
    } catch (err) {
        console.error('Error fetching QR:', err);
        showQR.value = false;
    } finally {
        isLoading.value = false;
    }
};

const marcarConectado = () => {
    conectado.value = true;
    stopPolling();
    if (intervalId) clearInterval(intervalId);
    setTimeout(() => router.visit(route('dispositivos')), 2000);
};

// El webhook de la API guarda el estado de conexión y el último QR; aquí se consultan cada 3 s.
// `silent`: no muestra el indicador global de carga.
const checkEstado = async () => {
    try {
        const { data } = await axios.get(route('dispositivos.estado', props.instanceName), { silent: true });
        if (data.estado === 'open') {
            numero.value = data.numero;
            marcarConectado();
        } else if (data.estado === 'refused') {
            // La API llegó al límite de QR: hay que generar uno nuevo a mano.
            showQR.value = false;
            stopPolling();
        } else if (data.qr && data.qr !== currentQr.value) {
            // La API manda un QR nuevo cada 45 s: se reemplaza sin avisar.
            currentQr.value = data.qr;
            startTimer();
        }
    } catch (err) {
        console.error('Error consultando el estado:', err);
    }
};

const startPolling = () => {
    stopPolling();
    pollId = setInterval(checkEstado, 3000);
};

const stopPolling = () => {
    if (pollId) clearInterval(pollId);
    pollId = null;
};

onMounted(() => {
    if (conectado.value) {
        marcarConectado();
    } else if (props.qr) {
        startTimer();
        startPolling();
    } else {
        showQR.value = false;
    }
});

onUnmounted(() => {
    if (intervalId) clearInterval(intervalId);
    stopPolling();
});
</script>

<style scoped>
.delay-75 { animation-delay: 75ms; }
.delay-150 { animation-delay: 150ms; }
</style>