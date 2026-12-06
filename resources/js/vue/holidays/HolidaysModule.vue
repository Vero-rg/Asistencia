<script setup>
import { computed, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    Calendar,
    Delete,
    Download,
    EditPen,
    Flag,
    Plus,
    Refresh,
    Search,
    Sunny,
    Timer,
} from '@element-plus/icons-vue';

import FederalImportDialog from './FederalImportDialog.vue';
import HolidayFormDialog from './HolidayFormDialog.vue';
import { errorMessage, sendDelete } from './api';

const props = defineProps({
    holidays: {
        type: Array,
        default: () => [],
    },
    types: {
        type: Array,
        default: () => [],
    },
    yearOptions: {
        type: Array,
        default: () => [],
    },
    currentYear: {
        type: Number,
        required: true,
    },
    storeUrl: {
        type: String,
        required: true,
    },
    importUrl: {
        type: String,
        required: true,
    },
    previewUrl: {
        type: String,
        required: true,
    },
});

const TYPE_TYPES = {
    federal: 'primary',
    local: 'warning',
    company: 'info',
};

const rows = ref([...props.holidays]);
const search = ref('');
const yearFilter = ref(props.currentYear);
const typeFilter = ref('');
const formVisible = ref(false);
const editingHoliday = ref(null);
const importVisible = ref(false);
const deletingId = ref(null);

const nextHoliday = computed(() => {
    const upcoming = rows.value
        .filter((holiday) => holiday.is_upcoming)
        .sort((first, second) => first.days_until - second.days_until);

    return upcoming[0] ?? null;
});

const stats = computed(() => [
    {
        key: 'total',
        label: 'Días festivos',
        value: rows.value.length,
        hint: null,
        icon: Calendar,
        tone: 'indigo',
    },
    {
        key: 'federal',
        label: 'Federales (LFT)',
        value: rows.value.filter((holiday) => holiday.type === 'federal').length,
        hint: null,
        icon: Flag,
        tone: 'violet',
    },
    {
        key: 'year',
        label: `En ${props.currentYear}`,
        value: rows.value.filter((holiday) => holiday.year === props.currentYear).length,
        hint: null,
        icon: Sunny,
        tone: 'amber',
    },
    {
        key: 'next',
        label: 'Próximo feriado',
        value: nextHoliday.value?.when_label ?? '—',
        hint: nextHoliday.value?.name ?? null,
        icon: Timer,
        tone: 'emerald',
    },
]);

const filteredHolidays = computed(() => {
    const term = search.value.trim().toLowerCase();

    return rows.value.filter((holiday) => {
        if (yearFilter.value !== 'all' && holiday.year !== Number(yearFilter.value)) {
            return false;
        }

        if (typeFilter.value && holiday.type !== typeFilter.value) {
            return false;
        }

        if (!term) {
            return true;
        }

        return [holiday.name, holiday.notes, holiday.date_label, holiday.weekday_label, holiday.month_label]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term));
    });
});

const yearGroups = computed(() => {
    const groups = new Map();

    filteredHolidays.value.forEach((holiday) => {
        if (!groups.has(holiday.year)) {
            groups.set(holiday.year, []);
        }

        groups.get(holiday.year).push(holiday);
    });

    return Array.from(groups, ([year, items]) => ({ year, items }))
        .sort((first, second) => first.year - second.year);
});

function typeTag(type) {
    return TYPE_TYPES[type] ?? 'info';
}

function whenTone(holiday) {
    if (!holiday.is_upcoming) {
        return 'past';
    }

    if (holiday.days_until === 0) {
        return 'today';
    }

    return holiday.days_until <= 30 ? 'soon' : 'later';
}

function openCreate() {
    editingHoliday.value = null;
    formVisible.value = true;
}

function openEdit(holiday) {
    editingHoliday.value = holiday;
    formVisible.value = true;
}

function handleSaved(payload) {
    const saved = payload?.holiday;

    if (saved) {
        const index = rows.value.findIndex((row) => row.id === saved.id);

        if (index === -1) {
            rows.value = [...rows.value, saved].sort((first, second) => first.date.localeCompare(second.date));
        } else {
            rows.value.splice(index, 1, saved);
            rows.value = [...rows.value].sort((first, second) => first.date.localeCompare(second.date));
        }

        yearFilter.value = saved.year;
    }

    formVisible.value = false;
    ElMessage.success(payload?.message ?? 'Día festivo guardado.');
}

function handleImported(payload) {
    if (Array.isArray(payload?.holidays)) {
        rows.value = payload.holidays;
    }

    if (payload?.year) {
        yearFilter.value = payload.year;
    }

    importVisible.value = false;
    ElMessage.success(payload?.message ?? 'Días festivos importados.');
}

