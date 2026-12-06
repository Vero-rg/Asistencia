<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ElMessage } from 'element-plus';
import {
    ArrowLeft,
    ArrowRight,
    CircleCheck,
    Clock,
    CoffeeCup,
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

const state = ref(null);
const loading = ref(true);
const saving = ref(null);
const dialogVisible = ref(false);
const now = ref(new Date());
const serverOffset = ref(0);
let ticker = null;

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

function stepIcon(key) {
    return ACTION_META[key]?.icon ?? Clock;
}

function stepTime(step) {
    return step.time ?? 'Pendiente';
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

async function open() {
    dialogVisible.value = true;

    if (!state.value) {
        loading.value = true;
    }

    await loadState();
}

async function register(event) {
    saving.value = event;

    try {
        const response = await sendJson(props.storeUrl, { event });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo guardar el registro.'));

            return;
        }

        state.value = response.data;
        applyState(response.data);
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

onMounted(() => {
    loadState(true);

    ticker = window.setInterval(() => {
        now.value = new Date();
    }, 1000);
});

onBeforeUnmount(() => {
    window.clearInterval(ticker);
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
            }"
            :disabled="loading"
            :aria-label="triggerLabel"
            :title="triggerLabel"
            @click="open"
        >
            <el-icon :size="16">
                <CircleCheck v-if="state && isComplete" />
                <Timer v-else />
            </el-icon>

            <span class="clock-trigger__text">{{ loading ? 'Cargando…' : triggerLabel }}</span>

            <span v-if="hasPendingAction" class="clock-trigger__dot" aria-hidden="true"></span>
        </button>

        <el-dialog
            v-model="dialogVisible"
            title="Registrar asistencia"
            class="clock-dialog"
            width="min(540px, 94vw)"
            append-to-body
            @open="loadState"
        >
            <div v-if="state" class="clock-panel">
                <section class="clock-hero">
                    <p class="clock-hero__date">{{ state.today_label }}</p>
                    <p class="clock-hero__time">{{ clockLabel }}</p>

                    <div class="clock-hero__chips">
                        <span class="chip">
                            <el-icon :size="13"><Clock /></el-icon>
                            {{ scheduleLabel }}
                        </span>

                        <span v-if="record.status_label" class="chip">{{ record.status_label }}</span>

                        <span v-if="elapsedLabel" class="chip chip--live">
                            <span class="chip__pulse"></span>
                            En jornada · {{ elapsedLabel }}
                        </span>
                    </div>
                </section>

                <div v-if="actions.length" class="actions">
                    <button
                        v-for="action in actions"
                        :key="action.value"
                        type="button"
                        class="action"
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

                        <el-icon class="action__arrow" :size="16">
                            <CircleCheck v-if="saving === action.value" />
                            <ArrowRight v-else />
                        </el-icon>
                    </button>
                </div>

                <div v-else class="completed">
                    <span class="completed__icon">
                        <el-icon :size="20"><CircleCheck /></el-icon>
                    </span>

                    <div>
                        <p class="completed__title">Jornada completada</p>
                        <p class="completed__text">
                            Tu registro de hoy quedó cerrado con salida a las
                            {{ record.check_out }}. Nos vemos mañana.
                        </p>
                    </div>
                </div>

                <div class="history">
                    <p class="history__title">
                        Historial de hoy
                        <span class="history__count">{{ completedSteps }} / {{ steps.length }}</span>
                    </p>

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
                                <el-icon :size="16"><component :is="stepIcon(step.key)" /></el-icon>
                            </span>

                            <span class="step__body">
                                <span class="step__label">{{ step.label }}</span>
                                <span class="step__desc">{{ step.description }}</span>
                            </span>

                            <span class="step__time">{{ stepTime(step) }}</span>
                        </li>
                    </ol>
                </div>

                <p class="clock-hint">
                    Las horas se guardan con la hora del servidor y quedan ligadas a tu cuenta.
                </p>
            </div>

            <el-empty v-else :image-size="70" description="No se pudo cargar tu registro de hoy.">
                <el-button type="primary" :loading="loading" @click="loadState">Reintentar</el-button>
            </el-empty>
        </el-dialog>
    </div>
</template>

<style>
/* El diálogo vive en <body>, por eso el límite de alto se declara sin scope. */
.clock-dialog {
    display: flex;
    flex-direction: column;
    max-height: calc(100dvh - 32px);
    margin: 16px auto;
}

.clock-dialog .el-dialog__body {
    overflow-y: auto;
}
</style>

<style scoped>
.clock-trigger {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 9px;
    height: 42px;
    padding: 0 18px;
    border: 0;
    border-radius: 13px;
    background: linear-gradient(135deg, #4338ca, #4f46e5 45%, #7c3aed);
    color: #fff;
    font-size: 0.85rem;
    font-weight: 700;
    letter-spacing: 0.01em;
    line-height: 1;
    cursor: pointer;
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.18) inset,
        0 12px 26px -12px rgba(79, 70, 229, 0.85),
        0 2px 6px -2px rgba(49, 46, 129, 0.6);
    transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
}

.clock-trigger::before {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.22), transparent 55%);
    pointer-events: none;
}

.clock-trigger:hover:not(:disabled) {
    transform: translateY(-2px);
    filter: brightness(1.06);
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.24) inset,
        0 18px 32px -14px rgba(79, 70, 229, 0.95),
        0 3px 8px -3px rgba(49, 46, 129, 0.65);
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
    opacity: 0.7;
    box-shadow: none;
}

.clock-trigger--done {
    background: linear-gradient(135deg, #047857, #059669 60%, #10b981);
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.18) inset,
        0 12px 26px -14px rgba(5, 150, 105, 0.9);
}

.clock-trigger__dot {
    position: absolute;
    top: 4px;
    right: 5px;
    width: 8px;
    height: 8px;
    border-radius: 999px;
    background: #fde047;
    box-shadow: 0 0 0 2px rgba(30, 27, 75, 0.45);
    animation: dot-pulse 2s ease-in-out infinite;
}

@keyframes dot-pulse {
    0%,
    100% {
        opacity: 1;
    }

    50% {
        opacity: 0.45;
    }
}

.clock-trigger--pending::after {
    content: '';
    position: absolute;
    inset: -3px;
    border-radius: 16px;
    border: 2px solid rgba(129, 140, 248, 0.6);
    pointer-events: none;
    animation: ring-pulse 2.6s ease-out infinite;
}

@keyframes ring-pulse {
    0% {
        opacity: 0.7;
        transform: scale(1);
    }

    65% {
        opacity: 0;
        transform: scale(1.14);
    }

    100% {
        opacity: 0;
        transform: scale(1.14);
    }
}

.clock-panel {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

/* Encabezado con reloj */
.clock-hero {
    position: relative;
    overflow: hidden;
    padding: 16px 18px;
    border-radius: 18px;
    background: linear-gradient(135deg, #0f172a, #312e81 58%, #4f46e5);
    color: #e0e7ff;
}

.clock-hero::after {
    content: '';
    position: absolute;
    top: -60px;
    right: -30px;
    width: 160px;
    height: 160px;
    border-radius: 999px;
    background: rgba(129, 140, 248, 0.35);
    filter: blur(38px);
}

.clock-hero__date {
    position: relative;
    margin: 0;
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.16em;
    text-transform: uppercase;
    color: #a5b4fc;
}

.clock-hero__time {
    position: relative;
    margin: 4px 0 10px;
    font-size: 2rem;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: #fff;
    font-variant-numeric: tabular-nums;
}

.clock-hero__chips {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.13);
    font-size: 0.68rem;
    font-weight: 500;
    color: #e0e7ff;
}

.chip--live {
    background: rgba(16, 185, 129, 0.22);
    color: #d1fae5;
}

.chip__pulse {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: #34d399;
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

/* Línea de tiempo */
.step {
    position: relative;
    display: grid;
    grid-template-columns: 34px minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    padding: 7px 0;
}

.step + .step::before {
    content: '';
    position: absolute;
    top: -7px;
    left: 16px;
    width: 2px;
    height: 14px;
    border-radius: 2px;
    background: #e2e8f0;
}

.step__marker {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 11px;
    background: #f1f5f9;
    color: #94a3b8;
    transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
}

.step__body {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.step__label {
    font-size: 0.84rem;
    font-weight: 600;
    color: #0f172a;
}

.step__desc {
    font-size: 0.72rem;
    color: #94a3b8;
}

.step__time {
    font-size: 0.78rem;
    font-weight: 600;
    color: #94a3b8;
    font-variant-numeric: tabular-nums;
}

.step--done .step__marker {
    background: #ecfdf5;
    color: #059669;
}

.step--done .step__time {
    color: #059669;
}

.step--next .step__marker {
    background: #eef2ff;
    color: #4f46e5;
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.12);
}

.step--next .step__time {
    color: #4f46e5;
}

/* Acciones disponibles */
.actions {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-top: 14px;
}

.action {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    background: #fff;
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease, background 0.15s ease;
}

/* La siguiente acción recomendada resalta sobre el resto. */
.action:first-child {
    border-color: #c7d2fe;
    background: linear-gradient(135deg, #eef2ff, #ffffff 72%);
    box-shadow: 0 14px 26px -26px rgba(79, 70, 229, 0.9);
}

.action:first-child .action__icon {
    background: linear-gradient(135deg, #4f46e5, #7c3aed);
    color: #fff;
    box-shadow: 0 8px 18px -12px rgba(79, 70, 229, 0.95);
}

.action:first-child .action__arrow {
    color: #4f46e5;
}

.action:hover:not(:disabled) {
    transform: translateY(-1px);
    border-color: #c7d2fe;
    background: #f8faff;
    box-shadow: 0 16px 28px -26px rgba(15, 23, 42, 0.7);
}

.action:first-child:hover:not(:disabled) {
    background: linear-gradient(135deg, #e0e7ff, #f8faff 72%);
}

.action:disabled {
    cursor: default;
    opacity: 0.6;
}

/* Historial del día */
.history {
    margin-top: 18px;
    padding-top: 14px;
    border-top: 1px solid #eef2f7;
}

.history__title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin: 0;
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #94a3b8;
}

.history__count {
    font-weight: 600;
    letter-spacing: 0.02em;
    color: #cbd5e1;
}

.steps {
    display: flex;
    flex-direction: column;
    margin: 8px 0 0;
    padding: 0;
    list-style: none;
}

.action__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #eef2ff;
    color: #4f46e5;
}

.action__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.action__text strong {
    font-size: 0.86rem;
    font-weight: 600;
    color: #0f172a;
}

.action__text span {
    font-size: 0.73rem;
    color: #94a3b8;
}

.action__arrow {
    margin-left: auto;
    flex-shrink: 0;
    color: #cbd5e1;
}

.completed {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    margin-top: 14px;
    padding: 14px;
    border: 1px solid #a7f3d0;
    border-radius: 14px;
    background: #ecfdf5;
}

.completed__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #d1fae5;
    color: #047857;
}

.completed__title {
    margin: 0;
    font-size: 0.86rem;
    font-weight: 600;
    color: #065f46;
}

.completed__text {
    margin: 2px 0 0;
    font-size: 0.75rem;
    color: #047857;
}

.clock-hint {
    margin: 12px 0 0;
    font-size: 0.7rem;
    color: #94a3b8;
    text-align: center;
}

@media (max-width: 640px) {
    .clock-trigger {
        padding: 0 10px;
    }

    .clock-trigger__text {
        display: none;
    }

    .clock-hero__time {
        font-size: 1.7rem;
    }
}
</style>
