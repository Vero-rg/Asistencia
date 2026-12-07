<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { Key } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    permission: {
        type: Object,
        default: null,
    },
    modules: {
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
    module: 'users',
    description: '',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.permission?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar permiso' : 'Nuevo permiso'));

const rules = computed(() => ({
    name: [{ required: true, message: 'Escribe el nombre del permiso', trigger: 'blur' }],
    module: [{ required: true, message: 'Selecciona el módulo', trigger: 'change' }],
}));

const keyPreview = computed(() => {
    if (isEditing.value) {
        return props.permission.key;
    }

    const base = form.name
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    return `${form.module}.${base || 'permiso'}`;
});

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
        name: props.permission?.name ?? '',
        module: props.permission?.module ?? props.modules[0]?.value ?? 'users',
        description: props.permission?.description ?? '',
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

    try {
        const response = await sendJson(
            isEditing.value ? props.permission.update_url : props.storeUrl,
            isEditing.value ? 'PUT' : 'POST',
            {
                name: form.name.trim(),
                module: form.module,
                description: form.description?.trim() || null,
            },
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar el permiso.'));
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
        class="permission-dialog"
    >
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="permission-form"
            @submit.prevent="submit"
        >
            <div class="form-grid">
                <el-form-item label="Módulo" prop="module" :error="serverErrors.module">
                    <el-select v-model="form.module" class="field-full" :disabled="isEditing">
                        <el-option
                            v-for="module in modules"
                            :key="module.value"
                            :label="module.label"
                            :value="module.value"
                        />
                    </el-select>
                </el-form-item>

                <el-form-item label="Nombre del permiso" prop="name" :error="serverErrors.name">
                    <el-input
                        v-model="form.name"
                        maxlength="80"
                        placeholder="Ej. Exportar reportes"
                    />
                </el-form-item>
            </div>

            <el-form-item label="Descripción" prop="description" :error="serverErrors.description">
                <el-input
                    v-model="form.description"
                    type="textarea"
                    :rows="2"
                    maxlength="255"
                    show-word-limit
                    placeholder="¿Qué permite hacer este permiso?"
                />
            </el-form-item>

            <div class="key-preview">
                <el-icon><Key /></el-icon>
                <span class="key-preview__label">Clave interna</span>
                <code class="key-preview__value">{{ keyPreview }}</code>
            </div>

            <el-alert
                type="info"
                :closable="false"
                show-icon
                title="Asigna este permiso a los roles"
                description="Después de crearlo, edita los roles para marcar quién puede usarlo."
            />
        </el-form>

        <template #footer>
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                {{ isEditing ? 'Guardar cambios' : 'Crear permiso' }}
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

.permission-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: var(--ios-text-3);
}

.permission-form :deep(.el-alert__title) {
    font-size: 0.82rem;
    font-weight: 600;
}

.permission-form :deep(.el-alert__description) {
    font-size: 0.78rem;
    line-height: 1.5;
}

.key-preview {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-bottom: 16px;
    padding: 10px 12px;
    border: 1px dashed var(--ios-line);
    border-radius: 12px;
    background: var(--ios-srf-muted);
    color: var(--ios-text-muted);
}

.key-preview__label {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--ios-text-faint);
}

.key-preview__value {
    padding: 2px 8px;
    border-radius: 6px;
    background: var(--ios-tint-soft);
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ios-tint-strong);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}

@media (max-width: 560px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    :global(.permission-dialog) {
        width: 94vw !important;
        max-height: 90vh;
        display: flex;
        flex-direction: column;
    }

    :global(.permission-dialog .el-dialog__body) {
        overflow-y: auto;
        overscroll-behavior: contain;
    }

    :global(.permission-dialog .el-dialog__footer) {
        display: flex;
        flex-direction: column-reverse;
        gap: 8px;
    }

    :global(.permission-dialog .el-dialog__footer .el-button) {
        width: 100%;
        margin-left: 0;
    }
}
</style>
