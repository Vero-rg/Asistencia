<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import { CircleCheck, Clock, Loading, WarningFilled } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    record: {
        type: Object,
        default: null,
    },
    users: {
        type: Array,
        default: () => [],
    },
    defaultDate: {
        type: String,
        default: '',
    },
    defaultUserId: {
        type: [Number, String],
        default: null,
    },
    conflictLabel: {
        type: String,
        default: null,
    },
    storeUrl: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['update:modelValue', 'saved']);

const formRef = ref(null);
const submitting = ref(false);
const serverErrors = ref({});

const form = reactive({
    user_id: null,
    date: '',
    check_in: null,
    meal_out: null,
    meal_in: null,
    check_out: null,
    notes: '',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.record?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar registro de asistencia' : 'Registrar asistencia'));

const rules = computed(() => ({
    user_id: [{ required: true, message: 'Selecciona al empleado', trigger: 'change' }],
    date: [{ required: true, message: 'Selecciona la fecha', trigger: 'change' }],
    check_out: [
        {
            validator: (rule, value, callback) => {
                if (!value || !form.check_in) {
                    callback();

                    return;
                }

                if (String(value) <= String(form.check_in)) {
                    callback(new Error('La salida debe ser posterior a la entrada'));

                    return;
                }

                callback();
            },
            trigger: 'change',
        },
    ],
    meal_in: [
        {
            validator: (rule, value, callback) => {
                if (!value || !form.meal_out) {
                    callback();

                    return;
                }

                if (String(value) <= String(form.meal_out)) {
                    callback(new Error('El regreso debe ser posterior a la salida a comer'));

                    return;
                }

                callback();
            },
            trigger: 'change',
        },
    ],
}));

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            hydrate();
        }
    },
);

function hydrate() {
    const source = props.record;

    Object.assign(form, {
        user_id: source?.user_id ?? props.defaultUserId ?? null,
        date: source?.date ?? props.defaultDate,
        check_in: source?.check_in ?? null,
        meal_out: source?.meal_out ?? null,
        meal_in: source?.meal_in ?? null,
        check_out: source?.check_out ?? null,
        notes: source?.notes ?? '',
    });

    serverErrors.value = {};
    formRef.value?.clearValidate();
}

/**
 * The day holds attendance or an incident, never both: warn before replacing the incident.
 */
