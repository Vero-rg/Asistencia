<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ElMessage } from 'element-plus';
import {
    ArrowDown,
    ArrowLeft,
    ArrowRight,
    CircleCheck,
    Clock,
    CoffeeCup,
    Loading,
    SwitchButton,
    Timer,
} from '@element-plus/icons-vue';

import { errorMessage, fetchJson, sendJson } from './api';

const props = defineProps({
    stateUrl: {
        type: String,
        required: true,
    },
    storeUrl: {
        type: String,
        required: true,
    },
});

const ACTION_META = {
    check_in: { icon: Timer, label: 'Registrar entrada' },
    meal_out: { icon: CoffeeCup, label: 'Salida a comer' },
    meal_in: { icon: ArrowLeft, label: 'Entrada de comida' },
    check_out: { icon: SwitchButton, label: 'Salida de jornada' },
};

/** Etiquetas cortas para el resumen plegado del día. */
const STEP_SHORT_LABELS = {
    check_in: 'Entrada',
    meal_out: 'Comida',
    meal_in: 'Regreso',
    check_out: 'Salida',
};

const state = ref(null);
const loading = ref(true);
const saving = ref(null);
const dialogVisible = ref(false);
const summaryOpen = ref(false);
const now = ref(new Date());
const serverOffset = ref(0);
let ticker = null;

const location = ref(null);
let locationRequest = null;
const record = computed(() => state.value?.record ?? {});
const actions = computed(() => state.value?.actions ?? []);
const steps = computed(() => state.value?.steps ?? []);
const nextAction = computed(() => state.value?.next_action ?? null);
const isComplete = computed(() => Boolean(record.value.check_out));
const hasPendingAction = computed(() => actions.value.length > 0);
const completedSteps = computed(() => steps.value.filter((step) => step.time).length);

/**
 * Ticking clock aligned with the server so it never depends on the device timezone.
 */
const displayNow = computed(() => new Date(now.value.getTime() + serverOffset.value));

const clockLabel = computed(() =>
    displayNow.value.toLocaleTimeString('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    }),
);

const scheduleLabel = computed(() => {
    const schedule = state.value?.schedule;

    if (!schedule?.name) {
        return 'Sin horario asignado';
    }

    // Quien tiene horario y hoy no le toca trabajar ve su día de descanso.
    if (schedule.is_working_day === false) {
        return `${schedule.name} · Día de descanso`;
    }

    return schedule.time_range ? `${schedule.name} · ${schedule.time_range}` : schedule.name;
});

const elapsedLabel = computed(() => {
    const start = record.value.check_in;

    if (!start || record.value.check_out) {
        return null;
    }

    const [hours, minutes] = start.split(':').map(Number);
    const startedAt = new Date(displayNow.value);
    startedAt.setHours(hours, minutes, 0, 0);

    const total = Math.max(0, Math.floor((displayNow.value - startedAt) / 60000));
    const elapsedHours = Math.floor(total / 60);
    const elapsedMinutes = String(total % 60).padStart(2, '0');

    return elapsedHours > 0 ? `${elapsedHours} h ${elapsedMinutes} min` : `${elapsedMinutes} min`;
});

const triggerLabel = computed(() => {
    if (!state.value) {
        return 'Registrar asistencia';
    }

    if (isComplete.value) {
        return 'Jornada completada';
    }

    return ACTION_META[nextAction.value]?.label ?? 'Registrar asistencia';
});

/** Título del diálogo: la acción manda, el detalle del día queda plegado. */
const headTitle = computed(() => {
    if (!state.value) {
        return 'Registrar asistencia';
    }

    return isComplete.value ? 'Jornada completada' : 'Registrar asistencia';
});

const headHint = computed(() => state.value?.today_label ?? 'Consulta el estado de tu jornada de hoy.');

const doneSteps = computed(() => steps.value.filter((step) => step.time));

/** Línea corta del resumen: "Entrada 08:58 · Comida 14:00". */
const summaryLine = computed(() => {
    if (!doneSteps.value.length) {
        return 'Aún no registras nada hoy';
    }

    return doneSteps.value
        .map((step) => `${STEP_SHORT_LABELS[step.key] ?? step.label} ${step.time}`)
        .join(' · ');
});

const progress = computed(() =>
    steps.value.length ? Math.round((completedSteps.value / steps.value.length) * 100) : 0,
);

/** `null` quita el atributo: así el panel plegado no atrapa el foco. */
const panelInert = computed(() => (summaryOpen.value ? null : true));

function stepIcon(key) {
    return ACTION_META[key]?.icon ?? Clock;
}

function stepTime(step) {
    return step.time ?? '—';
}

async function loadState(silent = false) {
    const response = await fetchJson(props.stateUrl);

    loading.value = false;

    if (!response.ok) {
        if (!silent) {
            ElMessage.error(errorMessage(response, 'No se pudo cargar tu registro de asistencia.'));
        }

        return;
    }

    applyState(response.data);
}

/**
 * Store the payload and align the ticking clock with the server time.
 */
function applyState(data) {
    state.value = data;

    if (!data?.now) {
        return;
    }

    const [hours, minutes, seconds] = data.now.split(':').map(Number);
    const current = new Date();
    const clientSeconds = current.getHours() * 3600 + current.getMinutes() * 60 + current.getSeconds();
    let offset = hours * 3600 + minutes * 60 + seconds - clientSeconds;

    if (offset > 43200) {
        offset -= 86400;
    } else if (offset < -43200) {
        offset += 86400;
    }

    serverOffset.value = offset * 1000;
}

/**
 * Pide la ubicación del dispositivo para acompañar el registro.
 *
 * Es opcional: si el navegador la niega o no está disponible, el registro se
 * guarda igualmente sin ubicación. La petición se lanza al abrir el diálogo y
 * se reutiliza al pulsar la acción, para no esperar con el botón ocupado.
 */
function requestLocation() {
    if (locationRequest) {
        return locationRequest;
    }

    locationRequest = new Promise((resolve) => {
        if (!('geolocation' in navigator)) {
            resolve(null);

            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                location.value = {
                    lat: Number(position.coords.latitude.toFixed(7)),
                    lng: Number(position.coords.longitude.toFixed(7)),
                    accuracy: Math.round(position.coords.accuracy),
                };

                resolve(location.value);
            },
            () => resolve(null),
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
        );
    }).finally(() => {
        locationRequest = null;
    });

    return locationRequest;
}

