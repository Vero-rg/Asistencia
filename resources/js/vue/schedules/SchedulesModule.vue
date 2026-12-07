<script setup>
import { computed, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowUp,
    CircleCheck,
    Clock,
    CoffeeCup,
    Odometer,
    Plus,
    Search,
    Timer,
    UserFilled,
} from '@element-plus/icons-vue';

import IconAction from '../components/IconAction.vue';
import ScheduleFormDialog from './ScheduleFormDialog.vue';
import { errorMessage, sendDelete } from './api';

const props = defineProps({
    schedules: {
        type: Array,
        default: () => [],
    },
    dayOptions: {
        type: Array,
        default: () => [],
    },
    storeUrl: {
        type: String,
        required: true,
    },
});

const rows = ref([...props.schedules]);
const search = ref('');
const formVisible = ref(false);
const editingSchedule = ref(null);
const deletingId = ref(null);

const filteredSchedules = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return rows.value;
    }

    return rows.value.filter((schedule) =>
        [schedule.name, schedule.days_summary, schedule.time_range_label]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term)),
    );
});

const statsOpen = ref(false);
const expandedIds = ref([]);

function toggleCard(id) {
    expandedIds.value = expandedIds.value.includes(id)
        ? expandedIds.value.filter((value) => value !== id)
        : [...expandedIds.value, id];
}

const stats = computed(() => {
    const total = rows.value.length;
    const active = rows.value.filter((schedule) => schedule.is_active).length;
    const employees = rows.value.reduce((sum, schedule) => sum + schedule.users_count, 0);
    const averageMinutes = total
        ? Math.round(rows.value.reduce((sum, schedule) => sum + schedule.weekly_minutes, 0) / total)
        : 0;

    return [
        {
            key: 'total',
            label: 'Horarios creados',
            shortLabel: 'Horarios',
            value: total,
            icon: Clock,
            tone: 'indigo',
        },
        {
            key: 'active',
            label: 'Activos',
            shortLabel: 'Activos',
            value: active,
            icon: CircleCheck,
            tone: 'emerald',
        },
        {
            key: 'hours',
            label: 'Promedio semanal',
            shortLabel: 'Promedio',
            value: formatMinutes(averageMinutes),
            icon: Timer,
            tone: 'amber',
        },
        {
            key: 'employees',
            label: 'Empleados asignados',
            shortLabel: 'Asignados',
            value: employees,
            icon: UserFilled,
            tone: 'violet',
        },
    ];
});

function formatMinutes(total) {
    const hours = Math.floor(total / 60);
    const minutes = total % 60;

    if (hours === 0) {
        return `${minutes} min`;
    }

    return minutes === 0 ? `${hours} h` : `${hours} h ${minutes} min`;
}

function openCreate() {
    editingSchedule.value = null;
    formVisible.value = true;
}

function openEdit(schedule) {
    editingSchedule.value = schedule;
    formVisible.value = true;
}

function handleSaved(payload) {
    const saved = payload?.schedule;

    if (saved) {
        const index = rows.value.findIndex((row) => row.id === saved.id);

        if (index === -1) {
            rows.value = [saved, ...rows.value];
        } else {
            rows.value.splice(index, 1, saved);
        }
    }

    formVisible.value = false;
    ElMessage.success(payload?.message ?? 'Horario guardado.');
}

