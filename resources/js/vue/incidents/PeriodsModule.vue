<script setup>
import { computed, reactive, ref } from 'vue';
import { ElMessage } from 'element-plus';
import {
    ArrowRight,
    CircleCheck,
    Money,
    Refresh,
    Setting,
    Timer,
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
    const current = periodList.value.filter((period) => period.is_current);
    const upcoming = periodList.value
        .filter((period) => period.is_upcoming)
        .sort((first, second) => first.start_date.localeCompare(second.start_date));
    const closed = periodList.value
        .filter((period) => period.is_closed)
        .sort((first, second) => second.start_date.localeCompare(first.start_date));

    return [...current, ...upcoming, ...closed];
});

const currentPeriod = computed(
    () => periodList.value.find((period) => period.key === currentKey.value) ?? orderedPeriods.value[0] ?? null,
);

const frequencyHint = computed(
    () => settingsState.value.frequencies?.find((item) => item.value === form.frequency)?.description ?? '',
);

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

const currentCounts = computed(() => {
    const period = currentPeriod.value;

    if (!period) {
        return '';
    }

    const records = period.attendance_count === 1 ? '1 registro' : `${period.attendance_count} registros`;
    const incidents = period.incidents_count === 1 ? '1 incidencia' : `${period.incidents_count} incidencias`;

    return `${records} · ${incidents}`;
});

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
        <section
            v-if="currentPeriod"
            class="hero"
            role="link"
            tabindex="0"
            :aria-label="`Abrir el periodo ${currentPeriod.label}`"
            @click="openPeriod(currentPeriod)"
            @keydown.enter="openPeriod(currentPeriod)"
            @keydown.space.prevent="openPeriod(currentPeriod)"
        >
            <div class="hero__glow"></div>

            <div class="hero__body">
                <p class="hero__eyebrow">
                    Periodo actual
                    <span class="hero__chip">{{ settingsState.frequency_label }}</span>
                    <span class="hero__chip hero__chip--live">Abierta</span>
                </p>

                <h2 class="hero__title">{{ currentPeriod.label }}</h2>

                <p class="hero__meta">
                    {{ currentPeriod.start_label }} — {{ currentPeriod.end_label }}
                    <span class="hero__meta-days">
                        <span class="hero__dot">·</span>
                        {{ currentPeriod.days }} días
                    </span>
                </p>

                <div class="hero__facts">
                    <span class="fact">
                        <el-icon :size="14"><Money /></el-icon>
                        Pago el {{ currentPeriod.payment_weekday?.toLowerCase() }} {{ currentPeriod.payment_label }}
                    </span>
                    <span class="fact fact--closes">
                        <el-icon :size="14"><Timer /></el-icon>
                        Cierra {{ currentPeriod.closes_label }}
                    </span>
                    <span class="fact">
                        <el-icon :size="14"><CircleCheck /></el-icon>
                        {{ currentCounts }}
                    </span>
                </div>
            </div>

            <span class="hero__go">
                Abrir periodo
                <el-icon :size="15"><ArrowRight /></el-icon>
            </span>
        </section>

        <section class="panel">
            <header class="panel__head">
                <div>
                    <h2 class="panel__title">Periodos de nómina</h2>
                    <p class="panel__hint">
                        Haz clic en un periodo para ver la asistencia de cada persona.
                    </p>
                </div>

                <el-button class="panel__config" :icon="Setting" @click="openConfig">
                    <span class="panel__config-text">Configuración</span>
                    <span class="panel__config-meta">{{ settingsSummary }}</span>
                </el-button>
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
            title="Configuración de nómina"
            width="min(560px, 94vw)"
            top="8vh"
            @closed="handleConfigClosed"
        >
            <p class="dialog__lead">
                Elige cómo se cortan los periodos y el día en que se paga.
            </p>

            <div class="config__grid">
                <label class="field">
                    <span class="field__label">Frecuencia del periodo</span>
                    <el-select v-model="form.frequency" class="field__control">
                        <el-option
                            v-for="frequency in settingsState.frequencies"
                            :key="frequency.value"
                            :label="frequency.label"
                            :value="frequency.value"
                        >
                            <div class="option">
                                <span>{{ frequency.label }}</span>
                                <span class="option__hint">{{ frequency.days }} días</span>
                            </div>
                        </el-option>
                    </el-select>
                    <span class="field__hint">{{ frequencyHint }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Día de pago</span>
                    <el-select v-model="form.payment_weekday" class="field__control">
                        <el-option
                            v-for="weekday in settingsState.payment_weekdays"
                            :key="weekday.value"
                            :label="weekday.label"
                            :value="weekday.value"
                        />
                    </el-select>
                    <span class="field__hint">{{ paymentPreview }}</span>
                </label>

                <label class="field field--wide">
                    <span class="field__label">Tolerancia de retardos</span>
                    <div class="tolerance">
                        <el-input-number
                            v-model="form.tolerance_minutes"
                            class="tolerance__input"
                            :min="0"
                            :max="120"
                            :step="1"
                            :precision="0"
                            controls-position="right"
                        />
                        <span class="tolerance__unit">minutos</span>
                        <span class="tolerance__preview" :class="{ 'tolerance__preview--over': tolerancePreview.over }">
                            {{ tolerancePreview.label }}
                        </span>
                    </div>
                    <span class="field__hint">
                        Los retardos dentro de la tolerancia se marcan en ámbar; al pasarla se marcan en rojo con los
                        minutos exactos.
                    </span>
                </label>
            </div>

            <p class="config__note">
                <el-icon :size="14"><Van /></el-icon>
                Los periodos se cierran automáticamente a las 23:59 del último día y el siguiente se abre a las 00:00.
            </p>

            <template #footer>
                <el-button @click="configOpen = false">Cancelar</el-button>
                <el-button
                    type="primary"
                    :icon="Refresh"
                    :loading="saving"
                    :disabled="!isDirty"
                    @click="save"
                >
                    Guardar configuración
                </el-button>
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

/* Hero */
.hero {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    overflow: hidden;
    padding: 22px 24px;
    border-radius: 20px;
    background:
        radial-gradient(120% 140% at 0% 0%, rgba(129, 140, 248, 0.35) 0%, rgba(67, 56, 202, 0) 55%),
        linear-gradient(135deg, #1e1b4b 0%, #312e81 55%, #4338ca 100%);
    color: #eef2ff;
    box-shadow: 0 28px 50px -34px rgba(49, 46, 129, 0.85);
    cursor: pointer;
    transition: transform 0.18s ease, box-shadow 0.18s ease;
}

.hero:hover {
    transform: translateY(-2px);
    box-shadow: 0 32px 55px -30px rgba(49, 46, 129, 0.9);
}

.hero:focus-visible {
    outline: none;
    box-shadow:
        0 0 0 3px rgba(129, 140, 248, 0.65),
        0 32px 55px -30px rgba(49, 46, 129, 0.9);
}

.hero__glow {
    position: absolute;
    top: -70px;
    right: -40px;
    width: 220px;
    height: 220px;
    border-radius: 999px;
    background: rgba(129, 140, 248, 0.35);
    filter: blur(50px);
}

.hero__body {
    position: relative;
    min-width: 0;
    flex: 1;
}

.hero__eyebrow {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 0.68rem;
    font-weight: 600;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: #c7d2fe;
}

.hero__chip {
    padding: 2px 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    font-size: 0.64rem;
    letter-spacing: 0.06em;
    color: #e0e7ff;
}

.hero__chip--live {
    background: #34d399;
    color: #064e3b;
}

.hero__title {
    margin: 6px 0 0;
    font-size: 1.55rem;
    line-height: 1.2;
    font-weight: 650;
    letter-spacing: -0.01em;
    color: #fff;
}

.hero__meta {
    margin: 4px 0 0;
    font-size: 0.82rem;
    color: #c7d2fe;
}

.hero__dot {
    margin: 0 4px;
    color: rgba(255, 255, 255, 0.45);
}

.hero__meta-days {
    white-space: nowrap;
}

.hero__facts {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 12px;
}

.fact {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.12);
    font-size: 0.72rem;
    color: #e0e7ff;
}

.hero :deep(.el-button--primary) {
    --el-button-bg-color: #ffffff;
    --el-button-border-color: #ffffff;
    --el-button-text-color: #3730a3;
    --el-button-hover-bg-color: #eef2ff;
    --el-button-hover-border-color: #eef2ff;
    --el-button-hover-text-color: #312e81;
    position: relative;
    font-weight: 600;
}

.hero__go {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    flex-shrink: 0;
    padding: 9px 16px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.95);
    font-size: 0.82rem;
    font-weight: 650;
    color: #3730a3;
    transition: gap 0.18s ease, background 0.18s ease;
}

