<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import {
    ArrowDown,
    ArrowUp,
    CircleCheck,
    Clock,
    CoffeeCup,
    CopyDocument,
    InfoFilled,
    Refresh,
    Timer,
} from '@element-plus/icons-vue';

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

/**
 * Mantiene los minutos de comida dentro de rango: el input nativo permite
 * dejar el campo vacío o escribir fuera de los límites.
 */
function clampBreak(day) {
    const value = Number(day.break_minutes);

    day.break_minutes = Number.isFinite(value) ? Math.min(480, Math.max(0, Math.round(value))) : 0;
}

function bumpBreak(day, delta) {
    clampBreak(day);
    day.break_minutes = Math.min(480, Math.max(0, day.break_minutes + delta));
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
        class="ios-dialog schedule-dialog"
        width="min(900px, 94vw)"
        top="4vh"
        :close-on-click-modal="false"
    >
        <template #header>
            <div class="ios-dialog-head">
                <span class="ios-dialog-head__icon">
                    <el-icon :size="17"><Clock /></el-icon>
                </span>
                <div class="ios-dialog-head__text">
                    <p class="ios-dialog-head__eyebrow">Horario de personal</p>
                    <h2 class="ios-dialog-head__title">{{ dialogTitle }}</h2>
                    <p class="ios-dialog-head__hint">
                        {{
                            isEditing
                                ? 'Ajusta los días y las horas. Los cambios aplican a quien tenga este horario asignado.'
                                : 'Ponle nombre, marca los días que se trabajan y define entrada, salida y comida.'
                        }}
                    </p>
                </div>
            </div>
        </template>

        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="schedule-form"
            @submit.prevent="submit"
        >
            <section class="form-block">
                <header class="form-block__head">
                    <span class="form-block__step">1</span>
                    <div class="form-block__head-text">
                        <p class="form-block__title">Nombre y estado</p>
                        <p class="form-block__hint">Así identificarás el horario al asignarlo al personal.</p>
                    </div>
                </header>

                <div class="form-grid">
                    <el-form-item label="Nombre del horario" prop="name" :error="serverErrors.name">
                        <el-input
                            v-model="form.name"
                            maxlength="80"
                            show-word-limit
                            placeholder="Ej. Matutino, Administrativo, Turno A"
                        />
                    </el-form-item>

                    <el-form-item label="Estado del horario">
                        <div class="status-toggle">
                            <span class="status-toggle__text">
                                <span class="status-toggle__value">{{ form.is_active ? 'Activo' : 'Inactivo' }}</span>
                                <span class="status-toggle__hint">
                                    {{
                                        form.is_active
                                            ? 'Se puede elegir al asignar horarios'
                                            : 'No aparece al asignar horarios'
                                    }}
                                </span>
                            </span>
                            <el-switch
                                v-model="form.is_active"
                                size="large"
                                aria-label="Horario activo"
                            />
                        </div>
                    </el-form-item>
                </div>

                <p class="form-hint">
                    <el-icon :size="14"><InfoFilled /></el-icon>
                    <span>
                        Usa nombres cortos y distintos entre sí: «Matutino», «Vespertino», «Fin de semana».
                    </span>
                </p>
            </section>

            <section class="form-block">
                <header class="form-block__head">
                    <span class="form-block__step">2</span>
                    <div class="form-block__head-text">
                        <p class="form-block__title">Días y horas</p>
                        <p class="form-block__hint">
                            Activa los días laborables y ajusta su horario. Los días apagados cuentan como descanso.
                        </p>
                    </div>

                    <div class="form-block__actions">
                        <button type="button" class="preset-chip" @click="applyPreset('weekdays')">Lun – Vie</button>
                        <button type="button" class="preset-chip" @click="applyPreset('mon-sat')">Lun – Sáb</button>
                        <button type="button" class="preset-chip" @click="applyPreset('all')">Todos</button>
                        <button
                            type="button"
                            class="ios-button ios-button--secondary ios-button--sm copy-day"
                            @click="copyFirstDay"
                        >
                            <el-icon :size="14"><CopyDocument /></el-icon>
                            <span>Copiar lunes</span>
                        </button>
                    </div>
                </header>

                <div class="day-grid-head">
                    <span>Día</span>
                    <span>Laborable</span>
                    <span>Entrada</span>
                    <span>Salida</span>
                    <span>Comida (min)</span>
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
                                <span class="day-field-label">Comida (min)</span>
                                <div class="ios-stepper ios-stepper--sm">
                                    <button
                                        type="button"
                                        class="ios-stepper__btn"
                                        :disabled="!day.is_working_day || Number(day.break_minutes) <= 0"
                                        aria-label="Restar 15 minutos de comida"
                                        @click="bumpBreak(day, -15)"
                                    >
                                        −
                                    </button>

                                    <input
                                        v-model.number="day.break_minutes"
                                        type="number"
                                        min="0"
                                        max="480"
                                        step="15"
                                        inputmode="numeric"
                                        class="ios-field ios-stepper__value"
                                        :disabled="!day.is_working_day"
                                        aria-label="Minutos de comida"
                                        @blur="clampBreak(day)"
                                    >

                                    <button
                                        type="button"
                                        class="ios-stepper__btn"
                                        :disabled="!day.is_working_day || Number(day.break_minutes) >= 480"
                                        aria-label="Sumar 15 minutos de comida"
                                        @click="bumpBreak(day, 15)"
                                    >
                                        +
                                    </button>
                                </div>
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

                <p v-if="serverErrors.days" class="form-block__error">{{ serverErrors.days }}</p>

                <p class="ios-note ios-note--info form-block__note">
                    <el-icon :size="14"><InfoFilled /></el-icon>
                    <span>
                        La comida se descuenta de las horas del día. Si la salida es antes que la entrada, el turno se
                        toma como nocturno y termina al día siguiente.
                    </span>
                </p>
            </section>

            <section class="weekly-summary">
                <span class="weekly-summary__icon">
                    <el-icon :size="20"><Timer /></el-icon>
                </span>

                <div class="weekly-summary__info">
                    <p class="weekly-summary__label">Total de horas a la semana</p>
                    <p class="weekly-summary__value">{{ weeklyLabel }}</p>
                </div>

                <div class="weekly-summary__meta">
                    <span class="ios-chip ios-chip--indigo">{{ workingDaysCount }} día(s) laborable(s)</span>
                    <span class="ios-chip ios-chip--warning">
                        <el-icon :size="12"><CoffeeCup /></el-icon>
                        {{ form.days.reduce((sum, day) => sum + (day.is_working_day ? Number(day.break_minutes) || 0 : 0), 0) }} min de comida
                    </span>
                </div>
            </section>
        </el-form>

        <template #footer>
            <div class="ios-dialog__actions">
                <button type="button" class="ios-button ios-button--secondary" @click="visible = false">
                    Cancelar
                </button>
                <button
                    type="button"
                    class="ios-button ios-button--primary"
                    :disabled="submitting"
                    @click="submit"
                >
                    <el-icon v-if="submitting" :size="15" class="form-spinner"><Refresh /></el-icon>
                    <el-icon v-else :size="15"><CircleCheck /></el-icon>
                    <span>{{ isEditing ? 'Guardar cambios' : 'Crear horario' }}</span>
                </button>
            </div>
        </template>
    </el-dialog>
</template>

<style scoped>
/* ------------------------------------------------------------------ *
 * Formulario de horario con piel iOS
 * ------------------------------------------------------------------ */

.schedule-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

/* Bloques numerados */

.form-block {
    padding: 1rem 1.1rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 1.25rem;
    background-color: var(--ios-srf-solid);
}

.form-block__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 0.7rem;
    margin-bottom: 0.9rem;
}

