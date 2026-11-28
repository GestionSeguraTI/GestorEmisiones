<script setup>
import { Head, Link,useForm  } from '@inertiajs/vue3';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { onMounted, computed, watch, ref } from 'vue';
import axios from 'axios';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faDoorOpen, faSpinner } from '@fortawesome/free-solid-svg-icons';

const props = defineProps({
  canLogin: Boolean,
  canRegister: Boolean,
  laravelVersion: String,
  phpVersion: String,
})
// const currentDate =  new Date();
// let currentTime = formatLength2(currentDate.getHours())+':'+formatLength2(currentDate.getMinutes())+':'+formatLength2(currentDate.getSeconds());

let enableMarcarBtn = true
let gettingLocation = ''
let ubicacion = ''

function formatLength2(parametro) {
    if(parametro.toString().length == 1)
        return '0'+parametro
    return parametro
}
 setInterval(() => {
    
    const currentDate =  new Date();
    let currentTime =  formatLength2(currentDate.getHours())+':'+formatLength2(currentDate.getMinutes())+':'+formatLength2(currentDate.getSeconds());
    document.getElementById('hora').value = currentTime
  }, 1000);



const form = useForm({
    identificacion: '',
    latitud: '',
    longitud: '',
    ingreso: false // FALSE ES ENTRADA
});

const ultimaMarcacion = ref(null);
const loadingUltimaMarcacion = ref(false);
const errorUltimaMarcacion = ref('');
const checkoutOpen = ref(false);
const checkoutObservation = ref('');
const checkoutLoading = ref(false);
const checkoutMessage = ref('');
const checkoutError = ref('');

const submit = () => {
    form.post(route('marcar'));
};

const obtenerUltimaMarcacion = async () => {
    const identificacion = (form.identificacion || '').trim();

    if (!identificacion) {
        ultimaMarcacion.value = null;
        errorUltimaMarcacion.value = 'Ingresa una identificación para consultar.';
        return;
    }

    loadingUltimaMarcacion.value = true;
    errorUltimaMarcacion.value = '';
    checkoutOpen.value = false;
    checkoutObservation.value = '';
    checkoutMessage.value = '';
    checkoutError.value = '';

    try {
        const response = await fetch(route('marcar.ultima', identificacion), {
            headers: {
                Accept: 'application/json',
            },
        });

        if (!response.ok) {
            throw new Error('No fue posible consultar la última marcación.');
        }

        const data = await response.json();

        if (!data?.fecha || !data?.hora) {
            ultimaMarcacion.value = null;
            errorUltimaMarcacion.value = 'No se encontraron marcaciones para esta identificación.';
            return;
        }

        ultimaMarcacion.value = {
            id: data.id,
            fecha: data.fecha,
            hora: data.hora,
            hora_salida: data.hora_salida,
            observacion: data.observacion,
            can_checkout: data.can_checkout,
        };
    } catch (error) {
        ultimaMarcacion.value = null;
        errorUltimaMarcacion.value = 'Ocurrió un error al consultar la última marcación.';
    } finally {
        loadingUltimaMarcacion.value = false;
    }
	};

const toggleCheckout = () => {
    checkoutOpen.value = !checkoutOpen.value;
    checkoutMessage.value = '';
    checkoutError.value = '';
};

const registrarCheckout = async () => {
    if (!ultimaMarcacion.value?.id) {
        checkoutError.value = 'Consulta primero la última marcación.';
        return;
    }

    if (!checkoutObservation.value.trim()) {
        checkoutError.value = 'Ingresa una observación para registrar la salida.';
        return;
    }

    checkoutLoading.value = true;
    checkoutMessage.value = '';
    checkoutError.value = '';

    try {
        const response = await axios.post(route('marcar.checkout'), {
            identificacion: (form.identificacion || '').trim(),
            marcacion_id: ultimaMarcacion.value.id,
            observacion: checkoutObservation.value.trim(),
        });

        ultimaMarcacion.value = {
            id: response.data.id,
            fecha: response.data.fecha,
            hora: response.data.hora,
            hora_salida: response.data.hora_salida,
            observacion: response.data.observacion,
            can_checkout: response.data.can_checkout,
        };
        checkoutOpen.value = false;
        checkoutObservation.value = '';
        checkoutMessage.value = response.data.message || 'Checkout registrado correctamente.';
    } catch (error) {
        checkoutError.value = error.response?.data?.message || 'No se pudo registrar el checkout.';
    } finally {
        checkoutLoading.value = false;
    }
};

	// <<<<<<<<<<  OBTENER EL SISTEMA OPERATIVO   >>>>>>>>>>
// const platform = navigator.platform;
// alert(platform);

// --------------GEOLOCALIZATION---------------

