<script setup>
import { computed, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowLeft,
    ArrowRight,
    Calendar,
    ChatDotRound,
    CircleClose,
    Delete,
    EditPen,
    Plus,
    Refresh,
    Search,
    Setting,
    Tickets,
    Timer,
    Warning,
} from '@element-plus/icons-vue';

import AttendanceFormDialog from './AttendanceFormDialog.vue';
import CommentsDialog from './CommentsDialog.vue';
import IncidentFormDialog from './IncidentFormDialog.vue';
import PayrollSettingsDialog from './PayrollSettingsDialog.vue';
import { errorMessage, sendDelete, sendJson } from './api';

const props = defineProps({
    users: {
        type: Array,
        default: () => [],
    },
    incidents: {
        type: Array,
        default: () => [],
    },
    attendance: {
        type: Array,
        default: () => [],
    },
    periods: {
        type: Array,
        default: () => [],
    },
    settings: {
        type: Object,
        required: true,
    },
    selectedPeriodKey: {
        type: String,
        required: true,
    },
    currentPeriodKey: {
        type: String,
        required: true,
    },
    incidentTypes: {
        type: Array,
        default: () => [],
    },
    incidentStatuses: {
        type: Array,
        default: () => [],
    },
    attendanceStatuses: {
        type: Array,
        default: () => [],
    },
    storeUrl: {
        type: String,
        required: true,
    },
    settingsUrl: {
        type: String,
        required: true,
    },
    attendanceStoreUrl: {
        type: String,
        required: true,
    },
});

const TYPE_TONES = {
    retardo: 'amber',
    falta: 'rose',
    permiso: 'sky',
    vacaciones: 'violet',
    incapacidad: 'slate',
};

const INCIDENT_STATUS_TYPES = {
    pending: 'warning',
    justified: 'success',
    rejected: 'danger',
};

const ATTENDANCE_STATUS_TYPES = {
    present: 'success',
    late: 'warning',
    absent: 'danger',
    rest: 'info',
    holiday: 'primary',
};

const incidentsList = ref([...props.incidents]);
const attendanceList = ref([...props.attendance]);
const periodList = ref([...props.periods]);
const settingsState = ref({ ...props.settings });
const selectedPeriodKey = ref(props.selectedPeriodKey);
const currentPeriodKey = ref(props.currentPeriodKey);

const activeTab = ref('incidents');
const search = ref('');
const typeFilter = ref('');
const statusFilter = ref('');
const attendanceSearch = ref('');
const attendanceStatusFilter = ref('');

const incidentDialogVisible = ref(false);
const editingIncident = ref(null);
const incidentPresetType = ref('retardo');
const attendanceDialogVisible = ref(false);
const editingRecord = ref(null);
const settingsDialogVisible = ref(false);
const commentsDialogVisible = ref(false);
const commentsIncident = ref(null);
const deletingIncidentId = ref(null);
const deletingRecordId = ref(null);

const selectedIndex = computed(() =>
    periodList.value.findIndex((period) => period.key === selectedPeriodKey.value),
);

const selectedPeriod = computed(() => periodList.value[selectedIndex.value] ?? periodList.value[0] ?? null);

const previousPeriod = computed(() =>
    selectedIndex.value > 0 ? periodList.value[selectedIndex.value - 1] : null,
);

const nextPeriod = computed(() =>
    selectedIndex.value >= 0 && selectedIndex.value < periodList.value.length - 1
        ? periodList.value[selectedIndex.value + 1]
        : null,
);

function inSelectedPeriod(date) {
    const period = selectedPeriod.value;

    return period ? date >= period.start_date && date <= period.end_date : false;
}

const periodIncidents = computed(() => incidentsList.value.filter((row) => inSelectedPeriod(row.occurred_on)));
const periodAttendance = computed(() => attendanceList.value.filter((row) => inSelectedPeriod(row.date)));

const stats = computed(() => {
    const rows = periodIncidents.value;
    const retardos = rows.filter((row) => row.type === 'retardo');
    const minutes = retardos.reduce((total, row) => total + (row.minutes ?? 0), 0);

    return [
        {
            key: 'total',
            label: 'Incidencias del periodo',
            value: rows.length,
            hint: null,
            icon: Tickets,
            tone: 'indigo',
        },
        {
            key: 'retardos',
            label: 'Retardos',
            value: retardos.length,
            hint: minutes > 0 ? `${formatMinutes(minutes)} acumulados` : null,
            icon: Timer,
            tone: 'amber',
        },
        {
            key: 'faltas',
            label: 'Faltas',
            value: rows.filter((row) => row.type === 'falta').length,
            hint: null,
            icon: CircleClose,
            tone: 'rose',
        },
        {
            key: 'pending',
            label: 'Pendientes de justificar',
            value: rows.filter((row) => row.status === 'pending').length,
            hint: null,
            icon: Warning,
            tone: 'violet',
        },
    ];
});