.form-block__step {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.6rem;
    height: 1.6rem;
    flex-shrink: 0;
    border-radius: 0.6rem;
    background-color: var(--ios-tint-soft);
    box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.16);
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--ios-tint-strong);
}

.form-block__head-text {
    min-width: 0;
    flex: 1 1 12rem;
}

.form-block__title {
    margin: 0;
    font-size: 0.9rem;
    font-weight: 650;
    color: var(--ios-text);
}

.form-block__hint {
    margin: 0.15rem 0 0;
    font-size: 0.76rem;
    line-height: 1.45;
    color: var(--ios-text-muted);
}

.form-block__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    margin-left: auto;
}

.form-block__note {
    margin: 0.85rem 0 0;
}

.form-block__error {
    margin: 0.7rem 0 0;
    font-size: 0.76rem;
    font-weight: 500;
    color: var(--ios-danger-text);
}

.form-hint {
    display: flex;
    align-items: flex-start;
    gap: 0.4rem;
    margin: 0.85rem 0 0;
    font-size: 0.74rem;
    line-height: 1.45;
    color: var(--ios-text-muted);
}

.form-hint > .el-icon {
    margin-top: 1px;
    flex-shrink: 0;
    color: var(--ios-text-faint);
}

.form-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
    gap: 0.9rem 1rem;
    align-items: start;
}