async function confirmDelete(schedule) {
    const warning = schedule.users_count > 0
        ? ` ${schedule.users_count} empleado(s) quedará(n) sin horario asignado.`
        : '';

    try {
        await ElMessageBox.confirm(
            `Se eliminará el horario «${schedule.name}».${warning} Esta acción no se puede deshacer.`,
            'Eliminar horario',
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

    deletingId.value = schedule.id;

    try {
        const response = await sendDelete(schedule.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el horario.'));
            return;
        }

        rows.value = rows.value.filter((row) => row.id !== schedule.id);
        ElMessage.success(response.data?.message ?? 'Horario eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingId.value = null;
    }
}
</script>

<template>
    <div class="schedules-module">
        <div class="schedules-toolbar">
            <el-input
                v-model="search"
                class="schedules-search el-field-island"
                placeholder="Buscar por nombre, día u horario"
                clearable
                :prefix-icon="Search"
            />

            <div class="schedules-toolbar__actions">
                <button type="button" class="ios-button ios-button--primary" @click="openCreate">
                    <el-icon :size="15"><Plus /></el-icon>
                    <span>Nuevo horario</span>
                </button>
            </div>
        </div>

        <div class="module-legend">
            <span class="module-legend__item">
                <span class="module-legend__dot module-legend__dot--active"></span>
                Activo: se puede asignar al personal
            </span>
            <span class="module-legend__item">
                <span class="module-legend__dot module-legend__dot--inactive"></span>
                Inactivo: no aparece al asignar
            </span>
            <span class="module-legend__hint">
                En móvil toca el día para ver sus horas; el botón de editar abre el horario completo.
            </span>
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
                    {{ stat.shortLabel }}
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
            <div v-for="stat in stats" :key="stat.key" class="stat-card" :class="`stat-card--${stat.tone}`">
                <span class="stat-card__icon">
                    <el-icon :size="20"><component :is="stat.icon" /></el-icon>
                </span>
                <div class="stat-card__body">
                    <p class="stat-card__value">{{ stat.value }}</p>
                    <p class="stat-card__label">{{ stat.label }}</p>
                </div>
            </div>
        </div>

        <div v-if="filteredSchedules.length" class="schedule-grid">
            <article
                v-for="schedule in filteredSchedules"
                :key="schedule.id"
                class="schedule-card"
                :class="{
                    'schedule-card--inactive': !schedule.is_active,
                    'is-expanded': expandedIds.includes(schedule.id),
                }"
            >
                <header class="schedule-card__head">
                    <span class="schedule-card__icon">
                        <el-icon :size="20"><Clock /></el-icon>
                    </span>

                    <div class="schedule-card__title">
                        <div class="schedule-card__name-row">
                            <h3 class="schedule-card__name">{{ schedule.name }}</h3>
                            <span
                                class="ios-chip"
                                :class="{ 'ios-chip--success': schedule.is_active }"
                            >
                                {{ schedule.status_label }}
                            </span>
                        </div>
                        <p class="schedule-card__meta">
                            {{ schedule.days_summary }}
                            <span class="schedule-card__meta-days">
                                <span class="schedule-card__dot">·</span>
                                {{ schedule.working_days_count }} día(s) laborable(s)
                            </span>
                            <span class="schedule-card__dot">·</span>
                            {{ schedule.weekly_hours_label }} / sem
                            <span class="schedule-card__meta-mobile">
                                <span class="schedule-card__dot">·</span>
                                {{ schedule.users_count }} empleado(s)
                            </span>
                        </p>
                    </div>

                    <button
                        type="button"
                        class="schedule-card__toggle"
                        :aria-expanded="expandedIds.includes(schedule.id)"
                        :aria-label="
                            expandedIds.includes(schedule.id) ? 'Ocultar días del horario' : 'Ver días del horario'
                        "
                        @click="toggleCard(schedule.id)"
                    >
                        <el-icon :size="14">
                            <ArrowUp v-if="expandedIds.includes(schedule.id)" />
                            <ArrowDown v-else />
                        </el-icon>
                    </button>
                </header>

                <div class="week-list">
                    <div
                        v-for="day in schedule.days"
                        :key="day.day_of_week"
                        class="week-row"
                        :class="{ 'week-row--rest': !day.is_working_day }"
                    >
                        <span class="week-row__day">{{ day.short_label }}</span>

                        <span v-if="day.is_working_day" class="week-row__time">
                            {{ day.start_time }} – {{ day.end_time }}
                        </span>
                        <span v-else class="week-row__rest">Descanso</span>

                        <span v-if="day.is_working_day" class="week-row__break">
                            <el-icon :size="13"><CoffeeCup /></el-icon>
                            {{ day.break_minutes > 0 ? `${day.break_minutes} min` : 'Sin comida' }}
                        </span>

                        <span class="week-row__hours">
                            {{ day.is_working_day ? day.duration_label : '—' }}
                        </span>
                    </div>
                </div>

                <footer class="schedule-card__foot">
                    <div class="schedule-card__total">
                        <span class="schedule-card__total-value">{{ schedule.weekly_hours_label }}</span>
                        <span class="schedule-card__total-label">por semana</span>
                    </div>

                    <span class="schedule-card__users">
                        <el-icon :size="14"><UserFilled /></el-icon>
                        {{ schedule.users_count }} empleado(s)
                    </span>

                    <div class="schedule-card__actions">
                        <IconAction
                            icon="edit"
                            :label="`Editar ${schedule.name}`"
                            hint="Editar horario"
                            @click="openEdit(schedule)"
                        />

                        <IconAction
                            icon="trash"
                            tone="danger"
                            :label="`Eliminar ${schedule.name}`"
                            hint="Eliminar horario"
                            :loading="deletingId === schedule.id"
                            @click="confirmDelete(schedule)"
                        />
                    </div>
                </footer>
            </article>
        </div>

        <div v-else class="module-empty">
            <span class="module-empty__icon">
                <el-icon :size="22"><Clock /></el-icon>
            </span>
            <p class="module-empty__title">
                {{ search ? 'Sin resultados' : 'Aún no hay horarios' }}
            </p>
            <p class="module-empty__hint">
                {{
                    search
                        ? 'No encontramos horarios con esa búsqueda. Prueba con otro nombre, día u hora.'
                        : 'Crea el primero para poder asignarlo al personal desde su ficha de empleado.'
                }}
            </p>
            <div v-if="!search" class="module-empty__actions">
                <button type="button" class="ios-button ios-button--primary" @click="openCreate">
                    <el-icon :size="15"><Plus /></el-icon>
                    <span>Crear el primer horario</span>
                </button>
            </div>
        </div>

        <p v-if="filteredSchedules.length" class="schedules-footer">
            <el-icon :size="14"><Odometer /></el-icon>
            {{ filteredSchedules.length }} de {{ rows.length }} horario(s) ·
            {{ filteredSchedules.reduce((sum, schedule) => sum + schedule.working_days_count, 0) }} día(s)
            laborable(s) por semana
        </p>

        <ScheduleFormDialog
            v-model="formVisible"
            :schedule="editingSchedule"
            :day-options="dayOptions"
            :store-url="storeUrl"
            @saved="handleSaved"
        />
    </div>
</template>

<style scoped>
/* ------------------------------------------------------------------ *
 * Módulo de horarios con piel iOS
 * ------------------------------------------------------------------ */

.schedules-module {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

/* Barra de herramientas */

.schedules-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    border: 1px solid var(--ios-hairline);
    border-radius: var(--ios-radius-card);
    background-color: var(--ios-srf-solid);
    box-shadow: 0 18px 38px -34px rgba(15, 23, 42, 0.45);
}

.schedules-search {
    width: min(380px, 100%);
}

.schedules-toolbar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

/* Leyenda del módulo */

.module-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem 0.9rem;
    padding: 0 0.25rem;
    font-size: 0.74rem;
    color: var(--ios-text-muted);
}

.module-legend__item {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
}

.module-legend__dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 999px;
}

