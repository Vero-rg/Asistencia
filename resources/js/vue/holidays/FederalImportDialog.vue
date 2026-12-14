<script setup>
import { computed, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { Check, Download, Warning } from '@element-plus/icons-vue';

import { errorMessage, fetchJson, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    yearOptions: {
        type: Array,
        default: () => [],
    },
    currentYear: {
        type: Number,
        required: true,
    },
    previewUrl: {
        type: String,
        required: true,
    },
    importUrl: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['update:modelValue', 'imported']);

const year = ref(props.currentYear);
const preview = ref([]);
const loading = ref(false);
const importing = ref(false);
const error = ref('');

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const pending = computed(() => preview.value.filter((holiday) => !holiday.already_registered).length);

const registered = computed(() => preview.value.length - pending.value);

watch(
    () => props.modelValue,
    async (isOpen) => {
        if (!isOpen) {
            return;
        }

        year.value = props.currentYear;
        await loadPreview();
    },
);

watch(year, () => {
    if (visible.value) {
        loadPreview();
    }
});

async function loadPreview() {
    loading.value = true;
    error.value = '';
    preview.value = [];

    try {
        const response = await fetchJson(`${props.previewUrl}?year=${year.value}`);

        if (!response.ok) {
            error.value = errorMessage(response, 'No se pudo preparar la vista previa.');

            return;
        }

        preview.value = response.data?.holidays ?? [];
    } catch (fetchError) {
        error.value = 'No se pudo conectar con el servidor.';
    } finally {
        loading.value = false;
    }
}

async function importHolidays() {
    if (pending.value === 0) {
        return;
    }

    importing.value = true;

    try {
        const response = await sendJson(props.importUrl, 'POST', { year: year.value });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudieron importar los días festivos.'));

            return;
        }

        emit('imported', response.data);
    } catch (importError) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        importing.value = false;
    }
}
</script>

<template>
    <el-dialog
        v-model="visible"
        title="Cargar feriados federales"
        width="min(680px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <el-alert
            type="info"
            :closable="false"
            show-icon
            title="Ley Federal del Trabajo (Art. 74)"
            description="Estos son los descansos obligatorios del año, con la fecha exacta de cada uno (incluye los lunes móviles). Se consulta primero una API pública de días festivos y, si no está disponible, se calculan localmente."
        />

        <div class="import-toolbar">
            <span class="import-toolbar__label">Año a cargar</span>
            <el-select v-model="year" class="import-toolbar__select" :disabled="loading || importing">
                <el-option v-for="option in yearOptions" :key="option" :label="String(option)" :value="option" />
            </el-select>

            <el-button :icon="Download" :loading="loading" @click="loadPreview">
                Actualizar
            </el-button>
        </div>

        <div v-if="loading" class="preview-state">
            <el-skeleton :rows="5" animated />
        </div>

        <el-alert
            v-else-if="error"
            type="error"
            :closable="false"
            show-icon
            :title="error"
        />

        <div v-else class="preview-list">
            <div
                v-for="holiday in preview"
                :key="holiday.date"
                class="preview-row"
                :class="{ 'preview-row--registered': holiday.already_registered }"
            >
                <div class="preview-row__date">
                    <span class="preview-row__day">{{ holiday.date_label }}</span>
                    <span class="preview-row__weekday">{{ holiday.weekday_label }}</span>
                </div>

                <span class="preview-row__name">{{ holiday.name }}</span>

                <span v-if="holiday.already_registered" class="preview-row__tag">
                    <el-icon :size="12"><Check /></el-icon>
                    Ya registrado
                </span>
            </div>
        </div>

        <div class="import-summary">
            <div class="import-summary__info">
                <p class="import-summary__title">
                    {{ pending }} feriado(s) por agregar
                </p>
                <p class="import-summary__hint">
                    <template v-if="registered > 0">{{ registered }} ya están registrados y se omitirán.</template>
                    <template v-else>Se agregarán como tipo «Federal» y podrás editarlos después.</template>
                </p>
            </div>

            <el-alert
                v-if="pending === 0 && !loading && !error"
                type="success"
                :closable="false"
                show-icon
                title="Este año ya tiene todos sus feriados"
            />
        </div>

        <template #footer>
            <el-button @click="visible = false">Cancelar</el-button>
            <el-button
                type="primary"
                :icon="pending > 0 ? Download : Warning"
                :loading="importing"
                :disabled="pending === 0 || loading || Boolean(error)"
                @click="importHolidays"
            >
                {{ pending > 0 ? `Agregar ${pending} feriado(s) de ${year}` : 'Nada por agregar' }}
            </el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.import-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin: 18px 0 12px;
}

.import-toolbar__label {
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: var(--ios-text-faint);
}

.import-toolbar__select {
    width: 140px;
}

.preview-state,
.preview-list {
    border: 1px solid var(--ios-line-soft);
    border-radius: 14px;
    padding: 8px;
}

.preview-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
    max-height: 320px;
    overflow-y: auto;
}

.preview-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 10px;
    border-radius: 10px;
}

.preview-row:nth-child(odd) {
    background: var(--ios-srf-muted);
}

.preview-row--registered {
    opacity: 0.62;
}

.preview-row__date {
    display: flex;
    flex-direction: column;
    min-width: 96px;
}

.preview-row__day {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--ios-text-deep);
    font-variant-numeric: tabular-nums;
}

.preview-row__weekday {
    font-size: 0.7rem;
    color: var(--ios-text-faint);
}

.preview-row__name {
    flex: 1;
    font-size: 0.82rem;
    font-weight: 500;
    color: var(--ios-text-2);
}

.preview-row__tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--ios-success-soft);
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--ios-success-text-2);
    white-space: nowrap;
}

.import-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin-top: 14px;
}

.import-summary__info {
    flex: 1;
    min-width: 200px;
}

.import-summary__title {
    margin: 0;
    font-size: 0.9rem;
    font-weight: 650;
    color: var(--ios-text);
}

.import-summary__hint {
    margin: 2px 0 0;
    font-size: 0.74rem;
    color: var(--ios-text-faint);
}

.import-summary :deep(.el-alert) {
    width: auto;
}
</style>
