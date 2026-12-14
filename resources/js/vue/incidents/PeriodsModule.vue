<script setup>
import { computed, reactive, ref } from 'vue';
import { ElMessage } from 'element-plus';
import {
    ArrowRight,
    CircleCheck,
    EditPen,
    Money,
    Refresh,
    Setting,
    Van,
} from '@element-plus/icons-vue';

import { errorMessage, sendJson } from './api';

const props = defineProps({
    periods: {
        type: Array,
        default: () => [],
    },
    settings: {
        type: Object,
        required: true,
    },
    currentPeriodKey: {
        type: String,
        default: '',
    },
    today: {
        type: String,
        default: '',
    },
    settingsUrl: {
        type: String,
        required: true,
    },
    indexUrl: {
        type: String,
        required: true,
    },
});

const periodList = ref([...props.periods]);
const settingsState = ref({ ...props.settings });
const currentKey = ref(props.currentPeriodKey);
const saving = ref(false);
const configOpen = ref(false);

const form = reactive({
    frequency: props.settings.frequency,
    payment_weekday: props.settings.payment_weekday,
    tolerance_minutes: props.settings.tolerance_minutes ?? 10,
});

const STATUS_TYPES = {
    open: 'success',
    closed: 'info',
    upcoming: 'warning',
};

const orderedPeriods = computed(() => {
    // El servidor manda únicamente el periodo vigente: los anteriores ya no se listan.
    const current = periodList.value.filter((period) => period.is_current);
    const previous = periodList.value
        .filter((period) => !period.is_current)
        .sort((first, second) => second.start_date.localeCompare(first.start_date));

    return [...current, ...previous];
});

const currentPeriod = computed(
    () => periodList.value.find((period) => period.key === currentKey.value) ?? orderedPeriods.value[0] ?? null,
);

const frequencyHint = computed(
    () => settingsState.value.frequencies?.find((item) => item.value === form.frequency)?.description ?? '',
);

const frequencyDays = computed(
    () => settingsState.value.frequencies?.find((item) => item.value === form.frequency)?.days ?? null,
);

const frequencyOptions = computed(() =>
    (settingsState.value.frequencies ?? []).map((frequency) => ({
        label: frequency.label,
        value: frequency.value,
    })),
);

const weekdayOptions = computed(() => settingsState.value.payment_weekdays ?? []);

const toleranceSteps = [0, 5, 10, 15, 20, 30];

function bumpTolerance(step) {
    form.tolerance_minutes = Math.min(120, Math.max(0, Number(form.tolerance_minutes || 0) + step));
}

function clampTolerance() {
    form.tolerance_minutes = Math.min(120, Math.max(0, Math.round(Number(form.tolerance_minutes) || 0)));
}

const tolerancePreview = computed(() => {
    const tolerance = Math.max(0, Number(form.tolerance_minutes) || 0);

    return tolerance === 0
        ? { label: 'Cualquier retardo cuenta', over: true }
        : { label: `Hasta ${tolerance} min sin marca roja`, over: false };
});

function weekdayLabel(weekday) {
    return (
        settingsState.value.payment_weekdays?.find((item) => item.value === Number(weekday))?.label?.toLowerCase() ??
        ''
    );
}

function firstWeekdayAfter(isoDate, weekday) {
    const [year, month, day] = String(isoDate).split('-').map(Number);
    const cursor = new Date(year, month - 1, day, 12);

    for (let step = 0; step < 8; step++) {
        cursor.setDate(cursor.getDate() + 1);

        if (cursor.getDay() === Number(weekday) % 7) {
            return `${String(cursor.getDate()).padStart(2, '0')}/${String(cursor.getMonth() + 1).padStart(2, '0')}/${cursor.getFullYear()}`;
        }
    }

    return null;
}

const paymentPreview = computed(() => {
    const period = currentPeriod.value;
    const label = weekdayLabel(form.payment_weekday);

    if (!period) {
        return label ? `Se pagará el ${label}` : '';
    }

    if (form.frequency !== period.frequency) {
        return `Se pagará el ${label}`;
    }

    const date = firstWeekdayAfter(period.end_date, form.payment_weekday);

    return date ? `Pago el ${label} ${date}` : `Se pagará el ${label}`;
});