let location = null;

    const getLocation = new Promise ((resolve, reject) => {
        gettingLocation = true;
        navigator.geolocation.getCurrentPosition(pos => {
        gettingLocation = false;
        location = pos;
        form.latitud = location.coords.latitude
        form.longitud = location.coords.longitude
        enableMarcarBtn = computed(() => false)
        resolve(location)
        }, err => {
            reject(err)
            console.log(err)
        },  {enableHighAccuracy: true})
    })

    getLocation
    
    ubicacion = computed(() => 'UBICACION: '+form.latitud+':'+form.longitud);

</script>


<template>
    
    <Head title="MARACIONES GS" />

    <!-- div
        class="relative sm:flex sm:justify-center sm:items-center min-h-screen bg-dots-darker bg-center bg-gray-100 dark:bg-dots-lighter dark:bg-gray-900 selection:bg-red-500 selection:text-white"
-->
    <div
        class="relative sm:flex sm:justify-center sm:items-center min-h-screen bg-dots-darker bg-center bg-gray-100  selection:bg-red-500 selection:text-white"
    >
        <div v-show="canLogin" class="sm:fixed sm:top-0 sm:right-0 p-6 text-right">
            <Link
                v-show="$page.props.auth.user"
                :href="'/dashboard'"
                class="font-semibold text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white focus:outline focus:outline-2 focus:rounded-sm focus:outline-red-500"
            >
                Dashboard
            </Link>
            <template v-show="!$page.props.auth.user">
                <Link
                    :href="'/login'"
                    class="font-semibold text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white focus:outline focus:outline-2 focus:rounded-sm focus:outline-red-500"
                    >Log in</Link
                >

                <Link
                    v-if="canRegister"
                    :href="route('register')"
                    class="ml-4 font-semibold text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white focus:outline focus:outline-2 focus:rounded-sm focus:outline-red-500"
                    >Register</Link
                >
            </template>
        </div>
        <div class="d-flex">
                <img src="/images/GS_Vertical.png" width="120" class="mx-auto" alt="Logo GS">
                <h3 class="text-blue-900 text-center">SISTEMA DE MARCACIONES GS </h3>
                <div class="formBox">
                    <form @submit.prevent="submit">
                        <div class="p-5">
                            <InputLabel for="identificacion" value="Identificación" />
            
                            <TextInput
                                id="identificacion"
                                name="identificacion"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="form.identificacion"
                                required
                                autofocus
                            />

                            <div class="mt-2">
	                                <div
	                                    v-if="ultimaMarcacion"
	                                    class="last-mark-box"
	                                >
	                                    <div class="last-mark-main">
	                                        <span>
	                                            Última Marcación: {{ ultimaMarcacion.fecha }} {{ ultimaMarcacion.hora }}
	                                        </span>
	                                        <small v-if="ultimaMarcacion.hora_salida">
	                                            Salida: {{ ultimaMarcacion.hora_salida }}
	                                        </small>
	                                    </div>
	                                    <button
	                                        type="button"
	                                        class="checkout-button"
	                                        :disabled="checkoutLoading"
	                                        title="Registrar checkout"
	                                        @click="toggleCheckout"
	                                    >
	                                        <FontAwesomeIcon v-if="checkoutLoading" :icon="faSpinner" class="animate-spin" />
	                                        <FontAwesomeIcon v-else :icon="faDoorOpen" />
	                                    </button>
	                                </div>
	                                <div v-if="checkoutOpen" class="checkout-panel">
	                                    <label for="checkout-observation" class="checkout-label">
	                                        Observación de salida
	                                    </label>
	                                    <textarea
	                                        id="checkout-observation"
	                                        v-model="checkoutObservation"
	                                        rows="3"
	                                        class="checkout-textarea"
	                                        placeholder="Escribe una observación para tu próxima visita"
	                                    ></textarea>
	                                    <div class="checkout-actions">
	                                        <button
	                                            type="button"
	                                            class="checkout-submit"
	                                            :disabled="checkoutLoading"
	                                            @click="registrarCheckout"
	                                        >
	                                            {{ checkoutLoading ? 'Enviando...' : 'Enviar' }}
	                                        </button>
	                                        <button v-if="false"
	                                            type="button"
	                                            class="checkout-cancel"
	                                            :disabled="checkoutLoading"
	                                            @click="checkoutOpen = false"
	                                        >
	                                            Cancelar
	                                        </button>
	                                    </div>
	                                </div>
	                                <p v-if="checkoutMessage" class="checkout-message success">{{ checkoutMessage }}</p>
	                                <p v-if="checkoutError" class="checkout-message error">{{ checkoutError }}</p>
	                                <InputLabel
	                                    v-if="!ultimaMarcacion && errorUltimaMarcacion"
	                                    class="text-red-600"
	                                    :value="errorUltimaMarcacion"
	                                />
                            </div>
                        </div>
                        <div class="px-5">
                            <div class="flex items-center gap-2 pb-2">
                                <button
                                    class="flex-1 px-4 py-2 bg-gray-800 border border-transparent rounded-md hover:text-gray-800 disabled:bg-red-400 disabled:text-gray-700 hover:bg-gray-700 focus:bg-gray-700 text-white active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition"
                                    :disabled="enableMarcarBtn"
                                >
                                    MARCAR
                                </button>
                                <button
                                    type="button"
                                    class="flex-1 justify-center px-4 py-2  border border-transparent rounded-md bg-yellow-500"
                                    :disabled="loadingUltimaMarcacion"
                                    @click="obtenerUltimaMarcacion"
                                >
                                    {{ loadingUltimaMarcacion ? 'Consultando...' : 'Última Marcación' }}
                                </button>
                            </div>
    
                            <input type="text" class=" focus:ring-indigo-500 focus:ring-indigo-600 rounded-md shadow-sm mt-1 block w-full" style="border: medium none; text-align: center;font-size: 30px;font-weight: bolder;" id="hora">
                            <br>
                            <InputLabel class="text-center" :value="ubicacion" />
                        </div>
                    </form>
                </div>
        </div>

        
    </div>