.module-legend__dot--active {
    background-color: var(--ios-success);
}

.module-legend__dot--inactive {
    background-color: var(--ios-srf-stronger);
}

.module-legend__hint {
    margin-left: auto;
    color: var(--ios-text-faint);
}

/* Resumen colapsable */

.stats-summary {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
    width: 100%;
    padding: 0.6rem 0.75rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 1.1rem;
    background-color: var(--ios-srf-solid);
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
    background-color: var(--ios-srf-soft);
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
    color: var(--ios-tint);
    white-space: nowrap;
}

/* Tarjetas de estadística */

.stats-grid {
    display: grid;
    gap: 0.85rem;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.9rem 1rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 1.15rem;
    background-color: var(--ios-srf-solid);
    box-shadow: 0 16px 32px -32px rgba(15, 23, 42, 0.5);
}

.stat-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.6rem;
    height: 2.6rem;
    flex-shrink: 0;
    border-radius: 0.85rem;
}

.stat-card--indigo .stat-card__icon {
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
}

.stat-card--emerald .stat-card__icon {
    background-color: var(--ios-success-soft);
    color: var(--ios-success-text-2);
}

.stat-card--amber .stat-card__icon {
    background-color: var(--ios-warning-soft);
    color: var(--ios-warning-text-3);
}