const settingsSummary = computed(
    () =>
        `${settingsState.value.frequency_label} · pago ${weekdayLabel(settingsState.value.payment_weekday)} · tolerancia ${toleranceLabel(settingsState.value.tolerance_minutes)}`,
);

function toleranceLabel(minutes) {
    const value = Math.max(0, Number(minutes) || 0);

    return value === 0 ? 'sin tolerancia' : `${value} min`;
}

function openConfig() {
    configOpen.value = true;
}

function handleConfigClosed() {
    form.frequency = settingsState.value.frequency;
    form.payment_weekday = settingsState.value.payment_weekday;
    form.tolerance_minutes = settingsState.value.tolerance_minutes ?? 10;
}

const isDirty = computed(
    () =>
        form.frequency !== settingsState.value.frequency ||
        form.payment_weekday !== settingsState.value.payment_weekday ||
        Number(form.tolerance_minutes) !== Number(settingsState.value.tolerance_minutes ?? 10),
);

async function save() {
    saving.value = true;

    try {
        const response = await sendJson(props.settingsUrl, 'PUT', {
            frequency: form.frequency,
            anchor_date: settingsState.value.anchor_date,
            payment_weekday: form.payment_weekday,
            tolerance_minutes: Number(form.tolerance_minutes) || 0,
        });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo guardar la configuración.'));

            return;
        }

        periodList.value = response.data.periods ?? periodList.value;
        settingsState.value = response.data.settings ?? settingsState.value;
        currentKey.value = response.data.currentPeriodKey ?? currentKey.value;

        form.frequency = settingsState.value.frequency;
        form.payment_weekday = settingsState.value.payment_weekday;
        form.tolerance_minutes = settingsState.value.tolerance_minutes ?? 10;
        configOpen.value = false;

        ElMessage.success(response.data.message ?? 'Configuración guardada.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        saving.value = false;
    }
}

function openPeriod(period) {
    window.location.href = period.url;
}

function shortDate(isoDate) {
    if (!isoDate) {
        return '';
    }

    const [, month, day] = String(isoDate).split('-');

    return `${day}/${month}`;
}
</script>

