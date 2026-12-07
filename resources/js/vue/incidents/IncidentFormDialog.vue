<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { WarningFilled } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    incident: {
        type: Object,
        default: null,
    },
    users: {
        type: Array,
        default: () => [],
    },
    types: {
        type: Array,
        default: () => [],
    },
    statuses: {
        type: Array,
        default: () => [],
    },
    presetType: {
        type: String,
        default: 'retardo',
    },
    presetStatus: {
        type: String,
        default: 'pending',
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
    type: 'retardo',
    occurred_on: '',
    minutes: null,
    reason: '',
    status: 'pending',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.incident?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar incidencia' : 'Nueva incidencia'));

const isRetardo = computed(() => form.type === 'retardo');

const rules = computed(() => ({
    user_id: [{ required: true, message: 'Selecciona al empleado', trigger: 'change' }],
    type: [{ required: true, message: 'Selecciona el tipo', trigger: 'change' }],
    occurred_on: [{ required: true, message: 'Selecciona la fecha', trigger: 'change' }],
    minutes: isRetardo.value
        ? [{ required: true, message: 'Indica los minutos de retardo', trigger: 'change' }]
        : [],
    status: [{ required: true, message: 'Selecciona el estado', trigger: 'change' }],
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
    const source = props.incident;

    Object.assign(form, {
        user_id: source?.user_id ?? props.defaultUserId ?? null,
        type: source?.type ?? props.presetType,
        occurred_on: source?.occurred_on ?? props.defaultDate,
        minutes: source?.minutes ?? null,
        reason: source?.reason ?? '',
        status: source?.status ?? props.presetStatus,
    });

    serverErrors.value = {};
    formRef.value?.clearValidate();
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    const payload = {
        user_id: form.user_id,
        type: form.type,
        occurred_on: form.occurred_on,
        minutes: isRetardo.value ? form.minutes : null,
        reason: form.reason?.trim() || null,
        status: form.status,
    };

    try {
        const response = await sendJson(
            isEditing.value ? props.incident.update_url : props.storeUrl,
            isEditing.value ? 'PUT' : 'POST',
            payload,
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar la incidencia.'));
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
            class="incident-form"
            @submit.prevent="submit"
        >
            <p v-if="conflictLabel && !isRetardo" class="conflict">
                <el-icon :size="14"><WarningFilled /></el-icon>
                <span>
                    Ese día tiene un registro de asistencia ({{ conflictLabel }}). Al guardar la incidencia se
                    quitará el registro de asistencia.
                </span>
            </p>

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

            <div class="form-grid">
                <el-form-item label="Tipo de incidencia" prop="type" :error="serverErrors.type">
                    <el-select v-model="form.type" class="field-full">
                        <el-option
                            v-for="type in types"
                            :key="type.value"
                            :label="type.label"
                            :value="type.value"
                        />
                    </el-select>
                </el-form-item>

                <el-form-item label="Fecha" prop="occurred_on" :error="serverErrors.occurred_on">
                    <el-date-picker
                        v-model="form.occurred_on"
                        type="date"
                        format="DD/MM/YYYY"
                        value-format="YYYY-MM-DD"
                        placeholder="Selecciona la fecha"
                        class="field-full"
                        :clearable="false"
                    />
                </el-form-item>
            </div>

            <el-form-item
                v-if="isRetardo"
                label="Minutos de retardo"
                prop="minutes"
                :error="serverErrors.minutes"
            >
                <el-input-number
                    v-model="form.minutes"
                    :min="1"
                    :max="1440"
                    :step="5"
                    controls-position="right"
                    class="field-full"
                />
                <p class="field-hint">Se suman al total de retardos del periodo.</p>
            </el-form-item>

            <el-form-item label="Detalle u observaciones" prop="reason" :error="serverErrors.reason">
                <el-input
                    v-model="form.reason"
                    type="textarea"
                    :rows="3"
                    maxlength="1000"
                    show-word-limit
                    placeholder="Ej. Llegó 20 minutos tarde por tráfico."
                />
            </el-form-item>

            <el-form-item label="Estado" prop="status" :error="serverErrors.status">
                <el-radio-group v-model="form.status" class="status-group">
                    <el-radio-button
                        v-for="status in statuses"
                        :key="status.value"
                        :value="status.value"
                    >
                        {{ status.label }}
                    </el-radio-button>
                </el-radio-group>
            </el-form-item>
        </el-form>

        <template #footer>
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                {{ isEditing ? 'Guardar cambios' : 'Registrar incidencia' }}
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

.field-full {
    width: 100%;
}

.field-hint {
    margin: 4px 0 0;
    font-size: 0.72rem;
    color: #94a3b8;
}

.status-group {
    display: flex;
    width: 100%;
}

.status-group :deep(.el-radio-button) {
    flex: 1;
}

.status-group :deep(.el-radio-button__inner) {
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

.incident-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: #475569;
}

.incident-form :deep(.el-date-editor.el-input),
.incident-form :deep(.el-input-number) {
    width: 100%;
}

@media (max-width: 640px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
