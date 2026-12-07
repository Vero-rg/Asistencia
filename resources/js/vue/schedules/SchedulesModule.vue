<script setup>
import { computed, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowUp,
    CircleCheck,
    Clock,
    CoffeeCup,
    Delete,
    EditPen,
    Odometer,
    Plus,
    Refresh,
    Search,
    Timer,
    UserFilled,
} from '@element-plus/icons-vue';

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
                class="schedules-search"
                placeholder="Buscar horario por nombre o día"
                clearable
                :prefix-icon="Search"
            />

            <div class="schedules-toolbar__actions">
                <el-button :icon="Refresh" @click="search = ''">Limpiar</el-button>
                <el-button type="primary" :icon="Plus" @click="openCreate">Nuevo horario</el-button>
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
                            <el-tag
                                :type="schedule.is_active ? 'success' : 'info'"
                                effect="light"
                                round
                                size="small"
                            >
                                {{ schedule.status_label }}
                            </el-tag>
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
                        <el-tooltip content="Editar horario" placement="top">
                            <el-button link type="primary" :icon="EditPen" @click="openEdit(schedule)" />
                        </el-tooltip>
                        <el-tooltip content="Eliminar horario" placement="top">
                            <el-button
                                link
                                type="danger"
                                :icon="Delete"
                                :loading="deletingId === schedule.id"
                                @click="confirmDelete(schedule)"
                            />
                        </el-tooltip>
                    </div>
                </footer>
            </article>
        </div>

        <div v-else class="schedules-empty">
            <el-empty
                :image-size="96"
                :description="
                    search
                        ? 'No encontramos horarios con esa búsqueda.'
                        : 'Todavía no hay horarios creados. Crea el primero para asignarlo al personal.'
                "
            />
            <el-button v-if="!search" type="primary" :icon="Plus" @click="openCreate">
                Crear el primer horario
            </el-button>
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
.schedules-module {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.schedules-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 18px;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 45px -40px rgba(15, 23, 42, 0.45);
}

.schedules-search {
    width: min(380px, 100%);
}

.schedules-toolbar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.stats-summary {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    background: #fff;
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
    background: #f1f5f9;
    font-size: 0.68rem;
    font-weight: 600;
    color: #475569;
    white-space: nowrap;
}

.stats-summary__chip strong {
    font-size: 0.82rem;
    color: #0f172a;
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
    color: #6366f1;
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

.stat-card--emerald .stat-card__icon {
    background: #ecfdf5;
    color: #059669;
}

.stat-card--amber .stat-card__icon {
    background: #fffbeb;
    color: #d97706;
}

.stat-card--violet .stat-card__icon {
    background: #f5f3ff;
    color: #7c3aed;
}

.stat-card__body {
    display: flex;
    flex-direction: column;
    line-height: 1.25;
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

/* Tarjetas de horario */
.schedule-grid {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
}

.schedule-card {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 24px 48px -42px rgba(15, 23, 42, 0.55);
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}

.schedule-card:hover {
    transform: translateY(-2px);
    border-color: #dbe1ec;
    box-shadow: 0 30px 55px -40px rgba(15, 23, 42, 0.6);
}

.schedule-card--inactive {
    opacity: 0.82;
}

.schedule-card__head {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 18px 18px 14px;
    background:
        radial-gradient(120% 130% at 100% 0%, rgba(129, 140, 248, 0.16) 0%, rgba(255, 255, 255, 0) 60%),
        #fff;
    border-bottom: 1px solid #eef2f7;
}

.schedule-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #eef2ff;
    color: #4f46e5;
}

.schedule-card__title {
    min-width: 0;
    flex: 1;
}

.schedule-card__name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.schedule-card__name {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 650;
    color: #0f172a;
    overflow-wrap: anywhere;
}

.schedule-card__meta {
    margin: 3px 0 0;
    font-size: 0.76rem;
    color: #64748b;
}

.schedule-card__dot {
    margin: 0 3px;
    color: #cbd5e1;
}

.schedule-card__meta-mobile {
    display: none;
}

.schedule-card__toggle {
    display: none;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    flex-shrink: 0;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    color: #6366f1;
    cursor: pointer;
}

.week-list {
    display: flex;
    flex-direction: column;
    padding: 10px 14px;
    gap: 2px;
}

.week-row {
    display: grid;
    grid-template-columns: 44px minmax(0, 1fr) auto 62px;
    align-items: center;
    gap: 10px;
    padding: 7px 8px;
    border-radius: 10px;
    font-size: 0.8rem;
}

.week-row:nth-child(odd) {
    background: #f8fafc;
}

.week-row--rest {
    color: #94a3b8;
}

.week-row__day {
    font-weight: 700;
    font-size: 0.72rem;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #475569;
}

.week-row--rest .week-row__day {
    color: #a8b3c4;
}

.week-row__time {
    font-variant-numeric: tabular-nums;
    font-weight: 500;
    color: #1e293b;
}

.week-row__rest {
    font-size: 0.76rem;
    color: #a8b3c4;
}

.week-row__break {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 1px 8px;
    border-radius: 999px;
    background: #fffbeb;
    font-size: 0.68rem;
    font-weight: 600;
    color: #b45309;
    white-space: nowrap;
}

.week-row__hours {
    justify-self: end;
    font-size: 0.72rem;
    font-weight: 700;
    color: #4338ca;
    font-variant-numeric: tabular-nums;
}

.week-row--rest .week-row__hours {
    color: #cbd5e1;
}

.schedule-card__foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin-top: auto;
    padding: 14px 18px;
    border-top: 1px solid #eef2f7;
    background: #fbfdff;
}

.schedule-card__total {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
}

.schedule-card__total-value {
    font-size: 1.2rem;
    font-weight: 700;
    color: #0f172a;
}

.schedule-card__total-label {
    font-size: 0.68rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #94a3b8;
}

.schedule-card__users {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 999px;
    background: #f1f5f9;
    font-size: 0.72rem;
    font-weight: 600;
    color: #475569;
}

.schedule-card__actions {
    display: flex;
    gap: 2px;
    margin-left: auto;
}

.schedules-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 32px 20px 40px;
    border: 1px dashed #dbe1ec;
    border-radius: 20px;
    background: #fff;
}

.schedules-footer {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 0;
    font-size: 0.76rem;
    color: #94a3b8;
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

    .stat-card__label {
        font-size: 0.68rem;
        line-height: 1.25;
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
        padding: 14px 14px 12px;
        gap: 10px;
    }

    .schedule-card__icon {
        width: 34px;
        height: 34px;
        border-radius: 10px;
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
        gap: 10px;
        padding: 10px 14px;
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

    .schedules-toolbar__actions {
        width: 100%;
    }

    .schedules-search {
        width: 100%;
    }

    .schedules-toolbar {
        padding: 12px 14px;
    }

    .schedules-toolbar__actions :deep(.el-button) {
        flex: 1 1 0;
        min-width: 0;
        margin-left: 0;
        padding-inline: 6px;
        font-size: 0.76rem;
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

    .schedules-toolbar__actions :deep(.el-button .el-icon) {
        display: none;
    }

    .schedule-card__meta {
        font-size: 0.68rem;
    }
}

</style>