<template>
    <div class="periods-module">
        <section class="panel">
            <header class="panel__head">
                <div>
                    <h2 class="panel__title">Periodos de nómina</h2>
                    <p class="panel__hint">
                        Haz clic en el periodo para ver la asistencia de cada persona. Solo se muestra el periodo en
                        curso: los anteriores dejan de listarse y el siguiente aparece cuando inicia.
                    </p>
                </div>

                <button type="button" class="ios-button ios-button--secondary panel__config" @click="openConfig">
                    <span class="panel__config-icon">
                        <el-icon :size="15"><Setting /></el-icon>
                    </span>
                    <span class="panel__config-body">
                        <span class="panel__config-text">Configurar nómina</span>
                        <span class="panel__config-meta">{{ settingsSummary }}</span>
                    </span>
                </button>
            </header>

            <el-table
                :data="orderedPeriods"
                class="periods-table periods-table--clickable"
                row-key="key"
                stripe
                @row-click="openPeriod"
            >
                <el-table-column label="Periodo" min-width="260">
                    <template #default="{ row }">
                        <div class="period-cell">
                            <div>
                                <p class="cell-strong">{{ row.label }}</p>
                                <p class="cell-muted">{{ row.start_label }} — {{ row.end_label }} · {{ row.days }} días</p>
                            </div>
                            <el-tag v-if="row.is_current" type="primary" effect="light" round size="small">
                                Actual
                            </el-tag>
                        </div>
                    </template>
                </el-table-column>

                <el-table-column label="Fecha de pago" width="180">
                    <template #default="{ row }">
                        <p class="cell-strong">{{ row.payment_label }}</p>
                        <p class="cell-muted">{{ row.payment_weekday }}</p>
                    </template>
                </el-table-column>

                <el-table-column label="Estatus" width="140">
                    <template #default="{ row }">
                        <el-tag :type="STATUS_TYPES[row.status] ?? 'info'" effect="light" round>
                            {{ row.status_label }}
                        </el-tag>
                    </template>
                </el-table-column>

                <el-table-column label="Registros" width="120" align="center">
                    <template #default="{ row }">{{ row.attendance_count }}</template>
                </el-table-column>

                <el-table-column label="Incidencias" width="130" align="center">
                    <template #default="{ row }">{{ row.incidents_count }}</template>
                </el-table-column>

                <el-table-column width="56" align="right">
                    <template #default>
                        <span class="row-go">
                            <el-icon :size="15"><ArrowRight /></el-icon>
                        </span>
                    </template>
                </el-table-column>

                <template #empty>
                    <el-empty :image-size="80" description="Sin periodos configurados." />
                </template>
            </el-table>

            <div class="period-cards">
                <a
                    v-for="row in orderedPeriods"
                    :key="row.key"
                    class="period-card"
                    :class="{ 'period-card--current': row.is_current }"
                    :href="row.url"
                >
                    <div class="period-card__top">
                        <span class="period-card__label">{{ row.label }}</span>
                        <el-tag :type="STATUS_TYPES[row.status] ?? 'info'" effect="light" round size="small">
                            {{ row.status_label }}
                        </el-tag>
                    </div>

                    <p class="period-card__meta">
                        {{ row.start_label }} — {{ row.end_label }}
                        <span class="period-card__dot">·</span>
                        {{ row.days }} días
                    </p>

                    <div class="period-card__foot">
                        <span class="period-card__chip">
                            <el-icon :size="12"><Money /></el-icon>
                            {{ shortDate(row.payment_date) }}
                        </span>
                        <span class="period-card__chip">{{ row.attendance_count }} reg</span>
                        <span class="period-card__chip">{{ row.incidents_count }} incid</span>
                    </div>
                </a>

                <el-empty v-if="!orderedPeriods.length" :image-size="70" description="Sin periodos configurados." />
            </div>
        </section>

        <el-dialog
            v-model="configOpen"
            class="ios-dialog"
            width="min(600px, 94vw)"
            top="6vh"
            :close-on-click-modal="false"
            @closed="handleConfigClosed"
        >
            <template #header>
                <div class="ios-dialog-head">
                    <span class="ios-dialog-head__icon">
                        <el-icon :size="17"><Money /></el-icon>
                    </span>
                    <div class="ios-dialog-head__text">
                        <p class="ios-dialog-head__eyebrow">Nómina</p>
                        <h2 class="ios-dialog-head__title">Configuración de nómina</h2>
                        <p class="ios-dialog-head__hint">
                            Define cómo se cortan los periodos y cuándo se paga al personal.
                        </p>
                    </div>
                </div>
            </template>

            <div class="config">
                <section class="config__block">
                    <div class="config__block-head">
                        <p class="config__label">Frecuencia del periodo</p>
                        <span v-if="frequencyDays" class="ios-chip ios-chip--indigo">
                            {{ frequencyDays }} días por periodo
                        </span>
                    </div>

                    <el-segmented
                        v-model="form.frequency"
                        :options="frequencyOptions"
                        block
                        class="config__segmented"
                    />

                    <p class="config__hint">{{ frequencyHint }}</p>
                </section>

                <section class="config__block">
                    <div class="config__block-head">
                        <p class="config__label">Día de pago</p>
                        <span class="ios-chip">Solo informativo</span>
                    </div>

                    <div class="config__row">
                        <el-select v-model="form.payment_weekday" class="config__select">
                            <el-option
                                v-for="weekday in weekdayOptions"
                                :key="weekday.value"
                                :label="weekday.label"
                                :value="weekday.value"
                            />
                        </el-select>

                        <span class="config__pill config__pill--indigo">{{ paymentPreview }}</span>
                    </div>

                    <p class="config__hint">
                        El pago se programa para el primer
                        {{ weekdayLabel(form.payment_weekday) || 'día hábil' }} después del cierre del periodo. Este
                        dato es solo informativo: no cambia el corte del periodo ni el cálculo de horas, retardos o
                        incidencias.
                    </p>
                </section>

                <section class="config__block">
                    <p class="config__label">Tolerancia de retardos</p>

                    <div class="config__row">
                        <div class="ios-stepper">
                            <button
                                type="button"
                                class="ios-stepper__btn"
                                :disabled="form.tolerance_minutes <= 0"
                                aria-label="Restar 5 minutos"
                                @click="bumpTolerance(-5)"
                            >
                                −
                            </button>

                            <input
                                v-model.number="form.tolerance_minutes"
                                class="ios-field ios-stepper__value"
                                type="number"
                                min="0"
                                max="120"
                                step="1"
                                inputmode="numeric"
                                aria-label="Minutos de tolerancia"
                                @blur="clampTolerance"
                            />

                            <button
                                type="button"
                                class="ios-stepper__btn"
                                :disabled="form.tolerance_minutes >= 120"
                                aria-label="Sumar 5 minutos"
                                @click="bumpTolerance(5)"
                            >
                                +
                            </button>

                            <span class="config__unit">minutos</span>
                        </div>

                        <span
                            class="config__pill"
                            :class="tolerancePreview.over ? 'config__pill--danger' : 'config__pill--warning'"
                        >
                            {{ tolerancePreview.label }}
                        </span>
                    </div>

                    <div class="config__presets" role="group" aria-label="Tolerancias frecuentes">
                        <button
                            v-for="minutes in toleranceSteps"
                            :key="minutes"
                            type="button"
                            class="config__preset"
                            :class="{ 'config__preset--active': Number(form.tolerance_minutes) === minutes }"
                            @click="form.tolerance_minutes = minutes"
                        >
                            {{ minutes === 0 ? 'Sin tolerancia' : `${minutes} min` }}
                        </button>
                    </div>

                    <p class="config__hint">
                        Dentro de la tolerancia el retardo se marca en ámbar; al pasarla se marca en rojo con los
                        minutos exactos.
                    </p>
                </section>

                <p class="ios-note ios-note--info">
                    <el-icon :size="14"><Van /></el-icon>
                    <span>
                        Los periodos se cierran solos a las 23:59 del último día y el siguiente se abre a las 00:00.
                        No se crean periodos por adelantado.
                    </span>
                </p>

                <p v-if="isDirty" class="config__dirty">
                    <el-icon :size="14"><EditPen /></el-icon>
                    <span>Hay cambios sin guardar. Se aplican a todos los periodos al guardar.</span>
                </p>
            </div>

            <template #footer>
                <div class="ios-dialog__actions">
                    <button type="button" class="ios-button ios-button--secondary" @click="configOpen = false">
                        Cancelar
                    </button>

                    <button
                        type="button"
                        class="ios-button ios-button--primary"
                        :disabled="saving || !isDirty"
                        @click="save"
                    >
                        <el-icon v-if="saving" :size="15" class="config__spinner"><Refresh /></el-icon>
                        <el-icon v-else :size="15"><CircleCheck /></el-icon>
                        <span>{{ saving ? 'Guardando…' : 'Guardar cambios' }}</span>
                    </button>
                </div>
            </template>
        </el-dialog>
    </div>
