<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import axios from 'axios';
import { ref } from 'vue';
import InputLabel from '@/Components/InputLabel.vue';

const props = defineProps({
    showSms: Boolean,
    msj: String,
    checkInSms: String,
    msjRango: String,
    pendingAgencyVisitCheckout: {
        type: Object,
        default: null,
    },
});

const pendingCheckout = ref(props.pendingAgencyVisitCheckout);
const checkoutOpen = ref(false);
const checkoutObservation = ref('');
const checkoutLoading = ref(false);
const checkoutMessage = ref('');
const checkoutError = ref('');

function regresar() {
    window.location.href = '/';
}

function togglePendingCheckout() {
    checkoutOpen.value = !checkoutOpen.value;
    checkoutMessage.value = '';
    checkoutError.value = '';
}

async function closePendingAgencyVisit() {
    if (!pendingCheckout.value?.id) {
        checkoutError.value = 'No se encontró una visita pendiente para cerrar.';
        return;
    }

    if (!checkoutObservation.value.trim()) {
        checkoutError.value = 'Ingresa una justificación para cerrar la visita.';
        return;
    }

    checkoutLoading.value = true;
    checkoutMessage.value = '';
    checkoutError.value = '';

    try {
        const response = await axios.post(route('marcar.agency-visit-checkout'), {
            agency_visit_id: pendingCheckout.value.id,
            identificacion: pendingCheckout.value.identificacion,
            observacion: checkoutObservation.value.trim(),
        });

        pendingCheckout.value = response.data.pendingAgencyVisitCheckout;
        checkoutObservation.value = '';
        checkoutOpen.value = false;
        checkoutMessage.value = response.data.message || 'Visita cerrada correctamente.';
    } catch (error) {
        checkoutError.value = error.response?.data?.message || 'No se pudo cerrar la visita pendiente.';
    } finally {
        checkoutLoading.value = false;
    }
}

</script>

<template>
    <Head title="MARCACIONES GS" />

    <div
        class="relative flex min-h-screen items-center justify-center bg-dots-darker bg-center bg-gray-100 selection:bg-red-500 selection:text-white dark:bg-gray-900 dark:bg-dots-lighter"
    >
        <div class="d-flex">
            <img src="/images/GS-Vertical.png" width="120" class="mx-auto" alt="Logo GS">

            <div class="formBox">
                <h3 class="text-center">SISTEMA DE MARCACIONES GS</h3>

                <div class="messageBox">
                    <InputLabel for="identificacion">{{ msj }}</InputLabel>
                </div>

                <div v-if="msjRango" class="rangeAlert" role="alert">
                    <strong>¡Atención!</strong>
                    <span>{{ msjRango }}</span>
                </div>

                <div v-if="checkInSms" class="messageBox">
                    <span>{{ checkInSms }}</span>
                </div>

                <div class="actionGrid">
                    <Link :href="route('promotoria.stats.index')" class="statsButton">
                        Ver estadísticas
                    </Link>
                    <button type="button" class="returnButton" @click="regresar">
                        REGRESAR
                    </button>
                </div>

                <div v-if="pendingCheckout" class="pendingCheckout">
                    <p>
                        Checkout pendiente: 
                        <strong>{{ pendingCheckout.agency_name }}</strong>
                        &nbsp;
                        <span>{{ pendingCheckout.checkin_at }}</span>.
                        <button type="button" :disabled="checkoutLoading" @click="togglePendingCheckout">
                            Cerrar aquí
                        </button>
                    </p>

                    <div v-if="checkoutOpen" class="pendingCheckoutPanel">
                        <label for="pending-checkout-observation">
                            Justificación del cierre
                        </label>
                        <textarea
                            id="pending-checkout-observation"
                            v-model="checkoutObservation"
                            rows="3"
                            placeholder="Explique por qué no se cerró la visita en su momento"
                        ></textarea>
                        <button type="button" :disabled="checkoutLoading" @click="closePendingAgencyVisit">
                            {{ checkoutLoading ? 'Cerrando...' : 'Cerrar visita' }}
                        </button>
                    </div>
                </div>

                <p v-if="checkoutMessage" class="checkoutFeedback success">{{ checkoutMessage }}</p>
                <p v-if="checkoutError" class="checkoutFeedback error">{{ checkoutError }}</p>
            </div>
        </div>
    </div>
</template>

<style>
.formBox {
    width: min(92vw, 460px);
    padding: 25px;
    border: solid 1px #626262;
    border-radius: 15px;
    background: #ffffff;
    margin-top: 25px;
    box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
}
.messageBox { padding: 10px; text-align: center; }
.rangeAlert { display: flex; flex-direction: column; gap: 4px; margin: 14px 0; padding: 14px 16px; border: 2px solid #f43f5e; border-radius: 12px; background: #fff1f2; color: #9f1239; text-align: center; box-shadow: 0 6px 18px rgba(225,29,72,.16); }
.rangeAlert strong { font-size: 18px; }
.rangeAlert span { font-size: 15px; font-weight: 700; }
.actionGrid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
.statsButton,.returnButton { min-height: 42px; display: flex; align-items: center; justify-content: center; padding: 8px 12px; border-radius: 10px; font-weight: 800; text-align: center; }
.statsButton { background: #0369a1; color: #fff; }
.returnButton { border: 1px solid #cbd5e1; background: #e2e8f0; color: #334155; }
.pendingCheckout { margin-top: 14px; padding: 12px; border: 1px solid #fcd34d; border-radius: 12px; background: #fffbeb; color: #92400e; font-size: 13px; font-weight: 700; }
.pendingCheckout p { margin: 0; line-height: 1.45; }
.pendingCheckout button { border: none; background: transparent; color: #0369a1; font-weight: 900; text-decoration: underline; cursor: pointer; }
.pendingCheckout button:disabled { opacity: .65; cursor: not-allowed; }
.pendingCheckoutPanel { margin-top: 10px; }
.pendingCheckoutPanel label { display: block; margin-bottom: 6px; color: #334155; font-size: 13px; font-weight: 800; }
.pendingCheckoutPanel textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 9px; resize: vertical; }
.pendingCheckoutPanel button { width: 100%; min-height: 38px; margin-top: 8px; border-radius: 9px; background: #0369a1; color: #fff; text-decoration: none; }
.checkoutFeedback { margin: 8px 0 0; text-align: center; font-size: 12px; font-weight: 800; }
.checkoutFeedback.success { color: #047857; }
.checkoutFeedback.error { color: #be123c; }
.bg-dots-darker {
    background-image: url("data:image/svg+xml,%3Csvg width='30' height='30' viewBox='0 0 30 30' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1.22676 0C1.91374 0 2.45351 0.539773 2.45351 1.22676C2.45351 1.91374 1.91374 2.45351 1.22676 2.45351C0.539773 2.45351 0 1.91374 0 1.22676C0 0.539773 0 0 1.22676 0Z' fill='rgba(0,0,0,0.07)'/%3E%3C/svg%3E");
}
@media (max-width: 480px) {
    .formBox { padding: 18px; }
    .actionGrid { grid-template-columns: 1fr; }
}
</style>
