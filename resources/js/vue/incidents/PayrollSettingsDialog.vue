<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { Calendar, Check } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    settings: {
        type: Object,
        required: true,
    },
    settingsUrl: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['update:modelValue', 'saved']);

const formRef = ref(null);
const submitting = ref(false);
const serverErrors = ref({});

const form = reactive({
    frequency: 'weekly',
    anchor_date: '',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const frequencies = computed(() => props.settings.frequencies ?? []);

const anchorFieldLabel = computed(() =>
    form.frequency === 'semimonthly' ? 'Mes de inicio' : 'Fecha de inicio',
);

const anchorHint = computed(() => {
    switch (form.frequency) {
        case 'fortnightly':
            return 'Primer día de la primera catorcena. A partir de aquí se cuentan bloques de 14 días.';
        case 'semimonthly':
            return 'Mes desde el que se generan los cortes. Las quincenas siempre van del 1 al 15 y del 16 al último día del mes.';
        default:
            return 'Primer día de la primera semana. A partir de aquí se cuentan bloques de 7 días.';
    }
});

const rules = computed(() => ({
    frequency: [{ required: true, message: 'Selecciona la frecuencia', trigger: 'change' }],
    anchor_date: [{ required: true, message: 'Selecciona la fecha de inicio', trigger: 'change' }],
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
        frequency: props.settings.frequency ?? 'weekly',
        anchor_date: props.settings.anchor_date ?? '',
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
        const response = await sendJson(props.settingsUrl, 'PUT', {
            frequency: form.frequency,
            anchor_date: form.anchor_date,
        });

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudieron guardar los periodos.'));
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
        title="Configurar periodos de nómina"
        width="min(720px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <el-alert
            type="info"
            :closable="false"
            show-icon
            title="La nómina se adapta a tu empresa"
            description="Elige cómo se corta la nómina. Las incidencias y los registros de asistencia se agrupan automáticamente en los periodos que resulten."
        />

        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="settings-form"
            @submit.prevent="submit"
        >
            <el-form-item label="Frecuencia de nómina" prop="frequency" :error="serverErrors.frequency">
                <div class="frequency-grid">
                    <button
                        v-for="option in frequencies"
                        :key="option.value"
                        type="button"
                        class="frequency-card"
                        :class="{ 'frequency-card--active': form.frequency === option.value }"
                        @click="form.frequency = option.value"
                    >
                        <span
                            v-if="form.frequency === option.value"
                            class="frequency-card__check"
                        >
                            <el-icon><Check /></el-icon>
                        </span>
                        <span class="frequency-card__title">{{ option.label }}</span>
                        <span class="frequency-card__days">{{ option.days }} días</span>
                        <span class="frequency-card__description">{{ option.description }}</span>
                    </button>
                </div>
            </el-form-item>

            <el-form-item :label="anchorFieldLabel" prop="anchor_date" :error="serverErrors.anchor_date">
                <el-date-picker
                    v-model="form.anchor_date"
                    type="date"
                    format="DD/MM/YYYY"
                    value-format="YYYY-MM-DD"
                    placeholder="Selecciona la fecha"
                    class="anchor-input"
                    :clearable="false"
                />
                <p class="anchor-hint">
                    <el-icon><Calendar /></el-icon>
                    {{ anchorHint }}
                </p>
            </el-form-item>

            <el-alert
                type="warning"
                :closable="false"
                show-icon
                title="Al guardar se recalculan los periodos"
                description="Las incidencias y asistencias ya capturadas se reagrupan en los nuevos periodos; no se elimina ningún registro."
            />
        </el-form>

        <template #footer>
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                Guardar configuración
            </el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.settings-form {
    margin-top: 18px;
}

.frequency-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    width: 100%;
}

.frequency-card {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 16px 14px;
    border: 1.5px solid #e2e8f0;
    border-radius: 14px;
    background: #fff;
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
    font: inherit;
}

.frequency-card:hover {
    border-color: #c7d2fe;
    box-shadow: 0 12px 24px -18px rgba(79, 70, 229, 0.55);
    transform: translateY(-1px);
}

.frequency-card--active {
    border-color: #6366f1;
    background: #eef2ff;
    box-shadow: 0 14px 28px -20px rgba(79, 70, 229, 0.7);
}

.frequency-card__check {
    position: absolute;
    top: 12px;
    right: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 999px;
    background: #6366f1;
    color: #fff;
    font-size: 0.7rem;
}

.frequency-card__title {
    font-size: 0.95rem;
    font-weight: 600;
    color: #0f172a;
}

.frequency-card__days {
    font-size: 0.72rem;
    font-weight: 600;
    color: #6366f1;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.frequency-card__description {
    margin-top: 4px;
    font-size: 0.76rem;
    line-height: 1.45;
    color: #64748b;
}

.anchor-input {
    width: min(260px, 100%);
}

.anchor-hint {
    display: flex;
    align-items: flex-start;
    gap: 6px;
    width: 100%;
    margin: 6px 0 0;
    font-size: 0.75rem;
    line-height: 1.5;
    color: #94a3b8;
}

.settings-form :deep(.el-form-item__content) {
    flex-wrap: wrap;
}

.settings-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: #475569;
}

.settings-form :deep(.el-alert__title) {
    font-size: 0.82rem;
    font-weight: 600;
}

.settings-form :deep(.el-alert__description) {
    font-size: 0.78rem;
    line-height: 1.5;
}

@media (max-width: 640px) {
    .frequency-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