async function confirmDelete(holiday) {
    try {
        await ElMessageBox.confirm(
            `Se eliminará «${holiday.name}» del ${holiday.date_label}. Esta acción no se puede deshacer.`,
            'Eliminar día festivo',
            {
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
                confirmButtonClass: 'el-button--danger',
            },
        );
    } catch (error) {
        return;
    }

    deletingId.value = holiday.id;

    try {
        const response = await sendDelete(holiday.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el día festivo.'));

            return;
        }

        rows.value = rows.value.filter((row) => row.id !== holiday.id);
        ElMessage.success(response.data?.message ?? 'Día festivo eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingId.value = null;
    }
}
</script>

<template>
    <div class="holidays-module">
        <div class="holidays-toolbar">
            <el-input
                v-model="search"
                class="holidays-search"
                placeholder="Buscar por nombre, mes o fecha"
                clearable
                :prefix-icon="Search"
            />

            <el-select v-model="yearFilter" class="holidays-filter">
                <el-option label="Todos los años" value="all" />
                <el-option
                    v-for="option in yearOptions"
                    :key="option"
                    :label="String(option)"
                    :value="option"
                />
            </el-select>

            <el-select v-model="typeFilter" class="holidays-filter" placeholder="Todos los tipos" clearable>
                <el-option
                    v-for="type in types"
                    :key="type.value"
                    :label="type.label"
                    :value="type.value"
                />
            </el-select>

            <div class="holidays-toolbar__actions">
                <el-button :icon="Refresh" @click="search = ''; typeFilter = ''">Limpiar</el-button>
                <el-button plain type="primary" :icon="Download" @click="importVisible = true">
                    Cargar feriados federales
                </el-button>
                <el-button type="primary" :icon="Plus" @click="openCreate">
                    Nuevo día festivo
                </el-button>
            </div>
        </div>

        <div class="stats-grid">
            <div
                v-for="stat in stats"
                :key="stat.key"
                class="stat-card"
                :class="`stat-card--${stat.tone}`"
            >
                <span class="stat-card__icon">
                    <el-icon :size="20"><component :is="stat.icon" /></el-icon>
                </span>
                <div class="stat-card__body">
                    <p class="stat-card__value">{{ stat.value }}</p>
                    <p class="stat-card__label">{{ stat.label }}</p>
                    <p v-if="stat.hint" class="stat-card__hint">{{ stat.hint }}</p>
                </div>
            </div>
        </div>

        <div v-if="yearGroups.length" class="year-groups">
            <section v-for="group in yearGroups" :key="group.year" class="year-group">
                <header class="year-group__head">
                    <h2 class="year-group__title">{{ group.year }}</h2>
                    <span class="year-group__count">{{ group.items.length }} día(s)</span>
                    <span class="year-group__line"></span>
                </header>

                <div class="holiday-grid">
                    <article
                        v-for="holiday in group.items"
                        :key="holiday.id"
                        class="holiday-card"
                        :class="{ 'holiday-card--past': !holiday.is_upcoming }"
                    >
                        <div class="holiday-card__date">
                            <span class="holiday-card__day">{{ holiday.day_label }}</span>
                            <span class="holiday-card__month">{{ holiday.month_short }}</span>
                        </div>

                        <div class="holiday-card__body">
                            <div class="holiday-card__head">
                                <h3 class="holiday-card__name">{{ holiday.name }}</h3>
                                <el-tag :type="typeTag(holiday.type)" effect="light" round size="small">
                                    {{ holiday.type_label }}
                                </el-tag>
                            </div>

                            <p class="holiday-card__meta">
                                {{ holiday.weekday_label }} · {{ holiday.month_label }}
                                <template v-if="holiday.source !== 'manual'">
                                    <span class="holiday-card__dot">·</span>
                                    {{ holiday.source_label }}
                                </template>
                            </p>

                            <p v-if="holiday.notes" class="holiday-card__notes">{{ holiday.notes }}</p>
                        </div>

                        <div class="holiday-card__side">
                            <span :class="['when-chip', `when-chip--${whenTone(holiday)}`]">
                                {{ holiday.when_label }}
                            </span>

                            <div class="holiday-card__actions">
                                <el-tooltip content="Editar" placement="top">
                                    <el-button link type="primary" :icon="EditPen" @click="openEdit(holiday)" />
                                </el-tooltip>
                                <el-tooltip content="Eliminar" placement="top">
                                    <el-button
                                        link
                                        type="danger"
                                        :icon="Delete"
                                        :loading="deletingId === holiday.id"
                                        @click="confirmDelete(holiday)"
                                    />
                                </el-tooltip>
                            </div>
                        </div>
                    </article>
                </div>
            </section>
        </div>

        <div v-else class="holidays-empty">
            <el-empty
                :image-size="96"
                :description="
                    rows.length
                        ? 'No hay días festivos con esos filtros.'
                        : 'Todavía no hay días festivos registrados para este año.'
                "
            />

            <div class="holidays-empty__actions">
                <el-button plain type="primary" :icon="Download" @click="importVisible = true">
                    Cargar feriados federales
                </el-button>
                <el-button type="primary" :icon="Plus" @click="openCreate">
                    Agregar manualmente
                </el-button>
            </div>
        </div>

        <HolidayFormDialog
            v-model="formVisible"
            :holiday="editingHoliday"
            :types="types"
            :store-url="storeUrl"
            @saved="handleSaved"
        />

        <FederalImportDialog
            v-model="importVisible"
            :year-options="yearOptions"
            :current-year="currentYear"
            :preview-url="previewUrl"
            :import-url="importUrl"
            @imported="handleImported"
        />
    </div>
</template>

<style scoped>
.holidays-module {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.holidays-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    padding: 16px 18px;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 45px -40px rgba(15, 23, 42, 0.45);
}

.holidays-search {
    width: min(280px, 100%);
}

.holidays-filter {
    width: 150px;
}

.holidays-toolbar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-left: auto;
}