.form-grid :deep(.el-form-item) {
    margin-bottom: 0;
}

/* Interruptor de estado con etiqueta legible */

.status-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
    min-height: 2.85rem;
    padding: 0.5rem 0.9rem;
    border: 1px solid var(--ios-hairline-strong);
    border-radius: var(--ios-radius-field);
    background-color: var(--ios-srf-solid);
    transition: border-color 0.18s ease, background-color 0.18s ease;
}

.status-toggle:hover {
    border-color: var(--ios-tint-line);
}

.status-toggle__text {
    display: flex;
    flex-direction: column;
    gap: 1px;
    min-width: 0;
}

.status-toggle__value {
    font-size: 0.82rem;
    font-weight: 650;
    color: var(--ios-text);
}

.status-toggle__hint {
    font-size: 0.68rem;
    line-height: 1.3;
    color: var(--ios-text-faint);
}

/* Atajos de días */

.preset-chip {
    padding: 0.45rem 0.8rem;
    border: 1px solid var(--ios-hairline-strong);
    border-radius: 999px;
    background-color: var(--ios-srf-solid);
    font: inherit;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ios-text-3);
    cursor: pointer;
    transition: border-color 0.18s ease, color 0.18s ease, background-color 0.18s ease;
}

.preset-chip:hover {
    border-color: var(--ios-tint-line);
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.copy-day {
    gap: 0.35rem;
}

/* Tabla de días */

.day-grid-head {
    display: grid;
    grid-template-columns: 112px 84px minmax(0, 1fr) minmax(0, 1fr) 132px 66px;
    gap: 0.6rem;
    padding: 0 0.7rem 0.45rem;
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ios-text-faint);
}

.day-rows {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.day-row {
    padding: 0.45rem 0.6rem;
    border: 1px solid transparent;
    border-radius: 0.9rem;
    background-color: var(--ios-srf-muted);
    transition: background-color 0.18s ease, border-color 0.18s ease;
}

.day-row--rest {
    border-color: var(--ios-line-soft);
    background-color: var(--ios-srf-tint);
}

.day-row__fields {
    display: grid;
    grid-template-columns: 112px 84px minmax(0, 1fr) minmax(0, 1fr) 132px 66px;
    align-items: center;
    gap: 0.6rem;
}

.day-row__toggle {
    display: none;
}
.day-row__summary {
    margin-left: auto;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ios-text-3);
    font-variant-numeric: tabular-nums;
}

.day-row--rest .day-row__summary {
    font-weight: 500;
    color: var(--ios-text-faint);
}

.day-row__chevron {
    flex-shrink: 0;
    color: var(--ios-text-faint);
}

.day-row__name {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 0;
}

.day-row__short {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    flex-shrink: 0;
    border-radius: 0.5rem;
    background-color: var(--ios-tint-soft);
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    color: var(--ios-tint-strong);
}

