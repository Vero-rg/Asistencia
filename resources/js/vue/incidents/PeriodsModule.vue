<script setup>
import { computed, reactive, ref } from 'vue';
import { ElMessage } from 'element-plus';
import {
    Calendar,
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

const form = reactive({
    frequency: props.settings.frequency,
    payment_weekday: props.settings.payment_weekday,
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
        form.payment_weekday !== settingsState.value.payment_weekday,
);

async function save() {
    saving.value = true;

    try {
        const response = await sendJson(props.settingsUrl, 'PUT', {
            frequency: form.frequency,
            anchor_date: settingsState.value.anchor_date,
            payment_weekday: form.payment_weekday,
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
</script>

<template>
    <div class="periods-module">
        <section v-if="currentPeriod" class="hero">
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
                    <span class="hero__dot">·</span>
                    {{ currentPeriod.days }} días
                </p>

                <div class="hero__facts">
                    <span class="fact">
                        <el-icon :size="14"><Money /></el-icon>
                        Pago el {{ currentPeriod.payment_weekday?.toLowerCase() }} {{ currentPeriod.payment_label }}
                    </span>
                    <span class="fact">
                        <el-icon :size="14"><Timer /></el-icon>
                        Cierra {{ currentPeriod.closes_label }}
                    </span>
                    <span class="fact">
                        <el-icon :size="14"><CircleCheck /></el-icon>
                        {{ currentCounts }}
                    </span>
                </div>
            </div>

            <el-button type="primary" :icon="Calendar" @click="openPeriod(currentPeriod)">
                Abrir periodo
            </el-button>
        </section>

        <section class="config">
            <header class="config__head">
                <span class="config__icon">
                    <el-icon :size="18"><Setting /></el-icon>
                </span>

                <div>
                    <h2 class="config__title">Configuración de nómina</h2>
                    <p class="config__hint">
                        Elige cómo se cortan los periodos y el día en que se paga.
                    </p>
                </div>
            </header>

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

                <div class="config__actions">
                    <el-button
                        type="primary"
                        :icon="Refresh"
                        :loading="saving"
                        :disabled="!isDirty"
                        @click="save"
                    >
                        Guardar configuración
                    </el-button>
                </div>
            </div>

            <p class="config__note">
                <el-icon :size="14"><Van /></el-icon>
                Los periodos se cierran automáticamente a las 23:59 del último día y el siguiente se abre a las 00:00.
            </p>
        </section>

        <section class="panel">
            <header class="panel__head">
                <div>
                    <h2 class="panel__title">Periodos de nómina</h2>
                    <p class="panel__hint">
                        Abre un periodo para capturar asistencia, retardos e incidencias de cada persona.
                    </p>
                </div>
            </header>

            <el-table :data="orderedPeriods" class="periods-table" row-key="key" stripe>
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

                <el-table-column label="Acciones" width="150" align="right">
                    <template #default="{ row }">
                        <el-button link type="primary" :icon="Calendar" @click="openPeriod(row)">
                            Abrir
                        </el-button>
                    </template>
                </el-table-column>

                <template #empty>
                    <el-empty :image-size="80" description="Sin periodos configurados." />
                </template>
            </el-table>
        </section>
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

/* Configuración */
.config {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 18px 20px;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 45px -40px rgba(15, 23, 42, 0.45);
}

.config__head {
    display: flex;
    align-items: center;
    gap: 12px;
}

.config__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #eef2ff;
    color: #4f46e5;
}

.config__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 650;
    color: #0f172a;
}

.config__hint {
    margin: 2px 0 0;
    font-size: 0.76rem;
    color: #94a3b8;
}

.config__grid {
    display: grid;
    gap: 14px;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
    align-items: end;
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

.config__actions {
    display: flex;
    justify-content: flex-end;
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

    .config__actions :deep(.el-button) {
        width: 100%;
    }
}

@media (max-width: 640px) {
    .hero {
        padding: 18px;
    }

    .hero__title {
        font-size: 1.3rem;
    }

    .hero :deep(.el-button) {
        width: 100%;
    }

    .panel {
        padding: 16px;
    }
}
</style>
