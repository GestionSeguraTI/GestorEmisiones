<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { toBlob } from 'html-to-image';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import {
    faBullseye,
    faChartLine,
    faCheck,
    faChevronRight,
    faCopy,
    faDoorOpen,
    faExternalLinkAlt,
    faGear,
    faHeartPulse,
    faLink,
    faQrcode,
    faShareNodes,
    faShieldHalved,
    faUmbrella,
} from '@fortawesome/free-solid-svg-icons';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    agencyStatsList: {
        type: Array,
        default: () => [],
    },
    initialAgencyId: {
        type: Number,
        default: null,
    },
    npsQuestionType: {
        type: Object,
        default: null,
    },
});

const selectedAgencyId = ref(props.initialAgencyId ?? props.agencyStatsList[0]?.agency_id ?? null);
const agencyStatsCard = ref(null);
const isSharing = ref(false);
const shareMessage = ref('');
const shareError = ref('');
const checkoutOpen = ref(false);
const npsOpen = ref(false);
const actionMenuOpen = ref(false);
const checkoutObservation = ref('');
const checkoutLoading = ref(false);
const checkoutMessage = ref('');
const checkoutError = ref('');
const npsLoading = ref(false);
const npsUrl = ref('');
const npsMessage = ref('');
const npsError = ref('');
const checkoutByAgency = ref(
    Object.fromEntries(props.agencyStatsList.map((agency) => [agency.agency_id, agency.checkout]))
);

const agencyStats = computed(() =>
    props.agencyStatsList.find((agency) => Number(agency.agency_id) === Number(selectedAgencyId.value))
    ?? props.agencyStatsList[0]
    ?? null
);

const overallPercent = computed(() => Number(agencyStats.value?.totals?.compliance_percent || 0));
const progressWidth = computed(() => `${Math.min(Math.max(overallPercent.value, 0), 100)}%`);
const goalStatus = computed(() => {
    if (overallPercent.value >= 100) return 'success';
    if (overallPercent.value >= 50) return 'warm';
    return 'danger';
});
const goalLabel = computed(() => ({
    danger: 'Baja',
    warm: 'En avance',
    success: 'Alcanzada',
})[goalStatus.value]);
const agencyDisplayName = computed(() =>
    agencyStats.value?.agency_name || `Agencia ${agencyStats.value?.agency_code || ''}`
);
const selectedCheckout = computed(() => checkoutByAgency.value[selectedAgencyId.value] || null);

watch(selectedAgencyId, () => {
    shareMessage.value = '';
    shareError.value = '';
    checkoutOpen.value = false;
    npsOpen.value = false;
    actionMenuOpen.value = false;
    checkoutObservation.value = selectedCheckout.value?.observacion || '';
    checkoutMessage.value = '';
    checkoutError.value = '';
    npsUrl.value = '';
    npsMessage.value = '';
    npsError.value = '';
});

checkoutObservation.value = selectedCheckout.value?.observacion || '';

function toggleCheckout() {
    checkoutOpen.value = !checkoutOpen.value;
    npsOpen.value = false;
    actionMenuOpen.value = false;
    checkoutObservation.value = selectedCheckout.value?.observacion || '';
    checkoutMessage.value = '';
    checkoutError.value = '';
}

function toggleNps() {
    npsOpen.value = !npsOpen.value;
    checkoutOpen.value = false;
    actionMenuOpen.value = false;
    npsMessage.value = '';
    npsError.value = '';
}

function closeActionMenu() {
    actionMenuOpen.value = false;
}

onMounted(() => document.addEventListener('click', closeActionMenu));
onBeforeUnmount(() => document.removeEventListener('click', closeActionMenu));

async function saveCheckout() {
    if (!checkoutObservation.value.trim()) {
        checkoutError.value = 'Ingresa una observación para guardar el checkout.';
        return;
    }

    checkoutLoading.value = true;
    checkoutMessage.value = '';
    checkoutError.value = '';

    try {
        const response = await axios.post(route('promotoria.stats.checkout'), {
            agency_id: selectedAgencyId.value,
            observacion: checkoutObservation.value.trim(),
        });

        checkoutByAgency.value = {
            ...checkoutByAgency.value,
            [selectedAgencyId.value]: response.data.checkout,
        };
        checkoutObservation.value = response.data.checkout.observacion || '';
        checkoutMessage.value = response.data.message || 'Checkout guardado correctamente.';
        checkoutOpen.value = false;
    } catch (error) {
        checkoutError.value = error.response?.data?.message || 'No se pudo guardar el checkout.';
    } finally {
        checkoutLoading.value = false;
    }
}