</template>

<style scoped>
.periods-module {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

/* Configuración */
.config {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.config__block {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0.95rem 1rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 1.15rem;
    background-color: var(--ios-srf-tint);
}

.config__block-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.config__label {
    margin: 0;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ios-text-faint);
}

.config__hint {
    margin: 0;
    font-size: 0.74rem;
    line-height: 1.4;
    color: var(--ios-text-faint);
}

.config__row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.6rem;
}

.config__select {
    flex: 1 1 12rem;
    min-width: 0;
}

.config__unit {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--ios-text-3);
}

.config__pill {
    display: inline-flex;
    align-items: center;
    padding: 0.28rem 0.7rem;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 650;
    white-space: nowrap;
}

.config__pill--indigo {
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.config__pill--warning {
    background-color: var(--ios-warning-soft-2);
    color: var(--ios-warning-text);
}

.config__pill--danger {
    background-color: var(--ios-danger-soft-2);
    color: var(--ios-danger-text-3);
}

.config__presets {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.config__preset {
    padding: 0.35rem 0.7rem;
    border: 1px solid var(--ios-line);
    border-radius: 999px;
    background-color: var(--ios-srf-solid);
    font: inherit;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--ios-text-3);
    cursor: pointer;
    transition: border-color 0.16s ease, background-color 0.16s ease, color 0.16s ease;
}

.config__preset:hover {
    border-color: var(--ios-tint-line);
    color: var(--ios-tint-strong);
}

.config__preset--active {
    border-color: transparent;
    background-color: var(--ios-accent-to);
    color: #ffffff;
}

.config__dirty {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    margin: 0;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ios-warning-text-2);
}

