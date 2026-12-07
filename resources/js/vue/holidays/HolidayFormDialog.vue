<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    holiday: {
        type: Object,
        default: null,
    },
    types: {
        type: Array,
        default: () => [],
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
    name: '',
    date: '',
    type: 'federal',
    notes: '',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.holiday?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar día festivo' : 'Nuevo día festivo'));

const rules = computed(() => ({
    name: [{ required: true, message: 'Escribe el nombre del día festivo', trigger: 'blur' }],
    date: [{ required: true, message: 'Selecciona la fecha', trigger: 'change' }],
    type: [{ required: true, message: 'Selecciona el tipo', trigger: 'change' }],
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
    Object.assign(form, {
        name: props.holiday?.name ?? '',
        date: props.holiday?.date ?? '',
        type: props.holiday?.type ?? 'federal',
        notes: props.holiday?.notes ?? '',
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
        name: form.name.trim(),
        date: form.date,
        type: form.type,
        notes: form.notes?.trim() || null,
    };

    try {
        const response = await sendJson(
            isEditing.value ? props.holiday.update_url : props.storeUrl,
            isEditing.value ? 'PUT' : 'POST',
            payload,
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar el día festivo.'));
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
        width="min(560px, 94vw)"
        top="8vh"
        :close-on-click-modal="false"
        class="holiday-dialog"
    >
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="holiday-form"
            @submit.prevent="submit"
        >
            <el-form-item label="Nombre del día festivo" prop="name" :error="serverErrors.name">
                <el-input
                    v-model="form.name"
                    maxlength="120"
                    placeholder="Ej. Día de la Independencia"
                />
            </el-form-item>

            <div class="form-grid">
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

                <el-form-item label="Tipo" prop="type" :error="serverErrors.type">
                    <el-select v-model="form.type" class="field-full">
                        <el-option
                            v-for="type in types"
                            :key="type.value"
                            :label="type.label"
                            :value="type.value"
                        />
                    </el-select>
                </el-form-item>
            </div>

            <el-form-item label="Notas" prop="notes" :error="serverErrors.notes">
                <el-input
                    v-model="form.notes"
                    type="textarea"
                    :rows="2"
                    maxlength="500"
                    show-word-limit
                    placeholder="Detalle opcional: empresa, local, etc."
                />
            </el-form-item>

            <el-alert
                type="info"
                :closable="false"
                show-icon
                title="Descanso obligatorio"
                description="Los días festivos se consideran descanso y no cuentan como falta al calcular la asistencia."
            />
        </el-form>

        <template #footer>
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                {{ isEditing ? 'Guardar cambios' : 'Registrar día festivo' }}
            </el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 18px;
}

.field-full {
    width: 100%;
}

.holiday-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: var(--ios-text-3);
}

.holiday-form :deep(.el-alert__title) {
    font-size: 0.82rem;
    font-weight: 600;
}

.holiday-form :deep(.el-alert__description) {
    font-size: 0.78rem;
    line-height: 1.5;
}

@media (max-width: 560px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    :global(.holiday-dialog) {
        width: 94vw !important;
        max-height: 90vh;
        display: flex;
        flex-direction: column;
    }

    :global(.holiday-dialog .el-dialog__body) {
        overflow-y: auto;
        overscroll-behavior: contain;
    }

    :global(.holiday-dialog .el-dialog__footer) {
        display: flex;
        flex-direction: column-reverse;
        gap: 8px;
    }

    :global(.holiday-dialog .el-dialog__footer .el-button) {
        width: 100%;
        margin-left: 0;
    }
}
</style>
