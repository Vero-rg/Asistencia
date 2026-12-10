<script setup>
import { computed, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowUp,
    Calendar,
    Download,
    Filter,
    Flag,
    Plus,
    Search,
    Sunny,
    Timer,
} from '@element-plus/icons-vue';

import IconAction from '../components/IconAction.vue';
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
const statsOpen = ref(false);
const filtersOpen = ref(false);

const activeFiltersCount = computed(() => (typeFilter.value ? 1 : 0) + (String(yearFilter.value) === 'all' ? 1 : 0));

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
        shortLabel: 'Festivos',
        value: rows.value.length,
        hint: null,
        icon: Calendar,
        tone: 'indigo',
    },
    {
        key: 'federal',
        label: 'Federales (LFT)',
        shortLabel: 'Federales',
        value: rows.value.filter((holiday) => holiday.type === 'federal').length,
        hint: null,
        icon: Flag,
        tone: 'violet',
    },
    {
        key: 'year',
        label: `En ${props.currentYear}`,
        shortLabel: 'Año',
        value: rows.value.filter((holiday) => holiday.year === props.currentYear).length,
        hint: null,
        icon: Sunny,
        tone: 'amber',
    },
    {
        key: 'next',
        label: 'Próximo feriado',
        shortLabel: 'Próximo',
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

            <button
                type="button"
                class="filters-toggle"
                :class="{ 'is-active': activeFiltersCount > 0 }"
                :aria-expanded="filtersOpen"
                @click="filtersOpen = !filtersOpen"
            >
                <el-icon :size="13"><Filter /></el-icon>
                Filtros
                <span v-if="activeFiltersCount" class="filters-toggle__count">{{ activeFiltersCount }}</span>
                <el-icon :size="11">
                    <ArrowUp v-if="filtersOpen" />
                    <ArrowDown v-else />
                </el-icon>
            </button>

            <div class="holidays-filters" :class="{ 'is-open': filtersOpen }">
                <el-select v-model="yearFilter" class="holidays-filter">
                    <el-option label="Todos los años" value="all" />
                    <el-option
                        v-for="option in yearOptions"
                        :key="option"
                        :label="String(option)"
                        :value="option"
                    />
                </el-select>

                <el-select
                    v-model="typeFilter"
                    class="holidays-filter"
                    placeholder="Todos los tipos"
                    clearable
                >
                    <el-option
                        v-for="type in types"
                        :key="type.value"
                        :label="type.label"
                        :value="type.value"
                    />
                </el-select>
            </div>

            <div class="holidays-toolbar__actions">
                <el-button plain type="primary" :icon="Download" @click="importVisible = true">
                    <span class="holidays-import-label">Cargar feriados federales</span>
                    <span class="holidays-import-label--short">Importar</span>
                </el-button>
                <el-button type="primary" :icon="Plus" @click="openCreate">
                    <span class="holidays-create-label">Nuevo día festivo</span>
                    <span class="holidays-create-label--short">Nuevo</span>
                </el-button>
            </div>
        </div>

        <button
            type="button"
            class="stats-summary"
            :aria-expanded="statsOpen"
            @click="statsOpen = !statsOpen"
        >
            <span class="stats-summary__chips">
                <span v-for="stat in stats" :key="stat.key" class="stats-summary__chip">
                    <strong>{{ stat.value }}</strong>
                    {{ stat.shortLabel ?? stat.label }}
                </span>
            </span>
            <span class="stats-summary__toggle">
                <span class="stats-summary__toggle-text">{{ statsOpen ? 'Ocultar' : 'Resumen' }}</span>
                <el-icon :size="11">
                    <ArrowUp v-if="statsOpen" />
                    <ArrowDown v-else />
                </el-icon>
            </span>
        </button>

        <div class="stats-grid" :class="{ 'is-open': statsOpen }">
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
                                <IconAction
                                    icon="edit"
                                    :label="`Editar ${holiday.name}`"
                                    hint="Editar"
                                    @click="openEdit(holiday)"
                                />

                                <IconAction
                                    icon="trash"
                                    tone="danger"
                                    :label="`Eliminar ${holiday.name}`"
                                    hint="Eliminar"
                                    :loading="deletingId === holiday.id"
                                    @click="confirmDelete(holiday)"
                                />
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
    border: 1px solid var(--ios-line);
    border-radius: 18px;
    background: var(--ios-srf-solid);
    box-shadow: 0 20px 45px -40px rgba(15, 23, 42, 0.45);
}