.stat-card--violet .stat-card__icon {
    background-color: var(--ios-violet-soft);
    color: var(--ios-violet);
}

.stat-card__body {
    display: flex;
    flex-direction: column;
    line-height: 1.25;
}

.stat-card__value {
    margin: 0;
    font-size: 1.4rem;
    font-weight: 650;
    color: var(--ios-text);
}

.stat-card__label {
    margin: 0;
    font-size: 0.75rem;
    color: var(--ios-text-muted);
}

/* Tarjetas de horario */

.schedule-grid {
    display: grid;
    gap: 1rem;
    grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
}

.schedule-card {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--ios-hairline);
    border-radius: var(--ios-radius-card);
    background-color: var(--ios-srf-solid);
    box-shadow: 0 22px 45px -40px rgba(15, 23, 42, 0.5);
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}

.schedule-card:hover {
    transform: translateY(-2px);
    border-color: var(--ios-hairline-strong);
    box-shadow: 0 28px 52px -38px rgba(15, 23, 42, 0.55);
}

.schedule-card--inactive {
    opacity: 0.86;
}

.schedule-card__head {
    display: flex;
    align-items: flex-start;
    gap: 0.7rem;
    padding: 0.95rem 1.05rem 0.75rem;
    border-bottom: 1px solid var(--ios-hairline);
}

.schedule-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: 0.85rem;
    background-color: var(--ios-tint-soft);
    box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.16);
    color: var(--ios-tint-strong);
}

.schedule-card__title {
    min-width: 0;
    flex: 1;
}

.schedule-card__name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.schedule-card__name {
    margin: 0;
    font-size: 1rem;
    font-weight: 650;
    color: var(--ios-text);
    overflow-wrap: anywhere;
}

.schedule-card__meta {
    margin: 0.2rem 0 0;
    font-size: 0.75rem;
    line-height: 1.5;
    color: var(--ios-text-muted);
}

.schedule-card__dot {
    margin: 0 3px;
    color: var(--ios-text-ghost);
}

.schedule-card__meta-mobile {
    display: none;
}

.schedule-card__toggle {
    display: none;
    align-items: center;
    justify-content: center;
    width: 1.9rem;
    height: 1.9rem;
    flex-shrink: 0;
    border: 1px solid var(--ios-hairline-strong);
    border-radius: 0.7rem;
    background-color: var(--ios-srf-solid);
    color: var(--ios-tint);
    cursor: pointer;
}


/* Semana dentro de la tarjeta */

.week-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 0.6rem 0.85rem;
}

.week-row {
    display: grid;
    grid-template-columns: 44px minmax(0, 1fr) auto 64px;
    align-items: center;
    gap: 0.6rem;
    padding: 0.4rem 0.5rem;
    border-radius: 0.65rem;
    font-size: 0.8rem;
}

.week-row:nth-child(odd) {
    background-color: var(--ios-srf-muted);
}

.week-row--rest {
    color: var(--ios-text-faint);
}

.week-row__day {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ios-text-3);
}

.week-row--rest .week-row__day {
    color: var(--ios-text-faint);
}

.week-row__time {
    font-variant-numeric: tabular-nums;
    font-weight: 500;
    color: var(--ios-text-deep);
}

.week-row__rest {
    font-size: 0.76rem;
    color: var(--ios-text-faint);
}

.week-row__break {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 1px 8px;
    border-radius: 999px;
    background-color: var(--ios-warning-soft);
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--ios-warning-text-2);
    white-space: nowrap;
}

.week-row__hours {
    justify-self: end;
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--ios-tint-strong);
    font-variant-numeric: tabular-nums;
}

.week-row--rest .week-row__hours {
    color: var(--ios-text-ghost);
}

/* Pie de la tarjeta */

.schedule-card__foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.7rem;
    margin-top: auto;
    padding: 0.75rem 1.05rem;
    border-top: 1px solid var(--ios-hairline);
    background-color: var(--ios-srf-tint);
}