async function open() {
    dialogVisible.value = true;
    location.value = null;

    if (!state.value) {
        loading.value = true;
    }

    await loadState();

    // Si el día ya cerró, se muestra el resumen completo de la jornada.
    summaryOpen.value = isComplete.value;

    if (actions.value.length) {
        requestLocation();
    }
}

async function register(event) {
    saving.value = event;

    try {
        const position = location.value ?? (await requestLocation());
        const response = await sendJson(props.storeUrl, {
            event,
            location: position ?? undefined,
        });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo guardar el registro.'));

            return;
        }

        state.value = response.data;
        applyState(response.data);

        // Al cerrar la jornada se abre el resumen para ver el día completo.
        if (response.data?.record?.check_out) {
            summaryOpen.value = true;
        }

        ElMessage.success(response.data?.message ?? 'Registro guardado.');

        window.dispatchEvent(
            new CustomEvent('attendance:registered', { detail: { record: response.data?.record ?? null } }),
        );
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        saving.value = null;
    }
}

/**
 * Relee el estado del día cuando la pestaña vuelve a estar visible: si en
 * incidencias se editaron o borraron registros de hoy, el botón se actualiza.
 */
function refreshFromServer() {
    if (document.hidden || saving.value) {
        return;
    }

    loadState(true);
}

onMounted(() => {
    loadState(true);

    ticker = window.setInterval(() => {
        now.value = new Date();
    }, 1000);

    document.addEventListener('visibilitychange', refreshFromServer);
    window.addEventListener('focus', refreshFromServer);
    window.addEventListener('attendance:changed', refreshFromServer);
});

onBeforeUnmount(() => {
    window.clearInterval(ticker);
    document.removeEventListener('visibilitychange', refreshFromServer);
    window.removeEventListener('focus', refreshFromServer);
    window.removeEventListener('attendance:changed', refreshFromServer);
});
</script>