.holidays-search {
    width: min(280px, 100%);
}

.holidays-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.filters-toggle {
    display: none;
    align-items: center;
    gap: 5px;
    padding: 6px 11px;
    border: 1px solid var(--ios-line);
    border-radius: 10px;
    background: var(--ios-srf-solid);
    font: inherit;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ios-text-3);
    cursor: pointer;
}

.filters-toggle.is-active {
    border-color: var(--ios-tint-line);
    background: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.filters-toggle__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 16px;
    height: 16px;
    padding: 0 4px;
    border-radius: 999px;
    background: var(--ios-accent-from);
    font-size: 0.62rem;
    font-weight: 700;
    color: #fff;
}

.holidays-import-label--short,
.holidays-create-label--short {
    display: none;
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
.stats-summary {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--ios-line);
    border-radius: 14px;
    background: var(--ios-srf-solid);
    box-shadow: 0 16px 32px -32px rgba(15, 23, 42, 0.5);
    cursor: pointer;
    text-align: left;
}

.stats-summary__chips {
    display: flex;
    flex: 1 1 auto;
    flex-wrap: wrap;
    gap: 4px 5px;
    min-width: 0;
}

.stats-summary__chip {
    display: inline-flex;
    align-items: baseline;
    gap: 4px;
    padding: 3px 8px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--ios-text-3);
    white-space: nowrap;
}

.stats-summary__chip strong {
    font-size: 0.82rem;
    color: var(--ios-text);
}

.stats-summary__toggle {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    gap: 3px;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ios-tint-fg);
    white-space: nowrap;
}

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
    border: 1px solid var(--ios-line-soft);
    border-radius: 16px;
    background: var(--ios-srf-solid);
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
    background: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
}

.stat-card--violet .stat-card__icon {
    background: var(--ios-violet-soft);
    color: var(--ios-violet);
}

.stat-card--amber .stat-card__icon {
    background: var(--ios-warning-soft);
    color: var(--ios-warning-text-3);
}

.stat-card--emerald .stat-card__icon {
    background: var(--ios-success-soft);
    color: var(--ios-success-text-2);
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
    color: var(--ios-text);
}

.stat-card__label {
    margin: 0;
    font-size: 0.76rem;
    color: var(--ios-text-muted);
}

.stat-card__hint {
    margin: 2px 0 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.7rem;
    font-weight: 600;
    color: var(--ios-text-3);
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
    color: var(--ios-text);
}

.year-group__count {
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--ios-srf-alt);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ios-text-3);
}

.year-group__line {
    flex: 1;
    height: 1px;
    background: linear-gradient(to right, var(--ios-srf-strong), rgba(226, 232, 240, 0));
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
    border: 1px solid var(--ios-line);
    border-radius: 16px;
    background: var(--ios-srf-solid);
    box-shadow: 0 20px 40px -40px rgba(15, 23, 42, 0.5);
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}

.holiday-card:hover {
    transform: translateY(-2px);
    border-color: var(--ios-line);
    box-shadow: 0 26px 48px -38px rgba(15, 23, 42, 0.55);
}

.holiday-card--past {
    background: var(--ios-srf-tint);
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
    background: linear-gradient(160deg, var(--ios-tint-soft) 0%, var(--ios-tint-soft-2) 100%);
    border: 1px solid var(--ios-tint-line);
}

.holiday-card--past .holiday-card__date {
    background: var(--ios-srf-soft);
    border-color: var(--ios-line);
}

.holiday-card__day {
    font-size: 1.35rem;
    font-weight: 700;
    line-height: 1;
    color: var(--ios-tint-deep);
    font-variant-numeric: tabular-nums;
}

.holiday-card--past .holiday-card__day {
    color: var(--ios-text-muted);
}

.holiday-card__month {
    margin-top: 3px;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ios-tint-fg);
}

.holiday-card--past .holiday-card__month {
    color: var(--ios-text-faint);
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
    color: var(--ios-text);
    overflow-wrap: anywhere;
}

.holiday-card__meta {
    margin: 3px 0 0;
    font-size: 0.73rem;
    color: var(--ios-text-muted);
}