.hero:hover .hero__go {
    gap: 11px;
    background: #fff;
}

/* Configuración */
.config__grid {
    display: grid;
    gap: 16px;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    align-items: start;
}

.dialog__lead {
    margin: 0 0 16px;
    font-size: 0.82rem;
    color: #64748b;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}

.field__label {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #94a3b8;
}

.field__hint {
    font-size: 0.72rem;
    color: #94a3b8;
}

.field--wide {
    grid-column: 1 / -1;
}

.tolerance {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.tolerance__input {
    width: 132px;
}

.tolerance__unit {
    font-size: 0.78rem;
    font-weight: 600;
    color: #475569;
}

.tolerance__preview {
    padding: 3px 10px;
    border-radius: 999px;
    background: #fef3c7;
    font-size: 0.7rem;
    font-weight: 650;
    color: #92400e;
}

.tolerance__preview--over {
    background: #ffe4e6;
    color: #9f1239;
}

.option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.option__hint {
    font-size: 0.72rem;
    color: #94a3b8;
}

.config__note {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 0;
    padding: 9px 12px;
    border-radius: 12px;
    background: #f8fafc;
    font-size: 0.74rem;
    color: #64748b;
}

/* Tabla */
.panel {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 20px;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 45px -38px rgba(15, 23, 42, 0.45);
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
    gap: 10px;
    height: auto;
    max-width: 100%;
    padding: 8px 14px;
    border-radius: 12px;
    white-space: normal;
}

.panel__config :deep(span) {
    min-width: 0;
    flex-wrap: wrap;
    white-space: normal;
}

.panel__config-text {
    font-weight: 650;
    color: #1e293b;
}

.panel__config-meta {
    padding-left: 10px;
    border-left: 1px solid #e2e8f0;
    font-size: 0.72rem;
    font-weight: 500;
    color: #94a3b8;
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
    background: #f1f5f9;
    color: #94a3b8;
    transition: background 0.16s ease, color 0.16s ease, transform 0.16s ease;
}

.periods-table--clickable :deep(.el-table__row:hover) .row-go {
    background: #eef2ff;
    color: #4f46e5;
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
    border: 1px solid #e6eaf2;
    border-radius: 14px;
    background: #fff;
    text-decoration: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.period-card:active {
    border-color: #c7d2fe;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.12);
}

.period-card--current {
    border-color: #c7d2fe;
    background: linear-gradient(180deg, #f8faff 0%, #ffffff 100%);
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
    color: #0f172a;
}

.period-card__meta {
    margin: 3px 0 0;
    font-size: 0.68rem;
    color: #94a3b8;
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
    background: #f1f5f9;
    font-size: 0.64rem;
    font-weight: 600;
    color: #475569;
    white-space: nowrap;
}

.panel__title {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 650;
    color: #0f172a;
}

.panel__hint {
    margin: 2px 0 0;
    font-size: 0.76rem;
    color: #94a3b8;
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
    color: #0f172a;
}

.cell-muted {
    margin: 2px 0 0;
    font-size: 0.73rem;
    color: #94a3b8;
}

@media (max-width: 900px) {
    .config__grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 640px) {
    .periods-module {
        gap: 12px;
    }

    .hero {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
        padding: 14px 16px;
        border-radius: 16px;
    }

    .hero__eyebrow {
        font-size: 0.62rem;
    }

    .hero__chip {
        padding: 1px 7px;
        font-size: 0.6rem;
    }

    .hero__title {
        margin-top: 4px;
        font-size: 1.02rem;
        line-height: 1.3;
    }

    .hero__meta {
        margin-top: 2px;
        font-size: 0.72rem;
    }

    .hero__facts {
        gap: 5px;
        margin-top: 8px;
    }

    .fact {
        gap: 4px;
        padding: 3px 8px;
        font-size: 0.64rem;
    }

    .fact--closes {
        display: none;
    }

    .hero__go {
        align-self: flex-start;
        padding: 7px 12px;
        font-size: 0.72rem;
    }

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

    .tolerance {
        gap: 6px;
    }

    .tolerance__input {
        width: 118px;
    }

    .tolerance__preview {
        padding: 2px 8px;
        font-size: 0.66rem;
    }
}
</style>
