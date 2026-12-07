<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { CoffeeCup, Timer, ArrowDown, ArrowUp } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    schedule: {
        type: Object,
        default: null,
    },
    dayOptions: {
        type: Array,
        default: () => [],
    },
    storeUrl: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['update:modelValue', 'saved']);

const FALLBACK_DAYS = [
    { value: 1, label: 'Lunes', short: 'Lun' },
    { value: 2, label: 'Martes', short: 'Mar' },
    { value: 3, label: 'Miércoles', short: 'Mié' },
    { value: 4, label: 'Jueves', short: 'Jue' },
    { value: 5, label: 'Viernes', short: 'Vie' },
    { value: 6, label: 'Sábado', short: 'Sáb' },
    { value: 7, label: 'Domingo', short: 'Dom' },
];

const formRef = ref(null);
const submitting = ref(false);
const serverErrors = ref({});
const expandedDays = ref([]);

function toggleDayOpen(dayOfWeek) {
    expandedDays.value = expandedDays.value.includes(dayOfWeek)
        ? expandedDays.value.filter((value) => value !== dayOfWeek)
        : [...expandedDays.value, dayOfWeek];
}

const form = reactive({
    name: '',
    is_active: true,
    days: [],
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.schedule?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar horario' : 'Nuevo horario'));

const rules = {
    name: [{ required: true, message: 'Escribe el nombre del horario', trigger: 'blur' }],
};

const weeklyMinutes = computed(() =>
    form.days.reduce((total, day) => total + dayMinutes(day), 0),
);

const weeklyLabel = computed(() => formatMinutes(weeklyMinutes.value));

const workingDaysCount = computed(() => form.days.filter((day) => day.is_working_day).length);

function formatMinutes(total) {
    const hours = Math.floor(total / 60);
    const minutes = total % 60;

    if (hours === 0) {
        return `${minutes} min`;
    }

    return minutes === 0 ? `${hours} h` : `${hours} h ${minutes} min`;
}

/**
 * Worked minutes of a day; overnight shifts (exit before entry) add a full day.
 */
function rawShiftMinutes(day) {
    if (!day.start_time || !day.end_time) {
        return 0;
    }

    const [startHours, startMinutes] = day.start_time.split(':').map(Number);
    const [endHours, endMinutes] = day.end_time.split(':').map(Number);

    let start = startHours * 60 + startMinutes;
    let end = endHours * 60 + endMinutes;

    if (end <= start) {
        end += 24 * 60;
    }

    return Math.max(0, end - start);
}

function dayMinutes(day) {
    if (!day.is_working_day) {
        return 0;
    }

    return Math.max(0, rawShiftMinutes(day) - (Number(day.break_minutes) || 0));
}

function dayHoursLabel(day) {
    return day.is_working_day ? formatMinutes(dayMinutes(day)) : 'Descanso';
}

function rowErrors(index) {
    return [
        serverErrors.value[`days.${index}.start_time`],
        serverErrors.value[`days.${index}.end_time`],
        serverErrors.value[`days.${index}.break_minutes`],
    ].filter(Boolean);
}

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            hydrate();
        }
    },
);

function hydrate() {
    const options = props.dayOptions.length ? props.dayOptions : FALLBACK_DAYS;
    const source = props.schedule?.days ?? [];
    const byDay = new Map(source.map((day) => [day.day_of_week, day]));

    form.name = props.schedule?.name ?? '';
    form.is_active = props.schedule ? Boolean(props.schedule.is_active) : true;

    form.days = options.map((option) => {
        const day = byDay.get(option.value);
        const isWorkingDay = day ? Boolean(day.is_working_day) : option.value <= 5;

        return {
            day_of_week: option.value,
            label: option.label,
            short: option.short,
            is_working_day: isWorkingDay,
            start_time: day?.start_time ?? (isWorkingDay ? '09:00' : null),
            end_time: day?.end_time ?? (isWorkingDay ? '18:00' : null),
            break_minutes: Number(day?.break_minutes ?? (isWorkingDay ? 60 : 0)),
        };
    });

    serverErrors.value = {};
    expandedDays.value = [
        form.days.find((day) => day.is_working_day)?.day_of_week ?? form.days[0]?.day_of_week,
    ].filter(Boolean);
    formRef.value?.clearValidate();
}