<template>
    <div class="clock">
        <button
            type="button"
            class="clock-trigger"
            :class="{
                'clock-trigger--done': state && isComplete,
                'clock-trigger--pending': hasPendingAction,
                'clock-trigger--loading': loading,
            }"
            :disabled="loading"
            :aria-label="triggerLabel"
            :title="triggerLabel"
            @click="open"
        >
            <span class="clock-trigger__icon">
                <el-icon :size="16">
                    <Loading v-if="loading" class="is-loading" />
                    <CircleCheck v-else-if="state && isComplete" />
                    <Timer v-else />
                </el-icon>
            </span>

            <span class="clock-trigger__label">{{ loading ? 'Cargando…' : triggerLabel }}</span>

            <span v-if="!loading && (elapsedLabel || clockLabel)" class="clock-trigger__meta">
                {{ elapsedLabel ?? clockLabel }}
            </span>
        </button>

        <el-dialog
            v-model="dialogVisible"
            class="ios-dialog clock-dialog"
            width="min(520px, 94vw)"
            top="6vh"
            :close-on-click-modal="false"
            append-to-body
        >
            <template #header>
                <div class="ios-dialog-head">
                    <span class="ios-dialog-head__icon">
                        <el-icon :size="17">
                            <CircleCheck v-if="state && isComplete" />
                            <Timer v-else />
                        </el-icon>
                    </span>

                    <div class="ios-dialog-head__text">
                        <p class="ios-dialog-head__eyebrow">Asistencia</p>
                        <h2 class="ios-dialog-head__title">{{ headTitle }}</h2>
                        <p class="ios-dialog-head__hint">{{ headHint }}</p>
                    </div>
                </div>
            </template>

            <div v-if="state" class="clock-sheet">
                <!-- Primero lo único que importa: registrar. -->
                <div v-if="actions.length" class="action-group" role="group" aria-label="Acciones disponibles">
                    <button
                        v-for="(action, index) in actions"
                        :key="action.value"
                        type="button"
                        class="action"
                        :class="{ 'action--primary': index === 0 }"
                        :disabled="saving !== null"
                        @click="register(action.value)"
                    >
                        <span class="action__icon">
                            <el-icon :size="18">
                                <component :is="stepIcon(action.value)" />
                            </el-icon>
                        </span>

                        <span class="action__text">
                            <strong>{{ action.label }}</strong>
                            <span>{{ action.description }}</span>
                        </span>

                        <el-icon v-if="saving === action.value" class="action__arrow is-loading" :size="15">
                            <Loading />
                        </el-icon>
                        <el-icon v-else class="action__arrow" :size="14">
                            <ArrowRight />
                        </el-icon>
                    </button>
                </div>

                <div v-else class="completed">
                    <span class="completed__icon">
                        <el-icon :size="19"><CircleCheck /></el-icon>
                    </span>

                    <div class="completed__body">
                        <p class="completed__title">Jornada completada</p>
                        <p class="completed__hint">
                            Cerraste el día a las {{ record.check_out ?? '—' }}. Nos vemos mañana.
                        </p>
                    </div>
                </div>

                <!-- Contexto mínimo: hora del servidor y tiempo en jornada. -->
                <p class="clock-meta">
                    <span class="clock-meta__clock">{{ clockLabel }}</span>
                    <span class="clock-meta__muted">hora del servidor</span>

                    <template v-if="elapsedLabel">
                        <span class="clock-meta__sep" aria-hidden="true">·</span>
                        <span class="clock-meta__live">
                            <span class="clock-meta__dot" aria-hidden="true"></span>
                            {{ elapsedLabel }} en jornada
                        </span>
                    </template>
                </p>

                <!-- Resumen del día: plegado para no competir con la acción. -->
                <section class="day">
                    <button
                        type="button"
                        class="day__toggle"
                        aria-controls="clock-day-panel"
                        :aria-expanded="summaryOpen"
                        @click="summaryOpen = !summaryOpen"
                    >
                        <span class="day__ring" :style="{ '--p': progress }" aria-hidden="true">
                            <span class="day__ring-label">{{ completedSteps }}/{{ steps.length }}</span>
                        </span>

                        <span class="day__text">
                            <strong>Tu día</strong>
                            <span>{{ summaryLine }}</span>
                        </span>

                        <span class="day__action">
                            {{ summaryOpen ? 'Ocultar' : 'Ver detalle' }}
                            <el-icon class="day__chevron" :class="{ 'is-open': summaryOpen }" :size="13">
                                <ArrowDown />
                            </el-icon>
                        </span>
                    </button>

                    <div
                        id="clock-day-panel"
                        class="day__panel"
                        :class="{ 'is-open': summaryOpen }"
                        :inert="panelInert"
                    >
                        <div class="day__panel-inner">
                            <ol class="steps">
                                <li
                                    v-for="step in steps"
                                    :key="step.key"
                                    class="step"
                                    :class="{
                                        'step--done': step.time,
                                        'step--next': !step.time && step.key === nextAction,
                                    }"
                                >
                                    <span class="step__marker">
                                        <el-icon :size="14"><component :is="stepIcon(step.key)" /></el-icon>
                                    </span>

                                    <span class="step__label">{{ step.label }}</span>
                                    <span class="step__time">{{ stepTime(step) }}</span>
                                </li>
                            </ol>

                            <p class="day__schedule">
                                <el-icon :size="13"><Clock /></el-icon>
                                <span class="day__schedule-text">{{ scheduleLabel }}</span>
                                <span v-if="record.status_label" class="ios-chip">{{ record.status_label }}</span>
                            </p>
                        </div>
                    </div>
                </section>
            </div>

            <el-empty v-else :image-size="70" description="No se pudo cargar tu registro de hoy.">
                <el-button type="primary" :loading="loading" @click="loadState">Reintentar</el-button>
            </el-empty>
        </el-dialog>
    </div>