const filteredIncidents = computed(() => {
    const term = search.value.trim().toLowerCase();

    return periodIncidents.value.filter((row) => {
        if (typeFilter.value && row.type !== typeFilter.value) {
            return false;
        }

        if (statusFilter.value && row.status !== statusFilter.value) {
            return false;
        }

        if (!term) {
            return true;
        }

        return [row.user_name, row.employee_number, row.position, row.reason, row.type_label]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term));
    });
});

const filteredAttendance = computed(() => {
    const term = attendanceSearch.value.trim().toLowerCase();

    return periodAttendance.value.filter((row) => {
        if (attendanceStatusFilter.value && row.status !== attendanceStatusFilter.value) {
            return false;
        }

        if (!term) {
            return true;
        }

        return [row.user_name, row.employee_number, row.position, row.notes]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term));
    });
});

const tabs = computed(() => [
    { key: 'incidents', label: 'Incidencias', count: periodIncidents.value.length },
    { key: 'attendance', label: 'Registros de asistencia', count: periodAttendance.value.length },
    { key: 'periods', label: 'Periodos de nómina', count: periodList.value.length },
]);

const periodSummaries = computed(() =>
    periodList.value.map((period) => {
        const periodRows = incidentsList.value.filter(
            (row) => row.occurred_on >= period.start_date && row.occurred_on <= period.end_date,
        );

        return {
            ...period,
            incidents_count: periodRows.length,
            retardos_count: periodRows.filter((row) => row.type === 'retardo').length,
            faltas_count: periodRows.filter((row) => row.type === 'falta').length,
            pending_count: periodRows.filter((row) => row.status === 'pending').length,
            attendance_count: attendanceList.value.filter(
                (row) => row.date >= period.start_date && row.date <= period.end_date,
            ).length,
        };
    }),
);

const defaultDate = computed(() => {
    const today = new Date();
    const iso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
    const period = selectedPeriod.value;

    if (!period) {
        return iso;
    }

    return iso >= period.start_date && iso <= period.end_date ? iso : period.start_date;
});

const periodRuleHint = computed(() => {
    switch (settingsState.value.frequency) {
        case 'semimonthly':
            return 'Cortes del 1 al 15 y del 16 al último día de cada mes';
        case 'fortnightly':
            return `Catorcenas de 14 días desde el ${settingsState.value.anchor_label}`;
        default:
            return `Semanas de 7 días desde el ${settingsState.value.anchor_label}`;
    }
});

function formatMinutes(total) {
    const hours = Math.floor(total / 60);
    const minutes = total % 60;
    const parts = [];

    if (hours > 0) {
        parts.push(`${hours} h`);
    }

    if (minutes > 0) {
        parts.push(`${minutes} min`);
    }

    return parts.join(' ') || '0 min';
}

function typeTone(type) {
    return TYPE_TONES[type] ?? 'slate';
}

function selectPeriod(key) {
    if (key) {
        selectedPeriodKey.value = key;
    }
}

function openCreateIncident(type = 'retardo') {
    editingIncident.value = null;
    incidentPresetType.value = type;
    incidentDialogVisible.value = true;
}

function openEditIncident(row) {
    editingIncident.value = row;
    incidentDialogVisible.value = true;
}

function openCreateAttendance() {
    editingRecord.value = null;
    attendanceDialogVisible.value = true;
}

function openEditAttendance(row) {
    editingRecord.value = row;
    attendanceDialogVisible.value = true;
}

function openSettings() {
    settingsDialogVisible.value = true;
}

function openComments(row) {
    commentsIncident.value = row;
    commentsDialogVisible.value = true;
}

function handleStatClick(stat) {
    if (stat.key === 'retardos') {
        openCreateIncident('retardo');

        return;
    }

    if (stat.key === 'faltas') {
        openCreateIncident('falta');

        return;
    }

    activeTab.value = 'incidents';

    if (stat.key === 'pending') {
        statusFilter.value = 'pending';
    }
}

function resetIncidentFilters() {
    search.value = '';
    typeFilter.value = '';
    statusFilter.value = '';
}

function resetAttendanceFilters() {
    attendanceSearch.value = '';
    attendanceStatusFilter.value = '';
}

function handleIncidentSaved(payload) {
    const saved = payload?.incident;

    if (saved) {
        const index = incidentsList.value.findIndex((row) => row.id === saved.id);

        if (index === -1) {
            incidentsList.value = [saved, ...incidentsList.value];
        } else {
            incidentsList.value.splice(index, 1, saved);
        }

        focusPeriodOfDate(saved.occurred_on);
    }

    incidentDialogVisible.value = false;
    ElMessage.success(payload?.message ?? 'Incidencia guardada.');
}