function toggleDay(day) {
    if (!day.is_working_day) {
        return;
    }

    day.start_time = day.start_time ?? '09:00';
    day.end_time = day.end_time ?? '18:00';

    if (!Number(day.break_minutes)) {
        day.break_minutes = 60;
    }
}

function applyPreset(preset) {
    form.days.forEach((day) => {
        const isWorkingDay = preset === 'all'
            ? true
            : preset === 'mon-sat'
              ? day.day_of_week <= 6
              : day.day_of_week <= 5;

        day.is_working_day = isWorkingDay;
        toggleDay(day);
    });
}

function copyFirstDay() {
    const source = form.days[0];

    if (!source?.is_working_day) {
        ElMessage.warning('Marca el lunes como laborable para copiar su horario.');

        return;
    }

    form.days.forEach((day, index) => {
        if (index === 0 || !day.is_working_day) {
            return;
        }

        day.start_time = source.start_time;
        day.end_time = source.end_time;
        day.break_minutes = source.break_minutes;
    });

    ElMessage.success('Horario del lunes aplicado a los demás días laborables.');
}

function validateDays() {
    if (workingDaysCount.value === 0) {
        return 'Marca al menos un día como laborable.';
    }

    for (const day of form.days) {
        if (!day.is_working_day) {
            continue;
        }

        if (!day.start_time || !day.end_time) {
            return `${day.label}: indica la hora de entrada y de salida.`;
        }

        if (day.start_time === day.end_time) {
            return `${day.label}: la salida debe ser distinta a la entrada.`;
        }

        if ((Number(day.break_minutes) || 0) >= rawShiftMinutes(day)) {
            return `${day.label}: el tiempo de comida debe ser menor que la jornada.`;
        }
    }

    return null;
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    const dayError = validateDays();

    if (dayError) {
        ElMessage.error(dayError);

        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    const payload = {
        name: form.name.trim(),
        is_active: form.is_active,
        days: form.days.map((day) => ({
            day_of_week: day.day_of_week,
            is_working_day: day.is_working_day,
            start_time: day.is_working_day ? day.start_time : null,
            end_time: day.is_working_day ? day.end_time : null,
            break_minutes: day.is_working_day ? Number(day.break_minutes) || 0 : 0,
        })),
    };

    try {
        const response = await sendJson(
            isEditing.value ? props.schedule.update_url : props.storeUrl,
            isEditing.value ? 'PUT' : 'POST',
            payload,
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error(response.data?.message ?? 'Revisa los datos del horario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar el horario.'));
            }

            return;
        }

        emit('saved', response.data);
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <el-dialog
        v-model="visible"
        :title="dialogTitle"
        width="min(880px, 95vw)"
        top="4vh"
        :close-on-click-modal="false"
        class="schedule-dialog"
    >
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="schedule-form"
            @submit.prevent="submit"
        >
            <section class="identity-card">
                <div class="identity-card__fields">
                    <el-form-item label="Nombre del horario" prop="name" :error="serverErrors.name">
                        <el-input
                            v-model="form.name"
                            maxlength="80"
                            placeholder="Ej. Matutino, Administrativo, Turno A"
                        />
                    </el-form-item>

                    <p class="identity-card__hint">
                        Este nombre es el que verás al asignar el horario a cada empleado.
                    </p>
                </div>

                <div class="identity-card__status">
                    <span class="identity-card__status-label">Horario activo</span>
                    <el-switch v-model="form.is_active" size="large" />
                </div>
            </section>

            <section class="days-card">
                <header class="days-card__head">
                    <div>
                        <p class="days-card__title">Días y horario</p>
                        <p class="days-card__hint">
                            Activa los días laborables y define entrada, salida y tiempo de comida.
                        </p>
                    </div>

                    <div class="days-card__presets">
                        <button type="button" class="preset-chip" @click="applyPreset('weekdays')">
                            Lun – Vie
                        </button>
                        <button type="button" class="preset-chip" @click="applyPreset('mon-sat')">
                            Lun – Sáb
                        </button>
                        <button type="button" class="preset-chip" @click="applyPreset('all')">
                            Todos
                        </button>
                        <el-button link type="primary" size="small" @click="copyFirstDay">
                            Copiar lunes
                        </el-button>
                    </div>
                </header>

                <div class="day-grid-head">
                    <span>Día</span>
                    <span>Laborable</span>
                    <span>Entrada</span>
                    <span>Salida</span>
                    <span>Comida</span>
                    <span>Horas</span>
                </div>

                <div class="day-rows">
                    <div
                        v-for="(day, index) in form.days"
                        :key="day.day_of_week"
                        class="day-row"
                        :class="{
                            'day-row--rest': !day.is_working_day,
                            'is-open': expandedDays.includes(day.day_of_week),
                        }"
                    >
                        <button
                            type="button"
                            class="day-row__toggle"
                            :aria-expanded="expandedDays.includes(day.day_of_week)"
                            @click="toggleDayOpen(day.day_of_week)"
                        >
                            <span class="day-row__short">{{ day.short }}</span>
                            <span class="day-row__label">{{ day.label }}</span>
                            <span class="day-row__summary">
                                {{
                                    day.is_working_day
                                        ? `${day.start_time} – ${day.end_time} · ${dayHoursLabel(day)}`
                                        : 'Descanso'
                                }}
                            </span>
                            <el-icon :size="13" class="day-row__chevron">
                                <ArrowUp v-if="expandedDays.includes(day.day_of_week)" />
                                <ArrowDown v-else />
                            </el-icon>
                        </button>

                        <div class="day-row__fields">
                            <div class="day-row__name">
                                <span class="day-row__short">{{ day.short }}</span>
                                <span class="day-row__label">{{ day.label }}</span>
                            </div>

                            <div class="day-row__switch">
                                <span class="day-field-label">Laborable</span>
                                <el-switch v-model="day.is_working_day" @change="toggleDay(day)" />
                            </div>

                            <div class="day-row__field">
                                <span class="day-field-label">Entrada</span>
                                <el-time-picker
                                    v-model="day.start_time"
                                    format="HH:mm"
                                    value-format="HH:mm"
                                    placeholder="--:--"
                                    :clearable="false"
                                    :disabled="!day.is_working_day"
                                    class="day-control"
                                />
                            </div>

                            <div class="day-row__field">
                                <span class="day-field-label">Salida</span>
                                <el-time-picker
                                    v-model="day.end_time"
                                    format="HH:mm"
                                    value-format="HH:mm"
                                    placeholder="--:--"
                                    :clearable="false"
                                    :disabled="!day.is_working_day"
                                    class="day-control"
                                />
                            </div>

                            <div class="day-row__field day-row__field--break">
                                <span class="day-field-label">Comida</span>
                                <el-input-number
                                    v-model="day.break_minutes"
                                    :min="0"
                                    :max="480"
                                    :step="15"
                                    controls-position="right"
                                    :disabled="!day.is_working_day"
                                    class="day-control"
                                />
                                <span class="day-row__unit">min</span>
                            </div>

                            <div class="day-row__total">
                                <span class="day-field-label">Horas</span>
                                <span class="day-row__total-value">{{ dayHoursLabel(day) }}</span>
                            </div>

                            <p v-if="rowErrors(index).length" class="day-row__error">
                                {{ rowErrors(index)[0] }}
                            </p>
                        </div>
                    </div>
                </div>

                <p v-if="serverErrors.days" class="days-card__error">{{ serverErrors.days }}</p>
            </section>

            <section class="weekly-summary">
                <span class="weekly-summary__icon">
                    <el-icon :size="22"><Timer /></el-icon>
                </span>

                <div class="weekly-summary__info">
                    <p class="weekly-summary__label">Total de horas a la semana</p>
                    <p class="weekly-summary__value">{{ weeklyLabel }}</p>
                </div>

                <div class="weekly-summary__meta">
                    <span class="weekly-summary__pill">{{ workingDaysCount }} día(s) laborable(s)</span>
                    <span class="weekly-summary__pill weekly-summary__pill--soft">
                        <el-icon :size="13"><CoffeeCup /></el-icon>
                        {{ form.days.reduce((sum, day) => sum + (day.is_working_day ? Number(day.break_minutes) || 0 : 0), 0) }} min de comida
                    </span>
                </div>
            </section>
        </el-form>

        <template #footer>
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                {{ isEditing ? 'Guardar cambios' : 'Crear horario' }}
            </el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.schedule-form {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.identity-card {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 16px 18px;
    border: 1px solid #eef2f7;
    border-radius: 16px;
    background: #f8fafc;
}

.identity-card__fields {
    flex: 1;
    min-width: 240px;
}

.identity-card__hint {
    margin: -6px 0 0;
    font-size: 0.74rem;
    color: #94a3b8;
}

.identity-card__status {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    border-radius: 12px;
    background: #fff;
    border: 1px solid #e2e8f0;
}

.identity-card__status-label {
    font-size: 0.8rem;
    font-weight: 600;
    color: #475569;
}

.days-card {
    padding: 16px 18px;
    border: 1px solid #eef2f7;
    border-radius: 16px;
}

.days-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.days-card__title {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 650;
    color: #0f172a;
}

.days-card__hint {
    margin: 2px 0 0;
    font-size: 0.75rem;
    color: #94a3b8;
}

.days-card__presets {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.preset-chip {
    padding: 5px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 999px;
    background: #fff;
    font: inherit;
    font-size: 0.74rem;
    font-weight: 600;
    color: #475569;
    cursor: pointer;
    transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
}

.preset-chip:hover {
    border-color: #c7d2fe;
    background: #eef2ff;
    color: #4338ca;
}

.day-grid-head {
    display: grid;
    grid-template-columns: 118px 82px minmax(0, 1fr) minmax(0, 1fr) 132px 64px;
    gap: 10px;
    padding: 0 10px 8px;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #94a3b8;
}

.day-rows {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.day-row {
    padding: 8px 10px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid transparent;
    transition: background 0.15s ease, border-color 0.15s ease;
}

.day-row__fields {
    display: grid;
    grid-template-columns: 118px 82px minmax(0, 1fr) minmax(0, 1fr) 132px 64px;
    align-items: center;
    gap: 10px;
}

.day-row__toggle {
    display: none;
}

.day-row__summary {
    margin-left: auto;
    font-size: 0.74rem;
    font-weight: 600;
    color: #475569;
    font-variant-numeric: tabular-nums;
}

.day-row--rest .day-row__summary {
    font-weight: 500;
    color: #94a3b8;
}

.day-row__chevron {
    color: #94a3b8;
    flex-shrink: 0;
}

.day-row--rest {
    background: #fbfcfe;
    border-color: #f1f5f9;
}

.day-row__name {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.day-row__short {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    flex-shrink: 0;
    border-radius: 8px;
    background: #e0e7ff;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    color: #4338ca;
    text-transform: uppercase;
}

.day-row--rest .day-row__short {
    background: #f1f5f9;
    color: #94a3b8;
}

.day-row__label {
    font-size: 0.8rem;
    font-weight: 600;
    color: #334155;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.day-row--rest .day-row__label {
    color: #94a3b8;
}

.day-row__switch {
    display: flex;
    align-items: center;
}

.day-row__field {
    display: flex;
    align-items: center;
    gap: 4px;
    min-width: 0;
}

.day-control {
    width: 100%;
}

.day-row__fields :deep(.el-date-editor.el-input),
.day-row__fields :deep(.el-input-number) {
    width: 100%;
}

.day-row__unit {
    font-size: 0.68rem;
    color: #94a3b8;
}

.day-row__total {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
}

.day-row__total-value {
    font-size: 0.78rem;
    font-weight: 700;
    color: #4338ca;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.day-row--rest .day-row__total-value {
    color: #cbd5e1;
}

.day-field-label {
    display: none;
}

.day-row__error {
    grid-column: 1 / -1;
    margin: 0;
    font-size: 0.72rem;
    font-weight: 500;
    color: #e11d48;
}

.days-card__error {
    margin: 10px 0 0;
    font-size: 0.76rem;
    font-weight: 500;
    color: #e11d48;
}

.weekly-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px;
    padding: 16px 18px;
    border-radius: 16px;
    background:
        radial-gradient(120% 150% at 0% 0%, rgba(129, 140, 248, 0.3) 0%, rgba(67, 56, 202, 0) 55%),
        linear-gradient(135deg, #1e1b4b 0%, #312e81 60%, #4338ca 100%);
    color: #eef2ff;
}

.weekly-summary__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    border-radius: 13px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.16);
    color: #e0e7ff;
}

.weekly-summary__label {
    margin: 0;
    font-size: 0.68rem;
    font-weight: 600;
    letter-spacing: 0.09em;
    text-transform: uppercase;
    color: #c7d2fe;
}

.weekly-summary__value {
    margin: 2px 0 0;
    font-size: 1.5rem;
    font-weight: 700;
    color: #fff;
    line-height: 1.1;
}

.weekly-summary__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-left: auto;
}

.weekly-summary__pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    font-size: 0.72rem;
    font-weight: 600;
    color: #eef2ff;
}