</template>

<style>
/* El diálogo vive en <body>, por eso el ajuste de alto se declara sin scope. */
.clock-dialog {
    display: flex;
    flex-direction: column;
    max-height: calc(100dvh - 32px);
}

.clock-dialog .el-dialog__body {
    overflow-y: auto;
    overscroll-behavior: contain;
}
</style>

<style scoped>
.clock-trigger {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    height: 2.75rem;
    padding: 0 0.5rem 0 0.375rem;
    border: 0;
    border-radius: 0.9rem;
    background: linear-gradient(135deg, var(--ios-accent-deep), var(--ios-accent-to) 46%, var(--ios-violet));
    color: #fff;
    font-size: 0.82rem;
    font-weight: 700;
    letter-spacing: 0.01em;
    line-height: 1;
    white-space: nowrap;
    cursor: pointer;
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.16) inset,
        0 14px 28px -16px rgba(79, 70, 229, 0.9),
        0 2px 6px -3px rgba(49, 46, 129, 0.55);
    transition: transform 0.16s ease, box-shadow 0.16s ease, filter 0.16s ease;
}

.clock-trigger::before {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.2), transparent 58%);
    pointer-events: none;
}

/* Icono dentro de su propio chip para dar aire al botón. */
.clock-trigger__icon {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    flex: none;
    width: 2rem;
    height: 2rem;
    border-radius: 0.7rem;
    background: rgba(255, 255, 255, 0.18);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.3);
}

.clock-trigger__label {
    position: relative;
    white-space: nowrap;
}

/* Hora del servidor o tiempo transcurrido, según el estado del día. */
.clock-trigger__meta {
    position: relative;
    display: inline-flex;
    align-items: center;
    padding: 0.3rem 0.5rem;
    border-radius: 0.55rem;
    background: rgba(12, 12, 38, 0.28);
    box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.1);
    font-size: 0.72rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: rgba(255, 255, 255, 0.92);
}

.clock-trigger:hover:not(:disabled) {
    transform: translateY(-1px);
    filter: brightness(1.05);
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.22) inset,
        0 18px 32px -18px rgba(79, 70, 229, 0.95),
        0 3px 8px -4px rgba(49, 46, 129, 0.6);
}

.clock-trigger:active:not(:disabled) {
    transform: translateY(0);
}

.clock-trigger:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(129, 140, 248, 0.55);
}

.clock-trigger:disabled {
    cursor: default;
    opacity: 0.75;
    box-shadow: none;
}

.clock-trigger--loading .clock-trigger__label {
    opacity: 0.8;
}

.clock-trigger--done {
    background: linear-gradient(135deg, var(--ios-success-4), var(--ios-success-3) 60%, var(--ios-success));
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.18) inset,
        0 12px 26px -16px rgba(5, 150, 105, 0.9);
}

