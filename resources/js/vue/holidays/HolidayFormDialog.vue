<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { Calendar, CircleCheck, InfoFilled, Loading } from '@element-plus/icons-vue';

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
        class="ios-dialog holiday-dialog"
        width="min(620px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <template #header>
            <div class="ios-dialog-head">
                <span class="ios-dialog-head__icon">
                    <el-icon :size="17"><Calendar /></el-icon>
                </span>
                <div class="ios-dialog-head__text">
                    <p class="ios-dialog-head__eyebrow">Calendario laboral</p>
                    <h2 class="ios-dialog-head__title">{{ dialogTitle }}</h2>
                    <p class="ios-dialog-head__hint">
                        {{
                            isEditing
                                ? 'Ajusta el nombre, la fecha o el tipo. La asistencia y los recibos lo toman en cuenta al instante.'
                                : 'Registra el día de descanso obligatorio para que no cuente como falta en la asistencia.'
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
            class="holiday-form"
            @submit.prevent="submit"
        >
            <section class="form-block">
                <header class="form-block__head">
                    <span class="form-block__step">
                        <el-icon :size="13"><Calendar /></el-icon>
                    </span>
                    <div class="form-block__head-text">
                        <p class="form-block__title">Datos del día festivo</p>
                        <p class="form-block__hint">
                            El nombre y la fecha aparecen en el calendario y en los recibos del periodo.
                        </p>
                    </div>
                </header>

                <el-form-item label="Nombre del día festivo" prop="name" :error="serverErrors.name">
                    <el-input
                        v-model="form.name"
                        maxlength="120"
                        show-word-limit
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
            </section>

            <p class="ios-note ios-note--info">
                <el-icon :size="14"><InfoFilled /></el-icon>
                <span>
                    Los días festivos se consideran descanso y no cuentan como falta al calcular la asistencia.
                </span>
            </p>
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
                        {{
                            submitting
                                ? 'Guardando…'
                                : isEditing
                                  ? 'Guardar cambios'
                                  : 'Registrar día festivo'
                        }}
                    </span>
                </button>
            </div>
        </template>
    </el-dialog>
</template>

<style scoped>
.holiday-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.form-block {
    padding: 1rem 1.1rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 1.25rem;
    background-color: var(--ios-srf-solid);
}

.form-block__head {
    display: flex;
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

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 1rem;
}

.field-full {
    width: 100%;
}

.is-spinning {
    animation: holiday-spin 0.9s linear infinite;
}

@keyframes holiday-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Diálogo con cuerpo desplazable, igual que el de horarios */

:global(html .ios-dialog.holiday-dialog) {
    display: flex;
    flex-direction: column;
    max-height: 90vh;
}

:global(html .ios-dialog.holiday-dialog .el-dialog__header),
:global(html .ios-dialog.holiday-dialog .el-dialog__footer) {
    flex: 0 0 auto;
}

:global(html .ios-dialog.holiday-dialog .el-dialog__body) {
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
}

@media (max-width: 640px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .form-block {
        padding: 0.85rem;
        border-radius: 1.1rem;
    }
}
</style>