async function generateNpsUrl() {
    if (!props.npsQuestionType?.id || !agencyStats.value?.agency_visit_id) {
        npsError.value = 'No existe un tipo NPS activo o una visita válida para esta agencia.';
        return;
    }

    npsLoading.value = true;
    npsUrl.value = '';
    npsMessage.value = '';
    npsError.value = '';

    try {
        const response = await axios.post(route('promotoria.stats.nps-attempt'), {
            question_type_id: props.npsQuestionType.id,
            agency_visit_id: agencyStats.value.agency_visit_id,
        });

        npsUrl.value = response.data.url;
        npsMessage.value = 'Enlace NPS generado correctamente.';
    } catch (error) {
        npsError.value = error.response?.data?.message || 'No se pudo generar el enlace NPS.';
    } finally {
        npsLoading.value = false;
    }
}

async function copyNpsUrl() {
    if (!npsUrl.value) return;

    try {
        await navigator.clipboard.writeText(npsUrl.value);
        npsMessage.value = 'Enlace copiado.';
        npsError.value = '';
    } catch (error) {
        npsError.value = 'No se pudo copiar el enlace.';
    }
}

async function shareNpsUrl() {
    if (!npsUrl.value) return;

    if (!navigator.share) {
        await copyNpsUrl();
        return;
    }

    try {
        await navigator.share({
            title: props.npsQuestionType?.name || 'Encuesta NPS',
            text: `Encuesta de satisfacción - ${agencyDisplayName.value}`,
            url: npsUrl.value,
        });
        npsMessage.value = 'Enlace compartido.';
        npsError.value = '';
    } catch (error) {
        if (error?.name !== 'AbortError') {
            npsError.value = 'No se pudo compartir el enlace.';
        }
    }
}