/* La acción pendiente respira alrededor del chip del icono. */
.clock-trigger--pending .clock-trigger__icon::after {
    content: '';
    position: absolute;
    inset: -3px;
    border-radius: 0.9rem;
    border: 2px solid rgba(199, 210, 254, 0.7);
    pointer-events: none;
    animation: ring-pulse 2.6s ease-out infinite;
}

@keyframes ring-pulse {
    0% {
        opacity: 0.75;
        transform: scale(1);
    }

    65% {
        opacity: 0;
        transform: scale(1.16);
    }

    100% {
        opacity: 0;
        transform: scale(1.16);
    }
}

.clock-sheet {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

/* ------------------------------------------------------------------ *
 * Acciones: lo primero que se ve y lo único con color.
 * ------------------------------------------------------------------ */

.action-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.action {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--ios-hairline);
    border-radius: 16px;
    background-color: var(--ios-srf-muted);
    text-align: left;
    cursor: pointer;
    transition:
        transform 0.16s ease,
        border-color 0.16s ease,
        background-color 0.16s ease,
        box-shadow 0.16s ease;
}

.action__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.125rem;
    height: 2.125rem;
    flex: none;
    border-radius: 0.7rem;
    background-color: var(--ios-srf-strong);
    color: var(--ios-text-3);
    transition: background-color 0.16s ease, color 0.16s ease;
}

.action__text {
    display: flex;
    flex-direction: column;
    gap: 1px;
    min-width: 0;
}

.action__text strong {
    font-size: 0.85rem;
    font-weight: 600;
    letter-spacing: -0.005em;
    color: var(--ios-text);
}

.action__text span {
    font-size: 0.74rem;
    color: var(--ios-text-muted);
}

.action__arrow {
    margin-left: auto;
    flex: none;
    color: var(--ios-text-ghost);
}

/* Acción recomendada: tarjeta limpia con acento índigo, sin bloques morados. */
.action--primary {
    border-color: var(--ios-tint-line);
    background-color: var(--ios-srf-solid);
    box-shadow: 0 12px 26px -24px rgba(49, 46, 129, 0.55);
}

.action--primary .action__icon {
    background-image: linear-gradient(160deg, var(--ios-accent-from), var(--ios-accent-to));
    color: #fff;
    box-shadow: 0 8px 16px -13px rgba(79, 70, 229, 0.9);
}

.action--primary .action__text strong {
    font-size: 0.91rem;
    font-weight: 650;
}

.action--primary .action__arrow {
    color: var(--ios-tint-fg);
}

.action:hover:not(:disabled) {
    border-color: var(--ios-tint-line);
    background-color: var(--ios-srf-solid);
}

.action:active:not(:disabled) {
    transform: scale(0.985);
}

.action:focus-visible {
    outline: 2px solid var(--ios-tint-bright);
    outline-offset: 2px;
}

.action:disabled {
    cursor: default;
    opacity: 0.6;
}

.completed {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border: 1px solid var(--ios-success-line);
    border-radius: 16px;
    background-color: var(--ios-success-soft);
}

.completed__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.125rem;
    height: 2.125rem;
    flex: none;
    border-radius: 0.7rem;
    background-color: var(--ios-success-soft-2);
    color: var(--ios-success-text);
}

.completed__title {
    margin: 0;
    font-size: 0.88rem;
    font-weight: 650;
    color: var(--ios-success-deep);
}

.completed__hint {
    margin: 2px 0 0;
    font-size: 0.75rem;
    color: var(--ios-success-text);
}

/* ------------------------------------------------------------------ *
 * Contexto mínimo bajo la acción.
 * ------------------------------------------------------------------ */

.clock-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin: -4px 0 0;
    padding: 0 2px;
    font-size: 0.72rem;
    color: var(--ios-text-faint);
}

.clock-meta__clock {
    font-weight: 650;
    letter-spacing: 0.01em;
    color: var(--ios-text-2);
    font-variant-numeric: tabular-nums;
}

.clock-meta__sep {
    color: var(--ios-text-ghost);
}

.clock-meta__live {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-weight: 600;
    color: var(--ios-success-text-2);
}

.clock-meta__dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background-color: var(--ios-success-2);
    animation: pulse 1.8s ease-in-out infinite;
}

@keyframes pulse {
    0%,
    100% {
        opacity: 1;
        transform: scale(1);
    }

    50% {
        opacity: 0.35;
        transform: scale(0.8);
    }
}