</template>

<style>
body {
    background-color: #ccc;
}
.formBox {

}
.last-mark-box {
    display: flex;
    align-items: stretch;
    gap: 8px;
    background: #d9f99d;
    color: #374151;
    border-radius: 8px;
    padding: 8px;
}
.last-mark-main {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: center;
    text-align: center;
    font-size: 14px;
    font-weight: 700;
}
.last-mark-main small {
    margin-top: 3px;
    font-size: 12px;
    color: #4b5563;
}
.checkout-button {
    width: 44px;
    min-height: 42px;
    border-radius: 8px;
    background: #111827;
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s ease, transform 0.15s ease;
}
.checkout-button:hover:not(:disabled) {
    background: #374151;
    transform: translateY(-1px);
}
.checkout-button:disabled {
    opacity: 0.65;
    cursor: wait;
}
.checkout-panel {
    margin-top: 10px;
    padding: 10px;
    border: 1px solid #d1d5db;
    border-radius: 10px;
    background: #fff;
}
.checkout-label {
    display: block;
    color: #374151;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 6px;
}
.checkout-textarea {
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    padding: 8px;
    font-size: 14px;
    resize: vertical;
}
.checkout-actions {
    display: flex;
    gap: 8px;
    margin-top: 8px;
}
.checkout-submit,
.checkout-cancel {
    flex: 1;
    padding: 8px 10px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
}
.checkout-submit {
    background: #111827;
    color: #fff;
}
.checkout-cancel {
    background: #e5e7eb;
    color: #374151;
}
.checkout-message {
    margin-top: 8px;
    font-size: 13px;
    font-weight: 700;
    text-align: center;
}
.checkout-message.success {
    color: #047857;
}
.checkout-message.error {
    color: #dc2626;
}
.bg-dots-darker {
    background-image: url("data:image/svg+xml,%3Csvg width='30' height='30' viewBox='0 0 30 30' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1.22676 0C1.91374 0 2.45351 0.539773 2.45351 1.22676C2.45351 1.91374 1.91374 2.45351 1.22676 2.45351C0.539773 2.45351 0 1.91374 0 1.22676C0 0.539773 0.539773 0 1.22676 0Z' fill='rgba(0,0,0,0.07)'/%3E%3C/svg%3E");
}
@media (prefers-color-scheme: dark) {
    .dark\:bg-dots-lighter {
        background-image: url("data:image/svg+xml,%3Csvg width='30' height='30' viewBox='0 0 30 30' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1.22676 0C1.91374 0 2.45351 0.539773 2.45351 1.22676C2.45351 1.91374 1.91374 2.45351 1.22676 2.45351C0.539773 2.45351 0 1.91374 0 1.22676C0 0.539773 0.539773 0 1.22676 0Z' fill='rgba(255,255,255,0.07)'/%3E%3C/svg%3E");
    }
}
.slider {
    position: relative;
    display: inline-block;
    width: 35px;
    height: 15px;
    background-color: #ccc;
    border-radius: 15px;
    transition: background-color 0.4s;
    margin:0 10px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 14px;
    width: 14px;
    left: 1px;
    bottom: 0.5px;
    background-color: white;
    border-radius: 50%;
    transition: transform 0.4s;
}
.hidden-checkbox {
        display: none;
    }
input:checked + .slider {
    background-color: #2196F3;
}

input:focus + .slider {
    box-shadow: 0 0 1px #2196F3;
}

input:checked + .slider:before {
    transform: translateX(19px);
}
</style>