async function confirmIncidentRemoval() {
    try {
        await ElMessageBox.confirm(
            `Ese día tiene «${props.conflictLabel}» registrada. Al guardar la asistencia se quitará la incidencia.`,
            'Se quitará la incidencia',
            {
                confirmButtonText: 'Sí, guardar asistencia',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            },
        );

        return true;
    } catch (error) {
        return false;
    }
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    if (props.conflictLabel && !(await confirmIncidentRemoval())) {
        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    const payload = {
        user_id: form.user_id,
        date: form.date,
        check_in: form.check_in || null,
        meal_out: form.meal_out || null,
        meal_in: form.meal_in || null,
        check_out: form.check_out || null,
        notes: form.notes?.trim() || null,
    };

    try {
        const response = await sendJson(
            isEditing.value ? props.record.update_url : props.storeUrl,
            isEditing.value ? 'PUT' : 'POST',
            payload,
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar el registro.'));
            }

            return;
        }

        emit('saved', response.data);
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
        width="min(620px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <template #header>
            <div class="ios-dialog-head">
                <span class="ios-dialog-head__icon">
                    <el-icon :size="17"><Clock /></el-icon>
                </span>
                <div class="ios-dialog-head__text">
                    <p class="ios-dialog-head__eyebrow">Asistencia</p>
                    <h2 class="ios-dialog-head__title">{{ dialogTitle }}</h2>
                    <p class="ios-dialog-head__hint">
                        {{
                            isEditing
                                ? 'Ajusta las horas del día; el retardo se recalcula con la tolerancia configurada.'
                                : 'Captura la entrada, la comida y la salida; el retardo se marca solo si rebasa la tolerancia.'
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
            class="attendance-form"
            @submit.prevent="submit"
        >
            <p v-if="conflictLabel" class="ios-note ios-note--warning">
                <el-icon :size="14"><WarningFilled /></el-icon>
                <span>
                    Ese día tiene «{{ conflictLabel }}» registrada. Al guardar la asistencia se quitará la
                    incidencia.
                </span>
            </p>

            <div class="form-grid">
                <el-form-item label="Empleado" prop="user_id" :error="serverErrors.user_id">
                    <el-select
                        v-model="form.user_id"
                        filterable
                        placeholder="Selecciona al empleado"
                        class="field-full"
                    >
                        <el-option
                            v-for="user in users"
                            :key="user.id"
                            :label="user.name"
                            :value="user.id"
                        >
                            <div class="user-option">
                                <el-avatar :size="24" :src="user.photo_url">{{ user.initials }}</el-avatar>
                                <span class="user-option__name">{{ user.name }}</span>
                                <span class="user-option__meta">#{{ user.employee_number ?? '—' }}</span>
                            </div>
                        </el-option>
                    </el-select>
                </el-form-item>

                <el-form-item label="Fecha" prop="date" :error="serverErrors.date">
                    <el-date-picker
                        v-model="form.date"
                        type="date"
                        format="DD/MM/YYYY"
                        value-format="YYYY-MM-DD"
                        placeholder="Selecciona la fecha"
                        class="field-full"
                        :clearable="false"
                    />
                </el-form-item>
            </div>

            <div class="form-grid">
                <el-form-item label="Entrada" prop="check_in" :error="serverErrors.check_in">
                    <el-time-picker
                        v-model="form.check_in"
                        format="HH:mm"
                        value-format="HH:mm"
                        placeholder="Entrada"
                        class="field-full"
                    />
                </el-form-item>

                <el-form-item label="Salida" prop="check_out" :error="serverErrors.check_out">
                    <el-time-picker
                        v-model="form.check_out"
                        format="HH:mm"
                        value-format="HH:mm"
                        placeholder="Salida"
                        class="field-full"
                    />
                </el-form-item>
            </div>

            <div class="form-grid">
                <el-form-item label="Salida a comer" prop="meal_out" :error="serverErrors.meal_out">
                    <el-time-picker
                        v-model="form.meal_out"
                        format="HH:mm"
                        value-format="HH:mm"
                        placeholder="Inicio de la comida"
                        class="field-full"
                    />
                </el-form-item>

                <el-form-item label="Regreso de comida" prop="meal_in" :error="serverErrors.meal_in">
                    <el-time-picker
                        v-model="form.meal_in"
                        format="HH:mm"
                        value-format="HH:mm"
                        placeholder="Fin de la comida"
                        class="field-full"
                    />
                </el-form-item>
            </div>

            <el-form-item label="Notas" prop="notes" :error="serverErrors.notes">
                <el-input
                    v-model="form.notes"
                    type="textarea"
                    :rows="2"
                    maxlength="500"
                    show-word-limit
                    placeholder="Observaciones del registro (opcional)."
                />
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
                    <span>
                        {{ submitting ? 'Guardando…' : isEditing ? 'Guardar cambios' : 'Guardar registro' }}
                    </span>
                </button>
            </div>
        </template>
    </el-dialog>
</template>

<style scoped>
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 18px;
}

/* El aviso de incidencia necesita aire respecto a los campos de empleado y fecha */
.attendance-form > p.ios-note {
    margin: 0 0 1.25rem;
}

.field-full {
    width: 100%;
}

.user-option {
    display: flex;
    align-items: center;
    gap: 8px;
}

.user-option__name {
    font-weight: 500;
    color: var(--ios-text-deep);
}

.user-option__meta {
    margin-left: auto;
    font-size: 0.72rem;
    color: var(--ios-text-faint);
}

.is-spinning {
    animation: dialog-spin 0.9s linear infinite;
}

@keyframes dialog-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 640px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