function formatNumber(value) {
    return Number(value || 0).toLocaleString('es-EC', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function formatPercent(value) {
    return `${formatNumber(value)}%`;
}

function formatInteger(value) {
    return Number(value || 0).toLocaleString('es-EC', {
        maximumFractionDigits: 0,
    });
}

function categoryVisual(category) {
    const visuals = {
        ASISTENCIAS: { label: 'Asistencias', icon: faHeartPulse, bubble: 'rose' },
        SEGUROS: { label: 'Seguros', icon: faShieldHalved, bubble: 'orange' },
        'ASISTENCIA EXEQUIAL': { label: 'Exequial', icon: faUmbrella, bubble: 'purple' },
    };

    return visuals[category] || { label: category, icon: faChartLine, bubble: 'blue' };
}

async function shareAgencyStats() {
    if (!agencyStatsCard.value || !agencyStats.value || isSharing.value) return;

    isSharing.value = true;
    shareMessage.value = '';
    shareError.value = '';

    try {
        agencyStatsCard.value.classList.add('is-exporting');

        const blob = await toBlob(agencyStatsCard.value, {
            cacheBust: true,
            pixelRatio: 2,
            backgroundColor: '#ffffff',
        });

        if (!blob) throw new Error('No se pudo generar la imagen.');

        const filename = `estadistica-${slugify(agencyDisplayName.value)}-${agencyStats.value.month_label || 'mes'}.png`;
        const file = new File([blob], filename, { type: 'image/png' });

        if (navigator.canShare?.({ files: [file] })) {
            await navigator.share({
                title: `Estadística ${agencyDisplayName.value}`,
                text: `Resumen de cumplimiento ${agencyDisplayName.value}`,
                files: [file],
            });
            shareMessage.value = 'Imagen compartida.';
            return;
        }

        downloadBlob(blob, filename);
        shareMessage.value = 'Tu navegador no permite compartir archivos. Se descargó la imagen.';
    } catch (error) {
        shareError.value = 'No se pudo compartir la imagen. Intenta nuevamente.';
    } finally {
        agencyStatsCard.value?.classList.remove('is-exporting');
        isSharing.value = false;
    }
}

function downloadBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

function slugify(value) {
    return String(value || 'agencia')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '') || 'agencia';
}
</script>

<template>
    <Head title="Estadísticas de Promotoría" />

    <AuthenticatedLayout>
        <div class="agencyStatsPage">
            <div v-if="agencyStats" ref="agencyStatsCard" class="agencyStatsCard">
                <div class="agencyStatsTop">
                    <div class="agencyTitleGroup">
                        <div class="agencySelectorGroup">
                            <select v-model="selectedAgencyId" class="agencySelector">
                                <option
                                    v-for="agency in agencyStatsList"
                                    :key="agency.agency_id"
                                    :value="agency.agency_id"
                                >
                                    {{ agency.agency_name || `Agencia ${agency.agency_code}` }}
                                </option>
                            </select>
                            <h2 class="agencyNameExport">{{ agencyDisplayName }}</h2>
                            <p>Metas alcanzadas · {{ agencyStats.month_label }}</p>
                        </div>
                    </div>

                    <div class="headerActions" @click.stop>
                        <button
                            type="button"
                            :class="['settingsButton', { active: actionMenuOpen || checkoutOpen || npsOpen }]"
                            title="Acciones"
                            aria-label="Abrir acciones"
                            :aria-expanded="actionMenuOpen"
                            @click="actionMenuOpen = !actionMenuOpen"
                        >
                            <FontAwesomeIcon :icon="faGear" />
                        </button>

                        <div v-if="actionMenuOpen" class="actionDropdown">
                            <button
                                type="button"
                                :disabled="checkoutLoading || !selectedCheckout"
                                :title="selectedCheckout ? 'Checkout' : 'No existe una marcación para esta agencia'"
                                @click="toggleCheckout"
                            >
                                <span class="dropdownIcon checkout"><FontAwesomeIcon :icon="faDoorOpen" /></span>
                                <span>Checkout</span>
                            </button>
                            <button
                                type="button"
                                :disabled="npsLoading || !npsQuestionType || !agencyStats.agency_visit_id"
                                title="Encuesta NPS"
                                @click="toggleNps"
                            >
                                <span class="dropdownIcon nps"><FontAwesomeIcon :icon="faQrcode" /></span>
                                <span>NPS</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="checkoutOpen" class="actionPopup checkoutPanel">
                    <div class="popupTitle">
                        <FontAwesomeIcon :icon="faDoorOpen" />
                        <strong>{{ selectedCheckout?.hora_salida ? 'Editar salida' : 'Registrar checkout' }}</strong>
                    </div>
                    <label for="agency-checkout-observation">Observación de esta promotoría</label>
                    <textarea
                        id="agency-checkout-observation"
                        v-model="checkoutObservation"
                        rows="3"
                        maxlength="1000"
                        placeholder="Escribe una observación"
                    ></textarea>
                    <button type="button" :disabled="checkoutLoading" @click="saveCheckout">
                        {{ checkoutLoading ? 'Guardando...' : 'Guardar checkout' }}
                    </button>
                    <p v-if="selectedCheckout?.hora_salida" class="checkoutTime">
                        Hora de salida: {{ selectedCheckout.hora_salida }}
                    </p>
                </div>
                <p v-if="checkoutMessage" class="checkoutFeedback success">{{ checkoutMessage }}</p>
                <p v-if="checkoutError" class="checkoutFeedback error">{{ checkoutError }}</p>

                <div v-if="npsOpen" class="actionPopup npsBlock">
                    <div class="popupTitle">
                        <FontAwesomeIcon :icon="faLink" />
                        <strong>Encuesta NPS</strong>
                    </div>
                    <p>Genera un enlace único para la visita seleccionada.</p>

                    <button
                        type="button"
                        class="generateNpsButton"
                        :disabled="npsLoading || !npsQuestionType || !agencyStats.agency_visit_id"
                        @click="generateNpsUrl"
                    >
                        {{ npsLoading ? 'Generando...' : 'Generar NPS' }}
                    </button>

                    <div v-if="npsUrl" class="npsUrlPanel">
                        <a :href="npsUrl" target="_blank" rel="noopener noreferrer">{{ npsUrl }}</a>
                        <div class="npsUrlActions">
                            <button type="button" title="Copiar enlace" aria-label="Copiar enlace" @click="copyNpsUrl">
                                <FontAwesomeIcon :icon="faCopy" />
                            </button>
                            <button type="button" title="Compartir enlace" aria-label="Compartir enlace" @click="shareNpsUrl">
                                <FontAwesomeIcon :icon="faShareNodes" />
                            </button>
                            <a :href="npsUrl" target="_blank" rel="noopener noreferrer" title="Abrir enlace" aria-label="Abrir enlace">
                                <FontAwesomeIcon :icon="faExternalLinkAlt" />
                            </a>
                        </div>
                    </div>

                    <p v-if="npsMessage" class="npsFeedback success">{{ npsMessage }}</p>
                    <p v-if="npsError" class="npsFeedback error">{{ npsError }}</p>
                </div>

                <div class="agencyDivider"></div>

                <section class="overallBlock">
                    <p class="sectionLabel">Cumplimiento general</p>
                    <div :class="['overallPercent', goalStatus]">
                        {{ formatPercent(overallPercent) }}
                    </div>
                    <p class="goalText">Meta ≥ 100%</p>
                    <div class="progressTrack">
                        <div :class="['progressFill', goalStatus]" :style="{ width: progressWidth }"></div>
                    </div>
                    <div class="progressLabels">
                        <span>0%</span>
                        <span>50%</span>
                        <span>100%</span>
                    </div>
                </section>

                <div class="agencyDivider"></div>

                <section class="metricGrid">
                    <div class="metricItem">
                        <div class="metricIcon blue"><FontAwesomeIcon :icon="faBullseye" /></div>
                        <div><p>Meta total</p><strong>{{ formatInteger(agencyStats.totals.meta) }}</strong></div>
                    </div>
                    <div class="metricItem">
                        <div class="metricIcon green"><FontAwesomeIcon :icon="faCheck" /></div>
                        <div><p>Alcanzado</p><strong class="greenText">{{ formatInteger(agencyStats.totals.compliance) }}</strong></div>
                    </div>
                    <div class="metricItem">
                        <div class="metricIcon purple"><FontAwesomeIcon :icon="faChartLine" /></div>
                        <div><p>Peso BSC</p><strong class="purpleText">{{ formatNumber(agencyStats.totals.bsc_weight) }}</strong></div>
                    </div>
                </section>

                <div class="agencyDivider"></div>

                <section class="categoriesBlock">
                    <h3>Categorías</h3>
                    <div v-if="agencyStats.rows?.length" class="categoryList">
                        <div v-for="row in agencyStats.rows" :key="row.category" class="categoryRow">
                            <span class="statusDot danger"></span>
                            <div :class="['categoryBubble', categoryVisual(row.category).bubble]">
                                <FontAwesomeIcon :icon="categoryVisual(row.category).icon" />
                            </div>
                            <div class="categoryName">
                                <strong>{{ categoryVisual(row.category).label }}</strong>
                                <small>Meta {{ formatInteger(row.meta) }}</small>
                            </div>
                            <span class="categoryPercent">{{ formatPercent(row.compliance_percent) }}</span>
                            <strong class="categoryCount">{{ formatInteger(row.compliance) }}</strong>
                            <FontAwesomeIcon :icon="faChevronRight" class="categoryChevron" />
                        </div>
                    </div>
                    <p v-else class="agencyStatsEmpty">
                        No hay producción finalizada para esta agencia en el mes actual.
                    </p>
                </section>

                <div class="agencyDivider"></div>

                <section class="lastCommentBlock">
                    <h3>Comentarios última visita </h3>
                    <p v-if="agencyStats.last_comment" class="lastCommentText">
                        {{ agencyStats.last_comment }}
                    </p>
                    <p v-else class="lastCommentEmpty">
                        No hay comentarios registrados de su última visita para esta agencia.
                    </p>
                </section>

                <div class="agencyDivider"></div>

                <button type="button" class="shareStatsButton" :disabled="isSharing" @click="shareAgencyStats">
                    <FontAwesomeIcon :icon="faShareNodes" />
                    {{ isSharing ? 'Generando imagen...' : 'Compartir estadística' }}
                </button>
                <p v-if="shareMessage" class="shareFeedback success">{{ shareMessage }}</p>
                <p v-if="shareError" class="shareFeedback error">{{ shareError }}</p>

                <button type="button" class="cardReturnButton" @click="router.visit(route('marcar'))">
                    Nueva marcación
                </button>
            </div>

            <div v-else class="emptyState">
                <h2>Sin agencias autorizadas</h2>
                <p>No tienes visitas asignadas a agencias durante el mes actual.</p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.agencyStatsPage { min-height: calc(100vh - 70px); padding: 14px; background: #f1f5f9; }
.agencyStatsCard { width: min(100%, 640px); margin: 0 auto; padding: 16px; border: 1px solid #e2e8f0; border-radius: 20px; background: #fff; color: #0f223a; text-align: left; box-shadow: 0 12px 32px rgba(15,34,58,.14); }
.agencyStatsTop,.agencyTitleGroup,.metricGrid,.metricItem,.categoryRow { display: flex; }
.agencyStatsTop { align-items: center; justify-content: space-between; gap: 10px; }
.headerActions { position: relative; display: flex; align-items: center; }
.settingsButton { width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; color: #64748b; font-size: 15px; transition: color .15s ease, background .15s ease, transform .15s ease; }
.settingsButton:hover,.settingsButton.active { background: #eef2f7; color: #334155; transform: rotate(20deg); }
.actionDropdown { position: absolute; top: calc(100% + 7px); right: 0; z-index: 20; width: 150px; padding: 6px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 12px 28px rgba(15,23,42,.16); }
.actionDropdown button { width: 100%; min-height: 40px; display: flex; align-items: center; gap: 9px; padding: 6px 8px; border: 0; border-radius: 8px; background: transparent; color: #334155; font-size: 13px; font-weight: 700; text-align: left; }
.actionDropdown button:hover:not(:disabled) { background: #f8fafc; }
.actionDropdown button:disabled { cursor: not-allowed; opacity: .4; }
.dropdownIcon { width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; }
.dropdownIcon.checkout { background: #fef3c7; color: #92400e; }
.dropdownIcon.nps { background: #ecfdf5; color: #047857; }
.actionPopup { margin-top: 12px; padding: 12px; border-radius: 12px; box-shadow: 0 8px 22px rgba(15,23,42,.10); }
.checkoutPanel { border: 1px solid #fcd34d; background: #fffbeb; }
.npsBlock { border: 1px solid #86efac; background: #f0fdf4; }
.popupTitle { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; color: #172b45; font-size: 14px; }
.checkoutPanel label { display: block; margin-bottom: 6px; color: #334155; font-size: 13px; font-weight: 800; }
.checkoutPanel textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 9px; resize: vertical; }
.checkoutPanel button { width: 100%; min-height: 38px; margin-top: 8px; border-radius: 9px; background: #0369a1; color: #fff; font-weight: 800; }
.checkoutTime,.checkoutFeedback { margin: 7px 0 0; text-align: center; font-size: 12px; font-weight: 700; }
.checkoutTime { color: #475569; }
.checkoutFeedback.success { color: #047857; }
.checkoutFeedback.error { color: #be123c; }
.agencyTitleGroup { min-width: 0; align-items: center; gap: 10px; flex: 1; }
.agencySelectorGroup { min-width: 0; flex: 1; }
.agencySelector { width: 100%; min-height: 40px; border: 1px solid #cbd5e1; border-radius: 10px; background: #fff; color: #10223c; font-size: 20px; line-height: 1.1; font-weight: 800; padding: 6px 34px 6px 10px; }
.agencySelectorGroup p { margin: 4px 0 0; color: #64748b; font-size: 12px; }
.agencyNameExport { display: none; margin: 0; color: #10223c; font-size: 28px; line-height: 1.05; font-weight: 800; }
.goalBadge { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; border-radius: 10px; font-size: 15px; font-weight: 800; white-space: nowrap; }
.goalBadge span,.statusDot { border-radius: 999px; display: inline-block; }
.goalBadge span { width: 10px; height: 10px; }
.goalBadge.danger { color: #dc1f4b; background: #fff1f3; border: 1px solid #fecdd3; }
.goalBadge.danger span,.statusDot.danger { background: #e11d48; }
.goalBadge.warm { color: #d97706; background: #fffbeb; border: 1px solid #fde68a; }
.goalBadge.warm span { background: #f59e0b; }
.goalBadge.success { color: #059669; background: #ecfdf5; border: 1px solid #a7f3d0; }
.goalBadge.success span { background: #059669; }
.agencyDivider { height: 1px; background: #e2e8f0; margin: 14px 0; }
.sectionLabel,.categoriesBlock h3 { margin: 0; color: #172b45; font-size: 18px; font-weight: 800; }
.overallPercent { margin-top: 6px; font-size: 48px; line-height: 1; font-weight: 900; }
.overallPercent.danger { color: #e11d48; }
.overallPercent.warm { color: #d97706; }
.overallPercent.success { color: #059669; }
.goalText { margin: 6px 0 14px; color: #64748b; font-size: 16px; font-weight: 500; }
.progressTrack { height: 14px; border-radius: 999px; background: #e9edf4; overflow: hidden; }
.progressFill { height: 100%; border-radius: 999px; }
.progressFill.danger { background: linear-gradient(90deg,#f43f5e,#e11d48); }
.progressFill.warm { background: linear-gradient(90deg,#fbbf24,#f59e0b); }
.progressFill.success { background: linear-gradient(90deg,#34d399,#059669); }
.progressLabels { display: flex; justify-content: space-between; margin-top: 8px; color: #64748b; font-size: 14px; }
.metricGrid { justify-content: space-between; gap: 10px; }
.metricItem { flex: 1; align-items: center; gap: 10px; min-width: 0; padding: 0 8px; border-right: 1px solid #e2e8f0; }
.metricItem:last-child { border-right: 0; }
.metricIcon,.categoryBubble { flex: 0 0 auto; border-radius: 999px; display: flex; align-items: center; justify-content: center; }
.metricIcon { width: 42px; height: 42px; font-size: 19px; }
.metricIcon.blue { color: #2563eb; background: #eff6ff; }
.metricIcon.green { color: #059669; background: #ecfdf5; }
.metricIcon.purple { color: #7c3aed; background: #f3e8ff; }
.metricItem p { margin: 0 0 4px; color: #64748b; font-size: 13px; }
.metricItem strong { color: #10223c; font-size: 24px; line-height: 1; }
.metricItem .greenText { color: #059669; }
.metricItem .purpleText { color: #7c3aed; }
.categoryList { margin-top: 10px; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; }
.categoryRow { align-items: center; gap: 10px; padding: 10px 12px; background: #fff; border-bottom: 1px solid #e2e8f0; }
.categoryRow:last-child { border-bottom: 0; }
.statusDot { width: 10px; height: 10px; }
.categoryBubble { width: 40px; height: 40px; font-size: 19px; }
.categoryBubble.rose { color: #e11d48; background: #ffe4e6; }
.categoryBubble.orange { color: #f97316; background: #ffedd5; }
.categoryBubble.purple { color: #7c3aed; background: #f3e8ff; }
.categoryBubble.blue { color: #2563eb; background: #eff6ff; }
.categoryName { flex: 1; min-width: 0; }
.categoryName strong { display: block; color: #10223c; font-size: 18px; }
.categoryName small { display: block; color: #64748b; margin-top: 1px; font-size: 11px; }
.categoryPercent { padding: 5px 8px; border-radius: 8px; color: #e11d48; background: #fff1f3; font-size: 14px; font-weight: 800; }
.categoryCount { min-width: 28px; text-align: right; color: #10223c; font-size: 18px; }
.categoryChevron { color: #94a3b8; font-size: 14px; }
.lastCommentBlock h3 { margin: 0 0 8px; color: #172b45; font-size: 18px; font-weight: 800; }
.lastCommentText,.lastCommentEmpty { margin: 0; padding: 12px; border-radius: 12px; font-size: 14px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.lastCommentText { border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; }
.lastCommentEmpty { border: 1px dashed #cbd5e1; background: #f8fafc; color: #64748b; font-style: italic; }
.npsBlock > p { margin: 0 0 10px; color: #64748b; font-size: 12px; }
.generateNpsButton { width: 100%; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 1px solid #86efac; border-radius: 12px; background: #ecfdf5; color: #047857; font-size: 14px; font-weight: 800; }
.generateNpsButton:disabled { cursor: not-allowed; opacity: .55; }
.npsUrlPanel { margin-top: 10px; padding: 10px; border: 1px solid #bfdbfe; border-radius: 12px; background: #eff6ff; }
.npsUrlPanel > a { display: block; color: #1d4ed8; font-size: 12px; font-weight: 700; overflow-wrap: anywhere; }
.npsUrlActions { display: grid; grid-template-columns: repeat(3,1fr); gap: 6px; margin-top: 9px; }
.npsUrlActions button,.npsUrlActions a { min-height: 36px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #bfdbfe; border-radius: 8px; background: #fff; color: #1d4ed8; font-size: 15px; }
.npsFeedback { margin: 8px 0 0; text-align: center; font-size: 12px; font-weight: 700; }
.npsFeedback.success { color: #047857; }
.npsFeedback.error { color: #be123c; }
.shareStatsButton,.cardReturnButton { width: 100%; display: inline-flex; align-items: center; justify-content: center; border-radius: 14px; font-weight: 800; }
.shareStatsButton { min-height: 44px; gap: 10px; border: 1px solid #bfdbfe; background: linear-gradient(135deg,#eff6ff,#dbeafe); color: #2563eb; font-size: 15px; }
.cardReturnButton { min-height: 40px; margin-top: 10px; border: 1px solid #e2e8f0; background: #f8fafc; color: #334155; font-size: 14px; }
.shareFeedback { margin: 10px 0 0; text-align: center; font-size: 13px; font-weight: 700; }
.shareFeedback.success { color: #059669; }
.shareFeedback.error { color: #e11d48; }
.agencyStatsEmpty { margin: 10px 0 0; font-size: 12px; opacity: .85; }
.emptyState { max-width: 640px; margin: 40px auto; padding: 28px; border-radius: 18px; background: #fff; text-align: center; color: #334155; }
.is-exporting .agencySelector { display: none; }
.is-exporting .agencyNameExport { display: block; }
.is-exporting .shareStatsButton,.is-exporting .cardReturnButton,.is-exporting .shareFeedback,.is-exporting .headerActions,.is-exporting .actionPopup,.is-exporting .checkoutTime,.is-exporting .checkoutFeedback { display: none; }

@media (max-width: 720px) {
    .agencyStatsPage { padding: 10px; }
    .agencyStatsCard { padding: 12px; border-radius: 16px; }
    .agencyStatsTop { align-items: flex-start; gap: 8px; }
    .headerActions { justify-content: flex-end; }
    .agencyTitleGroup { flex: 1; }
    .agencySelector { min-height: 36px; font-size: 17px; padding-top: 4px; padding-bottom: 4px; }
    .agencySelectorGroup p { font-size: 10px; line-height: 1.25; }
    .agencyNameExport { font-size: 21px; }
    .goalBadge { justify-content: center; padding: 6px 10px; font-size: 13px; }
    .agencyDivider { margin: 10px 0; }
    .sectionLabel,.categoriesBlock h3 { font-size: 15px; }
    .overallPercent { font-size: 36px; }
    .goalText { font-size: 13px; margin: 4px 0 10px; }
    .progressTrack { height: 10px; }
    .progressLabels { font-size: 11px; margin-top: 5px; }
    .metricGrid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 6px; }
    .metricItem { flex-direction: column; align-items: center; gap: 5px; border: 0; padding: 7px 4px; border-radius: 12px; background: #f8fafc; text-align: center; }
    .metricIcon { width: 30px; height: 30px; font-size: 14px; }
    .metricItem p { font-size: 10px; margin: 0; }
    .metricItem strong { font-size: 18px; }
    .categoryList { margin-top: 7px; border-radius: 12px; }
    .categoryRow { gap: 7px; padding: 8px; }
    .statusDot { width: 8px; height: 8px; }
    .categoryBubble { width: 32px; height: 32px; font-size: 15px; }
    .categoryName strong,.categoryCount { font-size: 14px; }
    .categoryName small { font-size: 9px; }
    .categoryPercent { font-size: 12px; padding: 4px 6px; }
    .categoryChevron { display: none; }
    .lastCommentBlock h3 { font-size: 15px; }
    .lastCommentText,.lastCommentEmpty { padding: 10px; font-size: 12px; }
    .npsUrlActions { grid-template-columns: repeat(3,1fr); }
    .shareStatsButton { min-height: 38px; font-size: 13px; }
    .shareFeedback { font-size: 11px; margin-top: 6px; }
}
</style>