.schedule-card__total {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
}

.schedule-card__total-value {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--ios-text);
}

.schedule-card__total-label {
    font-size: 0.66rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ios-text-faint);
}

.schedule-card__users {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 999px;
    background-color: var(--ios-srf-soft);
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--ios-text-3);
}

.schedule-card__actions {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
}

/* Estado vacío */

.module-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.3rem;
    padding: 2.25rem 1.25rem 2.5rem;
    border: 1px dashed var(--ios-hairline-strong);
    border-radius: var(--ios-radius-card);
    background: linear-gradient(180deg, var(--ios-srf-tint) 0%, var(--ios-srf-solid) 100%);
    text-align: center;
}

.module-empty__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    margin-bottom: 0.35rem;
    border-radius: 1rem;
    background-color: var(--ios-tint-soft);
    box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.16);
    color: var(--ios-tint-strong);
}

.module-empty__title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 650;
    color: var(--ios-text);
}

.module-empty__hint {
    margin: 0;
    max-width: 30rem;
    font-size: 0.8rem;
    line-height: 1.5;
    color: var(--ios-text-muted);
}

.module-empty__actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.5rem;
    margin-top: 0.85rem;
}

.schedules-footer {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 0;
    font-size: 0.74rem;
    color: var(--ios-text-faint);
}

@media (max-width: 820px) {
    .stats-summary {
        display: flex;
    }

    .stats-grid {
        display: none;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.6rem;
    }

    .stats-grid.is-open {
        display: grid;
    }

    .stat-card {
        gap: 0.6rem;
        padding: 0.75rem;
        border-radius: 1rem;
    }

    .stat-card__icon {
        width: 2rem;
        height: 2rem;
        border-radius: 0.65rem;
    }

    .stat-card__icon :deep(.el-icon) {
        font-size: 16px;
    }

    .stat-card__value {
        font-size: 1.1rem;
    }

    .stat-card__label {
        font-size: 0.68rem;
        line-height: 1.25;
    }

    .module-legend__hint {
        margin-left: 0;
        flex-basis: 100%;
    }

    .schedule-card__toggle {
        display: inline-flex;
    }

    .week-list {
        display: none;
    }

    .schedule-card.is-expanded .week-list {
        display: flex;
    }

    .schedule-card__head {
        gap: 0.6rem;
        padding: 0.8rem 0.85rem 0.7rem;
    }

    .schedule-card__icon {
        width: 2.2rem;
        height: 2.2rem;
        border-radius: 0.75rem;
    }

    .schedule-card__icon :deep(.el-icon) {
        font-size: 17px;
    }

    .schedule-card__name {
        font-size: 0.94rem;
    }

    .schedule-card__meta {
        font-size: 0.7rem;
    }

    .schedule-card__meta-days {
        display: none;
    }

    .schedule-card__meta-mobile {
        display: inline;
    }

    .schedule-card__foot {
        gap: 0.6rem;
        padding: 0.65rem 0.85rem;
    }

    .schedule-card__total-label {
        display: none;
    }

    .schedule-card__total-value {
        font-size: 1.05rem;
    }

    .schedule-card__users {
        display: none;
    }
}

@media (max-width: 640px) {
    .schedule-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .schedules-toolbar {
        padding: 0.7rem 0.75rem;
        border-radius: 1.25rem;
    }

    .schedules-search {
        width: 100%;
    }

    .schedules-toolbar__actions {
        width: 100%;
    }

    .schedules-toolbar__actions > .ios-button {
        flex: 1 1 0;
        min-width: 0;
        padding-inline: 0.6rem;
        font-size: 0.78rem;
    }

    .week-row {
        grid-template-columns: 38px minmax(0, 1fr) auto;
    }

    .week-row__break {
        display: none;
    }
}

@media (max-width: 420px) {
    .stats-summary {
        padding: 0.55rem 0.65rem;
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

    .schedules-toolbar__actions > .ios-button .el-icon {
        display: none;
    }

    .schedule-card__meta {
        font-size: 0.68rem;
    }
}
</style>