.weekly-summary__pill--soft {
    background: rgba(255, 255, 255, 0.08);
    color: #c7d2fe;
}

.schedule-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: #475569;
}

.schedule-form :deep(.el-form-item) {
    margin-bottom: 0;
}

.schedule-form :deep(.el-input-number) {
    width: 100%;
}

:global(.schedule-dialog) {
    display: flex;
    flex-direction: column;
    max-height: 92vh;
}

:global(.schedule-dialog .el-dialog__body) {
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
}

@media (max-width: 780px) {
    .day-grid-head {
        display: none;
    }

    .day-row {
        margin-bottom: 6px;
        padding: 10px 12px;
        border-color: #eef2f7;
        background: #fff;
    }

    .day-row__toggle {
        display: flex;
        align-items: center;
        gap: 6px;
        width: 100%;
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }

    .day-row__toggle .day-row__short {
        width: 22px;
        height: 22px;
        font-size: 0.6rem;
    }

    .day-row__toggle .day-row__label {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }

    .day-row__summary {
        font-size: 0.66rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .day-row__fields {
        display: none;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px dashed #eef2f7;
    }

    .day-row.is-open .day-row__fields {
        display: grid;
    }

    .day-row .day-row__name {
        display: none;
    }

    .day-row__switch,
    .day-row__field,
    .day-row__total {
        flex-direction: column;
        align-items: stretch;
        gap: 4px;
    }

    .day-row__switch {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        grid-column: 1 / -1;
    }

    .day-row__total {
        align-items: flex-start;
        justify-content: flex-end;
    }

    .day-field-label {
        display: block;
        font-size: 0.64rem;
        font-weight: 700;
        letter-spacing: 0.07em;
        text-transform: uppercase;
        color: #94a3b8;
    }

    .day-row__unit {
        display: none;
    }

    .weekly-summary__meta {
        margin-left: 0;
    }
}

@media (max-width: 520px) {
    .day-row__total {
        grid-column: 1 / -1;
        align-items: flex-start;
    }

    .identity-card,
    .days-card {
        padding: 12px;
        border-radius: 14px;
    }

    .identity-card {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .identity-card__fields {
        min-width: 0;
    }

    .identity-card__status {
        width: 100%;
        justify-content: space-between;
        padding: 8px 12px;
    }

    .days-card__head {
        gap: 8px;
        margin-bottom: 10px;
    }

    .days-card__presets {
        width: 100%;
    }

    .preset-chip {
        padding: 4px 10px;
        font-size: 0.7rem;
    }

    .schedule-form :deep(.el-form-item__label) {
        font-size: 0.78rem;
    }

    .weekly-summary {
        gap: 10px;
        padding: 14px;
        border-radius: 14px;
    }

    .weekly-summary__icon {
        width: 36px;
        height: 36px;
        border-radius: 11px;
    }

    .weekly-summary__value {
        font-size: 1.25rem;
    }

    .weekly-summary__pill {
        font-size: 0.68rem;
        padding: 4px 10px;
    }

    :global(.schedule-dialog) {
        width: 94vw !important;
        max-height: 90vh;
    }

    :global(.schedule-dialog .el-dialog__header) {
        margin-right: 0;
        padding: 14px 16px 10px;
    }

    :global(.schedule-dialog .el-dialog__body) {
        padding: 0 16px 12px;
    }

    :global(.schedule-dialog .el-dialog__footer) {
        display: flex;
        flex-direction: column-reverse;
        gap: 8px;
        padding: 12px 16px;
    }

    :global(.schedule-dialog .el-dialog__footer .el-button) {
        width: 100%;
        margin-left: 0;
    }
}
</style>