function handleAttendanceSaved(payload) {
    const saved = payload?.record;

    if (saved) {
        const index = attendanceList.value.findIndex((row) => row.id === saved.id);

        if (index === -1) {
            attendanceList.value = [saved, ...attendanceList.value];
        } else {
            attendanceList.value.splice(index, 1, saved);
        }

        focusPeriodOfDate(saved.date);
    }

    attendanceDialogVisible.value = false;
    ElMessage.success(payload?.message ?? 'Registro de asistencia guardado.');
}

/**
 * Move the visible period to the one that contains the given date.
 */
function focusPeriodOfDate(date) {
    if (!date) {
        return;
    }

    const period = periodList.value.find((item) => date >= item.start_date && date <= item.end_date);

    if (period) {
        selectedPeriodKey.value = period.key;
    }
}

function handleSettingsSaved(payload) {
    if (payload?.settings) {
        settingsState.value = payload.settings;
    }

    if (Array.isArray(payload?.periods)) {
        periodList.value = payload.periods;
    }

    if (Array.isArray(payload?.incidents)) {
        incidentsList.value = payload.incidents;
    }

    if (Array.isArray(payload?.attendance)) {
        attendanceList.value = payload.attendance;
    }

    if (payload?.selectedPeriodKey) {
        selectedPeriodKey.value = payload.selectedPeriodKey;
    }

    if (payload?.currentPeriodKey) {
        currentPeriodKey.value = payload.currentPeriodKey;
    }

    settingsDialogVisible.value = false;
    ElMessage.success(payload?.message ?? 'Periodos actualizados.');
}

function handleCommentsUpdated(payload) {
    const comments = payload?.comments ?? [];
    const target = incidentsList.value.find((row) => row.id === payload?.incident_id);

    if (target) {
        target.comments = comments;
        target.comments_count = comments.length;
    }

    if (commentsIncident.value?.id === payload?.incident_id) {
        commentsIncident.value = { ...commentsIncident.value, comments, comments_count: comments.length };
    }
}

async function changeIncidentStatus(row, status) {
    if (status === row.status) {
        return;
    }

    const previous = row.status;

    try {
        const response = await sendJson(row.status_url, 'PATCH', { status });

        if (!response.ok) {
            row.status = previous;
            ElMessage.error(errorMessage(response, 'No se pudo actualizar el estado.'));
            return;
        }

        const index = incidentsList.value.findIndex((item) => item.id === response.data.incident.id);

        if (index !== -1) {
            incidentsList.value.splice(index, 1, response.data.incident);
        }

        ElMessage.success('Estado actualizado.');
    } catch (error) {
        row.status = previous;
        ElMessage.error('No se pudo conectar con el servidor.');
    }
}

