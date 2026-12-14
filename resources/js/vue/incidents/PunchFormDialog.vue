<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { CircleCheck, Clock, Loading } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    userId: {
        type: [Number, String],
        default: null,
    },
    userName: {
        type: String,
        default: '',
    },
    /**
     * Registros de asistencia ya cargados en el periodo. Sirven para saber qué
     * marcas del día ya existen y proponer la siguiente.
     */
    records: {
        type: Array,
        default: () => [],
    },
    defaultDate: {
        type: String,
        default: '',
    },
    minDate: {
        type: String,
        default: '',
    },
    maxDate: {
        type: String,
        default: '',
    },
    storeUrl: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['update:modelValue', 'saved']);

/** Orden natural de la jornada: la primera marca libre es la que se propone. */
const PUNCH_ORDER = ['check_in', 'meal_out', 'meal_in', 'check_out'];

const PUNCH_OPTIONS = [
    { value: 'check_in', label: 'Entrada' },
    { value: 'meal_out', label: 'Salida a comer' },
    { value: 'meal_in', label: 'Entrada de comida' },
    { value: 'check_out', label: 'Salida de jornada' },
];

const formRef = ref(null);
const submitting = ref(false);
const serverErrors = ref({});
const typeTouched = ref(false);

const form = reactive({
    date: '',
    time: '',
    event: 'check_in',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const dayRecord = computed(
    () =>
        props.records.find(
            (record) => String(record.user_id) === String(props.userId) && record.date === form.date,
        ) ?? null,
);

const takenEvents = computed(() => {
    const taken = new Set();

    (dayRecord.value?.punches ?? []).forEach((punch) => {
        if (punch.time) {
            taken.add(punch.key);
        }
    });

    return taken;
});

const eventOptions = computed(() =>
    PUNCH_OPTIONS.map((option) => ({
        ...option,
        taken: takenEvents.value.has(option.value),
    })),
);

const rules = {
    date: [{ required: true, message: 'Selecciona la fecha', trigger: 'change' }],
    time: [{ required: true, message: 'Indica la hora', trigger: 'change' }],
    event: [{ required: true, message: 'Selecciona el tipo de registro', trigger: 'change' }],
};

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            hydrate();
        }
    },
);

watch(
    () => form.date,
    () => {
        if (!typeTouched.value) {
            form.event = suggestEvent();
        }
    },
);

function nowTime() {
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');

    return `${hours}:${minutes}`;
}

function isoDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/**
 * Solo se pueden agregar marcas dentro del periodo visible.
 */
function isDisabledDate(date) {
    const iso = isoDate(date);

    return (props.minDate && iso < props.minDate) || (props.maxDate && iso > props.maxDate);
}

/**
 * Entrada cuando el día está vacío, salida a comer cuando ya hay entrada y así
 * sucesivamente: se salta cualquier marca que ya tenga hora.
 */
function suggestEvent() {
    const free = PUNCH_ORDER.find((event) => !takenEvents.value.has(event));

    return free ?? 'check_out';
}

function hydrate() {
    form.date = props.defaultDate;
    form.time = nowTime();
    typeTouched.value = false;
    form.event = suggestEvent();
    serverErrors.value = {};
    formRef.value?.clearValidate();
}

function handleEventChange() {
    typeTouched.value = true;
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    try {
        const response = await sendJson(props.storeUrl, 'POST', {
            user_id: props.userId,
            date: form.date,
            event: form.event,
            time: form.time,
        });

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo agregar el registro.'));
            }

            return;
        }

        emit('saved', { ...response.data, date: form.date, event: form.event });
        visible.value = false;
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
        class="ios-dialog"
        width="min(480px, 94vw)"
        top="8vh"
        append-to-body
        :close-on-click-modal="false"
    >
        <template #header>
            <div class="ios-dialog-head">
                <span class="ios-dialog-head__icon">
                    <el-icon :size="17"><Clock /></el-icon>
                </span>
                <div class="ios-dialog-head__text">
                    <p class="ios-dialog-head__eyebrow">Registros del día</p>
                    <h2 class="ios-dialog-head__title">Agregar registro</h2>
                    <p class="ios-dialog-head__hint">
                        {{ userName || 'Empleado' }} · captura la fecha, la hora y el tipo de marca.
                    </p>
                </div>
            </div>
        </template>

        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="punch-form"
            @submit.prevent="submit"
        >
            <el-form-item label="Fecha" prop="date" :error="serverErrors.date">
                <el-date-picker
                    v-model="form.date"
                    type="date"
                    value-format="YYYY-MM-DD"
                    format="DD/MM/YYYY"
                    placeholder="Selecciona la fecha"
                    :disabled-date="isDisabledDate"
                    class="field-full"
                />
            </el-form-item>

            <el-form-item label="Hora" prop="time" :error="serverErrors.time">
                <el-time-picker
                    v-model="form.time"
                    format="HH:mm"
                    value-format="HH:mm"
                    placeholder="HH:MM"
                    :clearable="false"
                    class="field-full"
                />
            </el-form-item>

            <el-form-item label="Tipo de registro" prop="event" :error="serverErrors.event">
                <el-select
                    v-model="form.event"
                    placeholder="Selecciona el tipo"
                    class="field-full"
                    @change="handleEventChange"
                >
                    <el-option
                        v-for="option in eventOptions"
                        :key="option.value"
                        :label="option.taken ? `${option.label} · ya registrada` : option.label"
                        :value="option.value"
                        :disabled="option.taken"
                    />
                </el-select>
            </el-form-item>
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
                    <el-icon v-if="submitting" :size="15" class="is-spinning"><Loading /></el-icon>
                    <el-icon v-else :size="15"><CircleCheck /></el-icon>
                    <span>{{ submitting ? 'Guardando…' : 'Guardar registro' }}</span>
                </button>
            </div>
        </template>
    </el-dialog>
</template>

<style scoped>
.punch-form {
    display: flex;
    flex-direction: column;
}

.field-full {
    width: 100%;
}

.is-spinning {
    animation: dialog-spin 0.9s linear infinite;
}

@keyframes dialog-spin {
    to {
        transform: rotate(360deg);
    }
}
</style>