.holiday-card__dot {
    margin: 0 3px;
    color: var(--ios-text-ghost);
}

.holiday-card__notes {
    margin: 6px 0 0;
    font-size: 0.74rem;
    line-height: 1.45;
    color: var(--ios-text-faint);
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
    background: var(--ios-success-soft);
    color: var(--ios-success-text);
}

.when-chip--soon {
    background: var(--ios-warning-soft);
    color: var(--ios-warning-text-2);
}

.when-chip--later {
    background: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.when-chip--past {
    background: var(--ios-srf-soft);
    color: var(--ios-text-faint);
}

.holiday-card__actions {
    display: flex;
    align-items: center;
    gap: 4px;
}

.holidays-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 32px 20px 40px;
    border: 1px dashed var(--ios-line);
    border-radius: 20px;
    background: var(--ios-srf-solid);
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

    .filters-toggle {
        display: inline-flex;
    }

    .holidays-filters {
        display: none;
        flex-direction: column;
        align-items: stretch;
        width: 100%;
    }

    .holidays-filters.is-open {
        display: flex;
    }
}

@media (max-width: 820px) {
    .stats-summary {
        display: flex;
    }

    .stats-grid {
        display: none;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .stats-grid.is-open {
        display: grid;
    }

    .stat-card {
        gap: 10px;
        padding: 12px;
        border-radius: 14px;
    }

    .stat-card__icon {
        width: 32px;
        height: 32px;
        border-radius: 10px;
    }

    .stat-card__icon :deep(.el-icon) {
        font-size: 16px;
    }

    .stat-card__value {
        font-size: 1.15rem;
    }

    .stat-card__label,
    .stat-card__hint {
        font-size: 0.68rem;
        line-height: 1.25;
    }
}

@media (max-width: 640px) {
    .holidays-toolbar {
        gap: 8px;
        padding: 12px 14px;
    }

    .holidays-search,
    .holidays-filter {
        width: 100%;
    }

    .holidays-toolbar__actions {
        gap: 8px;
    }

    .holidays-toolbar__actions :deep(.el-button) {
        flex: 1 1 0;
        min-width: 0;
        margin-left: 0;
        padding-inline: 6px;
        font-size: 0.76rem;
    }

    .holidays-toolbar__actions :deep(.el-button .el-icon) {
        margin-right: 3px;
        font-size: 13px;
    }

    .holidays-import-label,
    .holidays-create-label {
        display: none;
    }

    .holidays-import-label--short,
    .holidays-create-label--short {
        display: inline;
    }

    .holiday-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 8px;
    }

    .holiday-card {
        flex-wrap: wrap;
        gap: 8px 10px;
        padding: 11px 12px;
        border-radius: 14px;
    }

    .holiday-card__date {
        width: 46px;
        height: 50px;
        border-radius: 12px;
    }

    .holiday-card__body {
        flex: 1 1 calc(100% - 56px);
    }

    .holiday-card__day {
        font-size: 1.1rem;
    }

    .holiday-card__month {
        font-size: 0.6rem;
    }

    .holiday-card__name {
        font-size: 0.86rem;
    }

    .holiday-card__meta {
        font-size: 0.69rem;
    }

    .holiday-card__notes {
        -webkit-line-clamp: 1;
        margin-top: 4px;
    }

    .holiday-card__side {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        gap: 6px;
        padding-top: 6px;
        border-top: 1px dashed var(--ios-line-soft);
    }

    .when-chip {
        padding: 2px 8px;
        font-size: 0.62rem;
    }

    .year-group__head {
        gap: 8px;
    }

    .year-group__title {
        font-size: 1rem;
    }

    .holidays-empty {
        padding: 24px 16px 28px;
    }

    .holidays-empty__actions {
        flex-direction: column;
        width: 100%;
    }

    .holidays-empty__actions :deep(.el-button) {
        width: 100%;
        margin-left: 0;
    }
}
@media (max-width: 420px) {
    .stats-summary {
        padding: 9px 10px;
    }

    .stats-summary__toggle-text {
        display: none;
    }

    .stats-summary__chip {
        font-size: 0.62rem;
        padding: 2px 7px;
    }

    .stats-summary__chip strong {
        font-size: 0.75rem;
    }

    .holidays-toolbar__actions :deep(.el-button .el-icon) {
        display: none;
    }
}

</style>