/* ------------------------------------------------------------------ *
 * Resumen del día: plegado por defecto.
 * ------------------------------------------------------------------ */

.day {
    overflow: hidden;
    border: 1px solid var(--ios-hairline);
    border-radius: 18px;
    background-color: var(--ios-srf-muted);
}

.day__toggle {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 10px 12px;
    border: 0;
    background-color: transparent;
    text-align: left;
    cursor: pointer;
    transition: background-color 0.16s ease;
}

.day__toggle:hover {
    background-color: var(--ios-srf-soft);
}

.day__toggle:focus-visible {
    outline: 2px solid var(--ios-tint-bright);
    outline-offset: -2px;
}

.day__ring {
    --p: 0;
    display: grid;
    place-items: center;
    width: 2.15rem;
    height: 2.15rem;
    flex: none;
    border-radius: 999px;
    background: conic-gradient(var(--ios-tint) calc(var(--p) * 1%), var(--ios-srf-strong) 0);
}

.day__ring::before {
    content: '';
    grid-area: 1 / 1;
    width: 1.62rem;
    height: 1.62rem;
    border-radius: 999px;
    background-color: var(--ios-srf-muted);
}

.day__ring-label {
    grid-area: 1 / 1;
    z-index: 1;
    font-size: 0.56rem;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--ios-text-2);
    font-variant-numeric: tabular-nums;
}

.day__text {
    display: flex;
    flex-direction: column;
    gap: 1px;
    min-width: 0;
}

.day__text strong {
    font-size: 0.82rem;
    font-weight: 650;
    color: var(--ios-text);
}

.day__text span {
    overflow: hidden;
    font-size: 0.74rem;
    color: var(--ios-text-muted);
    white-space: nowrap;
    text-overflow: ellipsis;
}

.day__action {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
    flex: none;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--ios-tint-fg);
}

.day__chevron {
    transition: transform 0.22s ease;
}

.day__chevron.is-open {
    transform: rotate(180deg);
}

.day__panel {
    display: grid;
    grid-template-rows: 0fr;
    transition: grid-template-rows 0.26s ease;
}

.day__panel.is-open {
    grid-template-rows: 1fr;
}

.day__panel-inner {
    min-height: 0;
    overflow: hidden;
}

.steps {
    margin: 0;
    padding: 0 12px 2px;
    list-style: none;
}

.step {
    display: grid;
    grid-template-columns: 1.6rem minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px;
    padding: 7px 0;
    border-top: 1px solid var(--ios-line-soft);
}

.step:first-child {
    border-top: 0;
}

.step__marker {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 0.55rem;
    background-color: var(--ios-srf-soft);
    color: var(--ios-text-ghost);
    transition: background-color 0.16s ease, color 0.16s ease;
}

.step__label {
    font-size: 0.78rem;
    font-weight: 550;
    color: var(--ios-text-3);
}

.step__time {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--ios-text-faint);
    font-variant-numeric: tabular-nums;
}

.step--done .step__marker {
    background-color: var(--ios-success-soft);
    color: var(--ios-success-text-2);
}

.step--done .step__label {
    color: var(--ios-text);
}

.step--done .step__time {
    color: var(--ios-success-text-2);
}

.step--next .step__marker {
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
}

.step--next .step__time {
    color: var(--ios-tint-fg);
}

.day__schedule {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin: 0;
    padding: 9px 12px 11px;
    border-top: 1px solid var(--ios-line-soft);
    font-size: 0.72rem;
    color: var(--ios-text-muted);
}

.day__schedule-text {
    min-width: 0;
}

@media (prefers-reduced-motion: reduce) {
    .action,
    .day__chevron {
        transition: none;
    }

    .clock-meta__dot {
        animation: none;
    }

    .day__panel {
        transition: none;
    }
}

@media (max-width: 640px) {
    .clock-trigger {
        gap: 0.35rem;
        padding: 0 0.375rem 0 0.3rem;
    }

    .clock-trigger__label {
        display: none;
    }

    /* En pantallas angostas la tarjeta del día se queda solo con el chevron. */
    .day__action {
        font-size: 0;
        gap: 0;
    }

    .day__toggle {
        padding: 9px 10px;
    }

    .steps {
        padding: 0 10px 2px;
    }

    .day__schedule {
        padding: 8px 10px 10px;
    }
}
</style>
