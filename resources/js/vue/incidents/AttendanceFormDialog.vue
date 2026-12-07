<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import { WarningFilled } from '@element-plus/icons-vue';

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
    statuses: {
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
    status: 'present',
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
    status: [{ required: true, message: 'Selecciona el estado', trigger: 'change' }],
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
        status: source?.status ?? 'present',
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
        status: form.status,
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
        width="min(620px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="attendance-form"
            @submit.prevent="submit"
        >
            <p v-if="conflictLabel" class="conflict">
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

            <div class="form-grid form-grid--three">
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

                <el-form-item label="Estado" prop="status" :error="serverErrors.status">
                    <el-select v-model="form.status" class="field-full">
                        <el-option
                            v-for="status in statuses"
                            :key="status.value"
                            :label="status.label"
                            :value="status.value"
                        />
                    </el-select>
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
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                {{ isEditing ? 'Guardar cambios' : 'Guardar registro' }}
            </el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.conflict {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    margin: 0 0 14px;
    padding: 9px 12px;
    border-radius: 12px;
    background: #fff7ed;
    font-size: 0.76rem;
    line-height: 1.35;
    color: #9a3412;
    box-shadow: inset 0 0 0 1px #fed7aa;
}

.conflict :deep(.el-icon) {
    margin-top: 2px;
    flex-shrink: 0;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 18px;
}

.form-grid--three {
    grid-template-columns: repeat(3, minmax(0, 1fr));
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
    color: #1e293b;
}

.user-option__meta {
    margin-left: auto;
    font-size: 0.72rem;
    color: #94a3b8;
}

.attendance-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: #475569;
}

.attendance-form :deep(.el-date-editor) {
    width: 100%;
}

@media (max-width: 640px) {
    .form-grid,
    .form-grid--three {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