.day-row--rest .day-row__short {
    background-color: var(--ios-srf-soft);
    color: var(--ios-text-faint);
}

.day-row__label {
    overflow: hidden;
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--ios-text-2);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.day-row--rest .day-row__label {
    color: var(--ios-text-faint);
}

.day-row__switch {
    display: flex;
    align-items: center;
}

.day-row__field {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    min-width: 0;
}

.day-control {
    width: 100%;
}

.day-row__fields :deep(.el-date-editor.el-input) {
    width: 100%;
}

.day-row__field--break .ios-stepper {
    width: 100%;
}

.day-row__total {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
}

.day-row__total-value {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--ios-tint-strong);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.day-row--rest .day-row__total-value {
    color: var(--ios-text-ghost);
}

.day-field-label {
    display: none;
}

.day-row__error {
    grid-column: 1 / -1;
    margin: 0;
    font-size: 0.72rem;
    font-weight: 500;
    color: var(--ios-danger-text);
}

/* Resumen semanal */

.weekly-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.85rem;
    padding: 0.9rem 1.1rem;
    border: 1px solid var(--ios-tint-line);
    border-radius: 1.25rem;
    background: linear-gradient(180deg, var(--ios-srf-tint) 0%, var(--ios-tint-soft) 100%);
}

.weekly-summary__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: 0.85rem;
    background-color: var(--ios-srf-solid);
    box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.18);
    color: var(--ios-tint-strong);
}

.weekly-summary__info {
    min-width: 0;
}

.weekly-summary__label {
    margin: 0;
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.09em;
    text-transform: uppercase;
    color: var(--ios-tint-fg);
}

.weekly-summary__value {
    margin: 0.1rem 0 0;
    font-size: 1.35rem;
    font-weight: 700;
    line-height: 1.1;
    color: var(--ios-tint-deep);
}

.weekly-summary__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-left: auto;
}

/* Botón guardar con progreso */

.form-spinner {
    animation: form-spin 0.9s linear infinite;
}

@keyframes form-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Diálogo con cuerpo desplazable */

:global(html .ios-dialog.schedule-dialog) {
    display: flex;
    flex-direction: column;
    max-height: 92vh;
}

:global(html .ios-dialog.schedule-dialog .el-dialog__header),
:global(html .ios-dialog.schedule-dialog .el-dialog__footer) {
    flex: 0 0 auto;
}

:global(html .ios-dialog.schedule-dialog .el-dialog__body) {
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
}

@media (max-width: 820px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .form-block__actions {
        width: 100%;
        margin-left: 0;
    }
}

@media (max-width: 780px) {
    .day-grid-head {
        display: none;
    }

    .day-row {
        margin-bottom: 0.35rem;
        padding: 0.6rem 0.7rem;
        border-color: var(--ios-hairline);
        background-color: var(--ios-srf-solid);
    }

    .day-row--rest {
        background-color: var(--ios-srf-tint);
    }

    .day-row__toggle {
        display: flex;
        align-items: center;
        gap: 0.45rem;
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
        overflow: hidden;
        font-size: 0.68rem;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .day-row__fields {
        display: none;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.6rem;
        margin-top: 0.6rem;
        padding-top: 0.6rem;
        border-top: 1px dashed var(--ios-hairline);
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
        gap: 0.25rem;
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
        color: var(--ios-text-faint);
    }

    .weekly-summary__meta {
        margin-left: 0;
    }
}

@media (max-width: 520px) {
    .form-block {
        padding: 0.85rem;
        border-radius: 1.1rem;
    }

    .preset-chip {
        padding: 0.35rem 0.65rem;
        font-size: 0.7rem;
    }

    .copy-day {
        flex: 1 1 100%;
    }

    .day-row__total {
        grid-column: 1 / -1;
    }

    .weekly-summary {
        gap: 0.6rem;
        padding: 0.8rem 0.9rem;
        border-radius: 1.1rem;
    }

    .weekly-summary__value {
        font-size: 1.2rem;
    }
}
</style>