.config__spinner {
    animation: config-spin 0.9s linear infinite;
}

@keyframes config-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Tabla */
.panel {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 20px;
    border: 1px solid var(--ios-card-line);
    border-radius: var(--ios-radius-card);
    background-color: var(--ios-surface);
    box-shadow: 0 24px 50px -38px rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(16px);
}

.panel__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.panel__head > div {
    flex: 1 1 200px;
    min-width: 0;
}

.panel__config {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    max-width: 100%;
    padding: 0.55rem 0.85rem;
    text-align: left;
    white-space: normal;
}

.panel__config-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.85rem;
    height: 1.85rem;
    flex-shrink: 0;
    border-radius: 0.65rem;
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.panel__config-body {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.panel__config-text {
    font-size: 0.82rem;
    font-weight: 650;
    color: var(--ios-text-deep);
}

.panel__config-meta {
    font-size: 0.7rem;
    font-weight: 500;
    color: var(--ios-text-faint);
}

.periods-table--clickable :deep(.el-table__row) {
    cursor: pointer;
}

.row-go {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    color: var(--ios-text-faint);
    transition: background 0.16s ease, color 0.16s ease, transform 0.16s ease;
}

.periods-table--clickable :deep(.el-table__row:hover) .row-go {
    background: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
    transform: translateX(2px);
}

/* Periodos como tarjetas (móvil) */
.period-cards {
    display: none;
    flex-direction: column;
    gap: 8px;
}

.period-card {
    display: block;
    padding: 10px 12px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 14px;
    background: var(--ios-srf-solid);
    text-decoration: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.period-card:active {
    border-color: var(--ios-tint-line);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.12);
}

.period-card--current {
    border-color: var(--ios-tint-line);
    background: linear-gradient(180deg, var(--ios-srf-tint) 0%, var(--ios-srf-solid) 100%);
}

.period-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.period-card__label {
    min-width: 0;
    font-size: 0.82rem;
    font-weight: 650;
    line-height: 1.25;
    color: var(--ios-text);
}

.period-card__meta {
    margin: 3px 0 0;
    font-size: 0.68rem;
    color: var(--ios-text-faint);
}

.period-card__dot {
    margin: 0 3px;
}

.period-card__foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
    margin-top: 7px;
}

.period-card__chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 7px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.64rem;
    font-weight: 600;
    color: var(--ios-text-3);
    white-space: nowrap;
}

.panel__title {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 650;
    color: var(--ios-text);
}

.panel__hint {
    margin: 2px 0 0;
    font-size: 0.76rem;
    color: var(--ios-text-faint);
}

.period-cell {
    display: flex;
    align-items: center;
    gap: 8px;
}

.cell-strong {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--ios-text);
}

.cell-muted {
    margin: 2px 0 0;
    font-size: 0.73rem;
    color: var(--ios-text-faint);
}

@media (max-width: 640px) {
    .panel {
        gap: 10px;
        padding: 14px;
        border-radius: 16px;
    }

    .panel__head {
        gap: 8px;
    }

    .panel__title {
        font-size: 0.95rem;
    }

    .panel__hint {
        font-size: 0.7rem;
    }

    .panel__config {
        width: 100%;
        justify-content: flex-start;
        gap: 8px;
        padding: 7px 12px;
    }

    .panel__config-meta {
        display: none;
    }

    .periods-table {
        display: none;
    }

    .period-cards {
        display: flex;
        gap: 7px;
    }

    .period-card {
        padding: 9px 11px;
    }

    .period-card__label {
        font-size: 0.78rem;
        line-height: 1.22;
    }

    .period-card :deep(.el-tag) {
        flex-shrink: 0;
        height: 20px;
        padding: 0 8px;
        font-size: 0.62rem;
    }

    .period-card__meta {
        margin-top: 2px;
        font-size: 0.66rem;
    }

    .period-card__foot {
        margin-top: 6px;
        gap: 4px;
    }

    .period-card__chip {
        padding: 1px 6px;
        font-size: 0.62rem;
    }

    .config__block {
        padding: 0.8rem 0.85rem;
        border-radius: 1rem;
    }

    .config__preset {
        padding: 0.3rem 0.6rem;
        font-size: 0.68rem;
    }

    .panel__config-meta {
        font-size: 0.66rem;
    }
}
</style>