async function confirmDeleteIncident(row) {
    try {
        await ElMessageBox.confirm(
            `Se eliminará la incidencia de ${row.user_name} del ${row.date_label}. Esta acción no se puede deshacer.`,
            'Eliminar incidencia',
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

    deletingIncidentId.value = row.id;

    try {
        const response = await sendDelete(row.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar la incidencia.'));
            return;
        }

        incidentsList.value = incidentsList.value.filter((item) => item.id !== row.id);
        ElMessage.success(response.data?.message ?? 'Incidencia eliminada.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingIncidentId.value = null;
    }
}

async function confirmDeleteAttendance(row) {
    try {
        await ElMessageBox.confirm(
            `Se eliminará el registro de ${row.user_name} del ${row.date_label}.`,
            'Eliminar registro',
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

    deletingRecordId.value = row.id;

    try {
        const response = await sendDelete(row.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el registro.'));
            return;
        }

        attendanceList.value = attendanceList.value.filter((item) => item.id !== row.id);
        ElMessage.success(response.data?.message ?? 'Registro eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingRecordId.value = null;
    }
}
</script>

<template>
    <div class="incidents-module">
        <section class="period-hero">
            <div class="period-hero__info">
                <span class="period-hero__badge">
                    <el-icon :size="20"><Calendar /></el-icon>
                </span>

                <div class="period-hero__text">
                    <p class="period-hero__eyebrow">
                        Periodo de nómina
                        <span class="period-hero__chip">{{ settingsState.frequency_label }}</span>
                        <span v-if="selectedPeriod?.is_current" class="period-hero__chip period-hero__chip--live">
                            En curso
                        </span>
                    </p>
                    <h2 class="period-hero__title">{{ selectedPeriod?.label ?? 'Sin periodo configurado' }}</h2>
                    <p v-if="selectedPeriod" class="period-hero__meta">
                        {{ selectedPeriod.start_label }} — {{ selectedPeriod.end_label }}
                        <span class="period-hero__dot">·</span>
                        {{ selectedPeriod.days }} días
                    </p>
                </div>
            </div>

            <div class="period-hero__actions">
                <div class="period-nav">
                    <el-button
                        :icon="ArrowLeft"
                        circle
                        :disabled="!previousPeriod"
                        aria-label="Periodo anterior"
                        @click="selectPeriod(previousPeriod?.key)"
                    />

                    <el-select v-model="selectedPeriodKey" class="period-select" placeholder="Selecciona un periodo">
                        <el-option
                            v-for="period in periodList"
                            :key="period.key"
                            :label="period.label"
                            :value="period.key"
                        >
                            <div class="period-option">
                                <span>{{ period.label }}</span>
                                <span class="period-option__range">
                                    {{ period.start_label }} — {{ period.end_label }}
                                </span>
                            </div>
                        </el-option>
                    </el-select>

                    <el-button
                        :icon="ArrowRight"
                        circle
                        :disabled="!nextPeriod"
                        aria-label="Periodo siguiente"
                        @click="selectPeriod(nextPeriod?.key)"
                    />
                </div>

                <div class="period-hero__buttons">
                    <el-button
                        v-if="selectedPeriodKey !== currentPeriodKey"
                        :icon="Refresh"
                        @click="selectPeriod(currentPeriodKey)"
                    >
                        Periodo actual
                    </el-button>

                    <el-button type="primary" :icon="Setting" @click="openSettings">
                        Configurar periodos
                    </el-button>
                </div>
            </div>
        </section>

        <div class="stats-grid">
            <button
                v-for="stat in stats"
                :key="stat.key"
                type="button"
                class="stat-card"
                :class="`stat-card--${stat.tone}`"
                @click="handleStatClick(stat)"
            >
                <span class="stat-card__icon">
                    <el-icon :size="20"><component :is="stat.icon" /></el-icon>
                </span>
                <span class="stat-card__body">
                    <span class="stat-card__value">{{ stat.value }}</span>
                    <span class="stat-card__label">{{ stat.label }}</span>
                    <span v-if="stat.hint" class="stat-card__hint">{{ stat.hint }}</span>
                </span>
            </button>
        </div>

        <div class="module-tabs">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                class="module-tabs__button"
                :class="{ 'module-tabs__button--active': activeTab === tab.key }"
                @click="activeTab = tab.key"
            >
                {{ tab.label }}
                <span class="module-tabs__count">{{ tab.count }}</span>
            </button>
        </div>

        <section v-show="activeTab === 'incidents'" class="panel">
            <div class="toolbar">
                <el-input
                    v-model="search"
                    class="toolbar__search"
                    placeholder="Buscar por empleado, número, puesto o motivo"
                    clearable
                    :prefix-icon="Search"
                />

                <el-select v-model="typeFilter" class="toolbar__filter" placeholder="Todos los tipos" clearable>
                    <el-option
                        v-for="type in incidentTypes"
                        :key="type.value"
                        :label="type.label"
                        :value="type.value"
                    />
                </el-select>

                <el-select v-model="statusFilter" class="toolbar__filter" placeholder="Todos los estados" clearable>
                    <el-option
                        v-for="status in incidentStatuses"
                        :key="status.value"
                        :label="status.label"
                        :value="status.value"
                    />
                </el-select>

                <div class="toolbar__actions">
                    <el-button :icon="Refresh" @click="resetIncidentFilters">Limpiar</el-button>
                    <el-button type="primary" :icon="Plus" @click="openCreateIncident()">
                        Nueva incidencia
                    </el-button>
                </div>
            </div>

            <el-table :data="filteredIncidents" class="incidents-table" row-key="id" stripe>
                <el-table-column label="Empleado" min-width="230">
                    <template #default="{ row }">
                        <div class="employee-cell">
                            <el-avatar :size="38" :src="row.photo_url" class="employee-cell__avatar">
                                {{ row.initials }}
                            </el-avatar>
                            <div class="employee-cell__info">
                                <p class="employee-cell__name">{{ row.user_name }}</p>
                                <p class="employee-cell__meta">
                                    #{{ row.employee_number ?? '—' }}
                                    <span v-if="row.position" class="employee-cell__position">{{ row.position }}</span>
                                </p>
                            </div>
                        </div>
                    </template>
                </el-table-column>

                <el-table-column label="Tipo" width="130">
                    <template #default="{ row }">
                        <el-tag
                            effect="light"
                            round
                            class="type-tag"
                            :class="`type-tag--${typeTone(row.type)}`"
                        >
                            {{ row.type_label }}
                        </el-tag>
                    </template>
                </el-table-column>

                <el-table-column label="Fecha" width="140">
                    <template #default="{ row }">
                        <p class="cell-strong">{{ row.weekday_label }}</p>
                        <p class="cell-muted">{{ row.date_label }}</p>
                    </template>
                </el-table-column>

                <el-table-column label="Detalle" min-width="210">
                    <template #default="{ row }">
                        <el-tag v-if="row.minutes_label" effect="plain" round class="minutes-tag" size="small">
                            +{{ row.minutes_label }}
                        </el-tag>
                        <p v-if="row.reason" class="reason-text" :title="row.reason">{{ row.reason }}</p>
                        <p v-else-if="!row.minutes_label" class="cell-muted">Sin detalle</p>
                    </template>
                </el-table-column>

                <el-table-column label="Estado" width="150">
                    <template #default="{ row }">
                        <el-dropdown
                            trigger="click"
                            :disabled="!row.status_url"
                            @command="(status) => changeIncidentStatus(row, status)"
                        >
                            <el-tag
                                :type="INCIDENT_STATUS_TYPES[row.status] ?? 'info'"
                                effect="light"
                                round
                                class="status-trigger"
                            >
                                {{ row.status_label }}
                            </el-tag>
                            <template #dropdown>
                                <el-dropdown-menu>
                                    <el-dropdown-item
                                        v-for="status in incidentStatuses"
                                        :key="status.value"
                                        :command="status.value"
                                        :disabled="status.value === row.status"
                                    >
                                        {{ status.label }}
                                    </el-dropdown-item>
                                </el-dropdown-menu>
                            </template>
                        </el-dropdown>
                    </template>
                </el-table-column>

                <el-table-column label="Comentarios" width="130" align="center">
                    <template #default="{ row }">
                        <el-button link type="primary" class="comments-button" @click="openComments(row)">
                            <el-icon><ChatDotRound /></el-icon>
                            {{ row.comments_count }}
                        </el-button>
                    </template>
                </el-table-column>

                <el-table-column label="Acciones" width="130" align="right">
                    <template #default="{ row }">
                        <el-tooltip content="Editar" placement="top">
                            <el-button link type="primary" :icon="EditPen" @click="openEditIncident(row)" />
                        </el-tooltip>
                        <el-tooltip content="Eliminar" placement="top">
                            <el-button
                                link
                                type="danger"
                                :icon="Delete"
                                :loading="deletingIncidentId === row.id"
                                @click="confirmDeleteIncident(row)"
                            />
                        </el-tooltip>
                    </template>
                </el-table-column>

                <template #empty>
                    <el-empty
                        :image-size="86"
                        description="No hay incidencias en este periodo. Registrar una es muy fácil."
                    />
                </template>
            </el-table>

            <p class="table-footer">
                Mostrando {{ filteredIncidents.length }} de {{ periodIncidents.length }} incidencia(s) del periodo.
            </p>
        </section>

        <section v-show="activeTab === 'attendance'" class="panel">
            <div class="toolbar">
                <el-input
                    v-model="attendanceSearch"
                    class="toolbar__search"
                    placeholder="Buscar por empleado, número o nota"
                    clearable
                    :prefix-icon="Search"
                />

                <el-select
                    v-model="attendanceStatusFilter"
                    class="toolbar__filter"
                    placeholder="Todos los estados"
                    clearable
                >
                    <el-option
                        v-for="status in attendanceStatuses"
                        :key="status.value"
                        :label="status.label"
                        :value="status.value"
                    />
                </el-select>

                <div class="toolbar__actions">
                    <el-button :icon="Refresh" @click="resetAttendanceFilters">Limpiar</el-button>
                    <el-button type="primary" :icon="Plus" @click="openCreateAttendance">
                        Registrar asistencia
                    </el-button>
                </div>
            </div>

            <el-table :data="filteredAttendance" class="incidents-table" row-key="id" stripe>
                <el-table-column label="Empleado" min-width="230">
                    <template #default="{ row }">
                        <div class="employee-cell">
                            <el-avatar :size="38" :src="row.photo_url" class="employee-cell__avatar">
                                {{ row.initials }}
                            </el-avatar>
                            <div class="employee-cell__info">
                                <p class="employee-cell__name">{{ row.user_name }}</p>
                                <p class="employee-cell__meta">
                                    #{{ row.employee_number ?? '—' }}
                                    <span v-if="row.position" class="employee-cell__position">{{ row.position }}</span>
                                </p>
                            </div>
                        </div>
                    </template>
                </el-table-column>

                <el-table-column label="Fecha" width="140">
                    <template #default="{ row }">
                        <p class="cell-strong">{{ row.weekday_label }}</p>
                        <p class="cell-muted">{{ row.date_label }}</p>
                    </template>
                </el-table-column>

                <el-table-column label="Entrada" width="110" align="center">
                    <template #default="{ row }">
                        <span class="time-value">{{ row.check_in ?? '—' }}</span>
                    </template>
                </el-table-column>

                <el-table-column label="Salida" width="110" align="center">
                    <template #default="{ row }">
                        <span class="time-value">{{ row.check_out ?? '—' }}</span>
                    </template>
                </el-table-column>

                <el-table-column label="Estado" width="140">
                    <template #default="{ row }">
                        <el-tag :type="ATTENDANCE_STATUS_TYPES[row.status] ?? 'info'" effect="light" round>
                            {{ row.status_label }}
                        </el-tag>
                    </template>
                </el-table-column>

                <el-table-column label="Notas" min-width="220">
                    <template #default="{ row }">
                        <p v-if="row.notes" class="reason-text" :title="row.notes">{{ row.notes }}</p>
                        <span v-else class="cell-muted">Sin notas</span>
                    </template>
                </el-table-column>

                <el-table-column label="Acciones" width="130" align="right">
                    <template #default="{ row }">
                        <el-tooltip content="Editar" placement="top">
                            <el-button link type="primary" :icon="EditPen" @click="openEditAttendance(row)" />
                        </el-tooltip>
                        <el-tooltip content="Eliminar" placement="top">
                            <el-button
                                link
                                type="danger"
                                :icon="Delete"
                                :loading="deletingRecordId === row.id"
                                @click="confirmDeleteAttendance(row)"
                            />
                        </el-tooltip>
                    </template>
                </el-table-column>

                <template #empty>
                    <el-empty
                        :image-size="86"
                        description="No hay registros de asistencia en este periodo."
                    />
                </template>
            </el-table>

            <p class="table-footer">
                Mostrando {{ filteredAttendance.length }} de {{ periodAttendance.length }} registro(s) del periodo.
            </p>
        </section>

        <section v-show="activeTab === 'periods'" class="panel">
            <div class="toolbar">
                <div class="toolbar__title">
                    <p class="toolbar__heading">Periodos de nómina</p>
                    <p class="toolbar__hint">Frecuencia {{ settingsState.frequency_label }} · {{ periodRuleHint }}</p>
                </div>

                <div class="toolbar__actions">
                    <el-button type="primary" plain :icon="Setting" @click="openSettings">
                        Configurar periodos
                    </el-button>
                </div>
            </div>

            <el-table :data="periodSummaries" class="incidents-table" row-key="key">
                <el-table-column label="Periodo" min-width="280">
                    <template #default="{ row }">
                        <div class="period-cell">
                            <div>
                                <p class="cell-strong">{{ row.label }}</p>
                                <p class="cell-muted">
                                    {{ row.start_label }} — {{ row.end_label }} · {{ row.days }} días
                                </p>
                            </div>
                            <el-tag v-if="row.is_current" type="success" effect="light" round size="small">
                                En curso
                            </el-tag>
                        </div>
                    </template>
                </el-table-column>

                <el-table-column prop="incidents_count" label="Incidencias" width="120" align="center" />
                <el-table-column prop="retardos_count" label="Retardos" width="110" align="center" />
                <el-table-column prop="faltas_count" label="Faltas" width="100" align="center" />
                <el-table-column prop="pending_count" label="Pendientes" width="120" align="center" />
                <el-table-column prop="attendance_count" label="Asistencia" width="120" align="center" />

                <el-table-column label="Acciones" width="130" align="right">
                    <template #default="{ row }">
                        <el-button
                            link
                            type="primary"
                            :disabled="row.key === selectedPeriodKey"
                            @click="selectPeriod(row.key); activeTab = 'incidents'"
                        >
                            Ver periodo
                        </el-button>
                    </template>
                </el-table-column>
            </el-table>

            <p class="table-footer">
                Se muestran los 6 periodos anteriores, el actual y los 3 siguientes a hoy.
            </p>
        </section>

        <IncidentFormDialog
            v-model="incidentDialogVisible"
            :incident="editingIncident"
            :users="users"
            :types="incidentTypes"
            :statuses="incidentStatuses"
            :preset-type="incidentPresetType"
            :default-date="defaultDate"
            :store-url="storeUrl"
            @saved="handleIncidentSaved"
        />

        <AttendanceFormDialog
            v-model="attendanceDialogVisible"
            :record="editingRecord"
            :users="users"
            :statuses="attendanceStatuses"
            :default-date="defaultDate"
            :store-url="attendanceStoreUrl"
            @saved="handleAttendanceSaved"
        />

        <PayrollSettingsDialog
            v-model="settingsDialogVisible"
            :settings="settingsState"
            :settings-url="settingsUrl"
            @saved="handleSettingsSaved"
        />

        <CommentsDialog
            v-model="commentsDialogVisible"
            :incident="commentsIncident"
            @updated="handleCommentsUpdated"
        />
    </div>
</template>

<style scoped>
.incidents-module {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

/* Período de nómina */
.period-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 22px 24px;
    border-radius: 20px;
    background:
        radial-gradient(120% 140% at 0% 0%, rgba(129, 140, 248, 0.35) 0%, rgba(67, 56, 202, 0) 55%),
        linear-gradient(135deg, #1e1b4b 0%, #312e81 55%, #4338ca 100%);
    color: #eef2ff;
    box-shadow: 0 28px 50px -34px rgba(49, 46, 129, 0.85);
}

.period-hero__info {
    display: flex;
    align-items: center;
    gap: 16px;
    min-width: 260px;
}

.period-hero__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.16);
    color: #e0e7ff;
    backdrop-filter: blur(6px);
}

.period-hero__eyebrow {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 0.68rem;
    font-weight: 600;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: #c7d2fe;
}

.period-hero__chip {
    padding: 2px 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    font-size: 0.64rem;
    letter-spacing: 0.06em;
    color: #e0e7ff;
}

.period-hero__chip--live {
    background: #34d399;
    color: #064e3b;
}

.period-hero__title {
    margin: 6px 0 0;
    font-size: 1.55rem;
    line-height: 1.2;
    font-weight: 650;
    letter-spacing: -0.01em;
    color: #fff;
}

.period-hero__meta {
    margin: 4px 0 0;
    font-size: 0.82rem;
    color: #c7d2fe;
}

.period-hero__dot {
    margin: 0 4px;
    color: rgba(255, 255, 255, 0.45);
}

.period-hero__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
}

.period-hero__buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.period-nav {
    display: flex;
    align-items: center;
    gap: 8px;
}

.period-select {
    width: 250px;
}

.period-hero :deep(.el-button) {
    --el-button-bg-color: rgba(255, 255, 255, 0.14);
    --el-button-border-color: rgba(255, 255, 255, 0.22);
    --el-button-text-color: #eef2ff;
    --el-button-hover-bg-color: rgba(255, 255, 255, 0.26);
    --el-button-hover-border-color: rgba(255, 255, 255, 0.4);
    --el-button-hover-text-color: #ffffff;
    --el-button-disabled-bg-color: rgba(255, 255, 255, 0.05);
    --el-button-disabled-border-color: rgba(255, 255, 255, 0.08);
    --el-button-disabled-text-color: rgba(255, 255, 255, 0.35);
    backdrop-filter: blur(4px);
}

.period-hero :deep(.el-button--primary) {
    --el-button-bg-color: #ffffff;
    --el-button-border-color: #ffffff;
    --el-button-text-color: #3730a3;
    --el-button-hover-bg-color: #eef2ff;
    --el-button-hover-border-color: #eef2ff;
    --el-button-hover-text-color: #312e81;
    font-weight: 600;
}

.period-select :deep(.el-select__wrapper) {
    background: #ffffff;
    box-shadow: 0 10px 22px -18px rgba(0, 0, 0, 0.7);
}

.period-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.period-option__range {
    font-size: 0.72rem;
    color: #94a3b8;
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
    text-align: left;
    font: inherit;
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
    box-shadow: 0 16px 32px -32px rgba(15, 23, 42, 0.5);
}

.stat-card:hover {
    transform: translateY(-2px);
    border-color: #dbe1ec;
    box-shadow: 0 22px 40px -30px rgba(15, 23, 42, 0.55);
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

.stat-card--amber .stat-card__icon {
    background: #fffbeb;
    color: #d97706;
}

.stat-card--rose .stat-card__icon {
    background: #fff1f2;
    color: #e11d48;
}

.stat-card--violet .stat-card__icon {
    background: #f5f3ff;
    color: #7c3aed;
}

.stat-card__body {
    display: flex;
    flex-direction: column;
    line-height: 1.25;
    min-width: 0;
}

.stat-card__value {
    font-size: 1.5rem;
    font-weight: 650;
    color: #0f172a;
}

.stat-card__label {
    font-size: 0.76rem;
    color: #64748b;
}

.stat-card__hint {
    margin-top: 2px;
    font-size: 0.7rem;
    font-weight: 600;
    color: #d97706;
}

/* Pestañas */
.module-tabs {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    width: fit-content;
    padding: 4px;
    border-radius: 14px;
    background: #eef2f7;
}

.module-tabs__button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    border: none;
    border-radius: 10px;
    background: transparent;
    font: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    color: #64748b;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
}

.module-tabs__button:hover {
    color: #334155;
}

.module-tabs__button--active {
    background: #ffffff;
    color: #0f172a;
    box-shadow: 0 10px 20px -16px rgba(15, 23, 42, 0.55);
}

.module-tabs__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    background: #e2e8f0;
    font-size: 0.68rem;
    font-weight: 700;
    color: #475569;
}

.module-tabs__button--active .module-tabs__count {
    background: #e0e7ff;
    color: #4338ca;
}

/* Paneles */
.panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 20px;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 45px -38px rgba(15, 23, 42, 0.45);
}

.toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.toolbar__search {
    width: min(340px, 100%);
}

.toolbar__filter {
    width: 180px;
}

.toolbar__actions {
    display: flex;
    gap: 8px;
    margin-left: auto;
}

.toolbar__title {
    min-width: 200px;
}

.toolbar__heading {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 600;
    color: #0f172a;
}

.toolbar__hint {
    margin: 2px 0 0;
    font-size: 0.75rem;
    color: #94a3b8;
}

/* Tablas */
.incidents-table {
    --el-table-border-color: #eef2f7;
    border-radius: 14px;
}

.incidents-table :deep(.el-table__header th) {
    background: #f8fafc;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #64748b;
}

.incidents-table :deep(.el-table__cell) {
    padding: 12px 0;
    vertical-align: middle;
}

.employee-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.employee-cell__avatar {
    flex-shrink: 0;
    background: #e0e7ff;
    font-weight: 600;
    color: #4338ca;
}

.employee-cell__info {
    min-width: 0;
}

.employee-cell__name {
    margin: 0;
    font-size: 0.88rem;
    font-weight: 600;
    color: #0f172a;
}

.employee-cell__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 2px 0 0;
    font-size: 0.73rem;
    color: #94a3b8;
}

.employee-cell__position {
    color: #cbd5e1;
}

.cell-strong {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 500;
    color: #1e293b;
}

.cell-muted {
    margin: 0;
    font-size: 0.74rem;
    color: #94a3b8;
}

.reason-text {
    margin: 4px 0 0;
    font-size: 0.76rem;
    line-height: 1.4;
    color: #64748b;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.minutes-tag {
    --el-tag-bg-color: #fff7ed;
    --el-tag-text-color: #c2410c;
    --el-tag-border-color: #fed7aa;
    font-weight: 600;
}

.type-tag {
    font-weight: 600;
}

.type-tag--amber {
    --el-tag-bg-color: #fffbeb;
    --el-tag-text-color: #b45309;
    --el-tag-border-color: #fde68a;
}

.type-tag--rose {
    --el-tag-bg-color: #fff1f2;
    --el-tag-text-color: #be123c;
    --el-tag-border-color: #fecdd3;
}

.type-tag--sky {
    --el-tag-bg-color: #f0f9ff;
    --el-tag-text-color: #0369a1;
    --el-tag-border-color: #bae6fd;
}

.type-tag--violet {
    --el-tag-bg-color: #f5f3ff;
    --el-tag-text-color: #6d28d9;
    --el-tag-border-color: #ddd6fe;
}

.type-tag--slate {
    --el-tag-bg-color: #f1f5f9;
    --el-tag-text-color: #475569;
    --el-tag-border-color: #e2e8f0;
}

.status-trigger {
    cursor: pointer;
    font-weight: 600;
}

.comments-button {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-weight: 600;
}

.time-value {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 56px;
    padding: 3px 8px;
    border-radius: 8px;
    background: #f8fafc;
    border: 1px solid #eef2f7;
    font-size: 0.78rem;
    font-variant-numeric: tabular-nums;
    color: #334155;
}

.period-cell {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.table-footer {
    margin: 0;
    font-size: 0.76rem;
    color: #94a3b8;
}

@media (max-width: 900px) {
    .period-hero__actions {
        width: 100%;
    }

    .period-nav {
        flex: 1;
    }

    .period-select {
        flex: 1;
        width: auto;
    }
}

@media (max-width: 640px) {
    .period-hero {
        padding: 18px;
    }

    .period-hero__title {
        font-size: 1.3rem;
    }

    .period-hero__buttons {
        width: 100%;
    }

    .period-hero__buttons :deep(.el-button) {
        flex: 1;
    }

    .panel {
        padding: 16px;
    }

    .toolbar__search,
    .toolbar__filter {
        width: 100%;
    }

    .toolbar__actions {
        width: 100%;
        margin-left: 0;
    }

    .toolbar__actions :deep(.el-button) {
        flex: 1;
        margin-left: 0;
    }
}
</style>