/* Métricas */
.stats-grid {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 18px;
    border: 1px solid #e6eaf2;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 16px 32px -32px rgba(15, 23, 42, 0.5);
}

.stat-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    border-radius: 13px;
    flex-shrink: 0;
}

.stat-card--indigo .stat-card__icon {
    background: #eef2ff;
    color: #4f46e5;
}

.stat-card--violet .stat-card__icon {
    background: #f5f3ff;
    color: #7c3aed;
}

.stat-card--amber .stat-card__icon {
    background: #fffbeb;
    color: #d97706;
}

.stat-card--emerald .stat-card__icon {
    background: #ecfdf5;
    color: #059669;
}

.stat-card__body {
    display: flex;
    flex-direction: column;
    line-height: 1.25;
    min-width: 0;
}

.stat-card__value {
    margin: 0;
    font-size: 1.45rem;
    font-weight: 650;
    color: #0f172a;
}

.stat-card__label {
    margin: 0;
    font-size: 0.76rem;
    color: #64748b;
}

.stat-card__hint {
    margin: 2px 0 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.7rem;
    font-weight: 600;
    color: #475569;
}

/* Años */
.year-groups {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.year-group__head {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}

.year-group__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: #0f172a;
}

.year-group__count {
    padding: 2px 9px;
    border-radius: 999px;
    background: #eef2f7;
    font-size: 0.7rem;
    font-weight: 700;
    color: #475569;
}

.year-group__line {
    flex: 1;
    height: 1px;
    background: linear-gradient(to right, #e2e8f0, rgba(226, 232, 240, 0));
}

/* Tarjetas */
.holiday-grid {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
}

.holiday-card {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 14px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 20px 40px -40px rgba(15, 23, 42, 0.5);
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}

.holiday-card:hover {
    transform: translateY(-2px);
    border-color: #dbe1ec;
    box-shadow: 0 26px 48px -38px rgba(15, 23, 42, 0.55);
}

.holiday-card--past {
    background: #fcfdff;
}

.holiday-card__date {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 58px;
    height: 62px;
    flex-shrink: 0;
    border-radius: 14px;
    background: linear-gradient(160deg, #eef2ff 0%, #e0e7ff 100%);
    border: 1px solid #e0e7ff;
}

.holiday-card--past .holiday-card__date {
    background: #f1f5f9;
    border-color: #e2e8f0;
}

.holiday-card__day {
    font-size: 1.35rem;
    font-weight: 700;
    line-height: 1;
    color: #3730a3;
    font-variant-numeric: tabular-nums;
}

.holiday-card--past .holiday-card__day {
    color: #64748b;
}

.holiday-card__month {
    margin-top: 3px;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #6366f1;
}

.holiday-card--past .holiday-card__month {
    color: #94a3b8;
}

.holiday-card__body {
    min-width: 0;
    flex: 1;
}

.holiday-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.holiday-card__name {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 650;
    color: #0f172a;
    overflow-wrap: anywhere;
}

.holiday-card__meta {
    margin: 3px 0 0;
    font-size: 0.73rem;
    color: #64748b;
}

.holiday-card__dot {
    margin: 0 3px;
    color: #cbd5e1;
}

.holiday-card__notes {
    margin: 6px 0 0;
    font-size: 0.74rem;
    line-height: 1.45;
    color: #94a3b8;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.holiday-card__side {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    justify-content: space-between;
    gap: 8px;
    align-self: stretch;
    flex-shrink: 0;
}

.when-chip {
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    white-space: nowrap;
}

.when-chip--today {
    background: #ecfdf5;
    color: #047857;
}

.when-chip--soon {
    background: #fffbeb;
    color: #b45309;
}

.when-chip--later {
    background: #eef2ff;
    color: #4338ca;
}

.when-chip--past {
    background: #f1f5f9;
    color: #94a3b8;
}

.holiday-card__actions {
    display: flex;
    gap: 2px;
}

.holidays-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 32px 20px 40px;
    border: 1px dashed #dbe1ec;
    border-radius: 20px;
    background: #fff;
}

.holidays-empty__actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 8px;
}

@media (max-width: 900px) {
    .holidays-toolbar__actions {
        width: 100%;
        margin-left: 0;
    }
}

@media (max-width: 640px) {
    .holidays-search,
    .holidays-filter {
        width: 100%;
    }

    .holidays-toolbar__actions :deep(.el-button) {
        flex: 1 1 100%;
        min-width: 0;
        margin-left: 0;
    }

    .holiday-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
