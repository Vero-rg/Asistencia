<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowLeft,
    Calendar,
    ChatDotRound,
    Clock,
    CoffeeCup,
    Delete,
    EditPen,
    MoreFilled,
    Plus,
    Printer,
    Search,
    Timer,
    Warning,
} from '@element-plus/icons-vue';

import AttendanceFormDialog from './AttendanceFormDialog.vue';
import IncidentFormDialog from './IncidentFormDialog.vue';
import { errorMessage, sendDelete, sendJson } from './api';

const props = defineProps({
    period: {
        type: Object,
        required: true,
    },
    settings: {
        type: Object,
        required: true,
    },
    days: {
        type: Array,
        default: () => [],
    },
    users: {
        type: Array,
        default: () => [],
    },
    attendance: {
        type: Array,
        default: () => [],
    },
    incidents: {
        type: Array,
        default: () => [],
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
    summary: {
        type: Object,
        default: () => ({}),
    },
    urls: {
        type: Object,
        required: true,
    },
});

const QUICK_INCIDENTS = {
    'falta-injustificada': { type: 'falta', status: 'rejected', label: 'Falta injustificada' },
    'falta-justificada': { type: 'falta', status: 'justified', label: 'Falta justificada' },
    vacaciones: { type: 'vacaciones', status: 'justified', label: 'Vacaciones' },
    descanso: { type: 'descanso', status: 'justified', label: 'Día de descanso' },
    'permiso-con-goce': { type: 'permiso_con_goce', status: 'justified', label: 'Permiso con goce' },
    'permiso-sin-goce': { type: 'permiso_sin_goce', status: 'justified', label: 'Permiso sin goce' },
    'incapacidad-laboral': {
        type: 'incapacidad_laboral',
        status: 'justified',
        label: 'Incapacidad laboral',
    },
    'incapacidad-general': {
        type: 'incapacidad_general',
        status: 'justified',
        label: 'Incapacidad general',
    },
};

const STATUS_TYPES = {
    present: 'success',
    late: 'warning',
    absent: 'danger',
    rest: 'info',
    holiday: 'primary',
};

const attendanceList = ref([...props.attendance]);
const incidentsList = ref([...props.incidents]);
const summaryState = ref({ ...props.summary });
const search = ref('');
const refreshing = ref(false);
const busyKey = ref(null);
const summaryOpen = ref(false);
const selectedDates = ref(props.days.map((day) => day.date));
const onlyWithActivity = ref(false);

const SYNC_INTERVAL = 15000;
const lastSyncAt = ref(new Date());
const syncFailed = ref(false);
let syncTimer = null;

const attendanceDialogVisible = ref(false);
const editingRecord = ref(null);
const attendancePreset = reactive({ user_id: null, date: '' });
const attendanceConflict = ref(null);

const incidentDialogVisible = ref(false);
const editingIncident = ref(null);
const incidentPreset = reactive({ type: 'retardo', status: 'pending', user_id: null, date: '' });
const incidentConflict = ref(null);

const attendanceMap = computed(() => {
    const map = new Map();

    attendanceList.value.forEach((record) => {
        map.set(`${record.user_id}|${record.date}`, record);
    });

    return map;
});

const incidentMap = computed(() => {
    const map = new Map();

    incidentsList.value.forEach((incident) => {
        const key = `${incident.user_id}|${incident.occurred_on}`;

        if (!map.has(key)) {
            map.set(key, []);
        }

        map.get(key).push(incident);
    });

    return map;
});

function hasActivity(userId) {
    return (
        attendanceList.value.some((record) => record.user_id === userId) ||
        incidentsList.value.some((incident) => incident.user_id === userId)
    );
}

const toleranceMinutes = computed(() => Math.max(0, Number(props.settings?.tolerance_minutes ?? 0)));

function lateTitle(late) {
    const tolerance = toleranceMinutes.value;

    return late.exceeds
        ? `Retardo de ${late.label} · fuera de la tolerancia de ${tolerance} min`
        : `Retardo de ${late.label} · dentro de la tolerancia de ${tolerance} min`;
}

const allDatesSelected = computed(() => selectedDates.value.length === props.days.length);

const visibleDays = computed(() => props.days.filter((day) => selectedDates.value.includes(day.date)));

const dayFilterLabel = computed(() => {
    if (allDatesSelected.value) {
        return 'Todos los días';
    }

    if (!selectedDates.value.length) {
        return 'Sin días';
    }

    if (selectedDates.value.length === 1) {
        const day = props.days.find((item) => item.date === selectedDates.value[0]);

        return day ? `${day.weekday_short} ${day.day_number}` : '1 día';
    }

    return `${selectedDates.value.length} de ${props.days.length} días`;
});

const prenominaUrl = computed(() => {
    const params = new URLSearchParams({ vista: 'empleado' });

    if (!allDatesSelected.value) {
        selectedDates.value.forEach((date) => params.append('dias[]', date));
    }

    return `${props.urls.prenomina}?${params.toString()}`;
});

function toggleDate(date) {
    selectedDates.value = selectedDates.value.includes(date)
        ? selectedDates.value.filter((value) => value !== date)
        : [...selectedDates.value, date].sort();
}

function selectAllDates() {
    selectedDates.value = props.days.map((day) => day.date);
}

const employeeRows = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.users
        .filter((user) => user.is_active || hasActivity(user.id))
        .filter((user) => {
            if (!term) {
                return true;
            }

            return [user.name, user.employee_number, user.position, user.schedule_name]
                .filter(Boolean)
                .some((value) => String(value).toLowerCase().includes(term));
        })
        .map((user) => {
            const days = visibleDays.value.map((day) => {
                const key = `${user.id}|${day.date}`;
                const dayIncidents = incidentMap.value.get(key) ?? [];
                const retardo = dayIncidents.find((incident) => incident.type === 'retardo') ?? null;
                const lateMinutes = Number(retardo?.minutes ?? 0);

                return {
                    ...day,
                    key,
                    is_working_day: user.has_schedule
                        ? (user.working_days ?? []).includes(day.iso_weekday)
                        : false,
                    has_schedule: Boolean(user.has_schedule),
                    record: attendanceMap.value.get(key) ?? null,
                    retardo,
                    late: retardo
                        ? {
                              minutes: lateMinutes,
                              label: retardo.minutes_label ?? `${lateMinutes} min`,
                              exceeds: lateMinutes > toleranceMinutes.value,
                          }
                        : null,
                    incident: dayIncidents.find((incident) => incident.type !== 'retardo') ?? null,
                };
            });

            const records = days.map((day) => day.record).filter(Boolean);
            const worked = records.reduce((total, record) => total + (record.worked_minutes ?? 0), 0);
            const overtime = records.reduce((total, record) => total + (record.overtime_minutes ?? 0), 0);

            return {
                user,
                days,
                totals: {
                    records: records.length,
                    worked_label: formatMinutes(worked),
                    overtime_label: formatMinutes(overtime),
                    incidents: days.filter((day) => day.incident).length,
                },
                hasActivity: days.some((day) => day.record || day.incident || day.retardo),
            };
        })
        .filter((row) => !onlyWithActivity.value || row.hasActivity);
});

const today = computed(() => props.days.find((day) => day.is_today)?.date ?? props.period.start_date);

const emptyDescription = computed(() => {
    if (!allDatesSelected.value || onlyWithActivity.value) {
        return 'No hay empleados con actividad en los días seleccionados.';
    }

    return 'No hay empleados que coincidan con la búsqueda.';
});

function formatMinutes(minutes) {
    const total = Math.max(0, Math.round(minutes ?? 0));
    const hours = Math.floor(total / 60);
    const rest = total % 60;

    if (hours === 0) {
        return `${rest} min`;
    }

    return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}

function tone(incident) {
    if (!incident) {
        return 'slate';
    }

    if (incident.type === 'falta') {
        return incident.status === 'rejected' ? 'rose' : 'amber';
    }

    return {
        retardo: 'amber',
        permiso_con_goce: 'sky',
        permiso_sin_goce: 'orange',
        vacaciones: 'violet',
        descanso: 'emerald',
        incapacidad_laboral: 'teal',
        incapacidad_general: 'slate',
    }[incident.type] ?? 'slate';
}

function incidentLabel(incident) {
    if (!incident) {
        return '';
    }

    if (incident.type !== 'falta') {
        return incident.type_label;
    }

    if (incident.status === 'justified') {
        return 'Falta justificada';
    }

    return incident.status === 'rejected' ? 'Falta injustificada' : 'Falta';
}

function lateTone(day) {
    return day.late?.exceeds ? 'rose' : 'amber';
}

function dayStatus(day) {
    if (day.incident) {
        return { label: incidentLabel(day.incident), tone: tone(day.incident) };
    }

    if (day.record) {
        return {
            label: day.record.status_label,
            tone: day.record.status === 'late' ? lateTone(day) : 'emerald',
        };
    }

    if (day.retardo) {
        return { label: 'Retardo', tone: lateTone(day) };
    }

    if (!day.has_schedule) {
        return { label: day.is_future ? 'Por venir' : 'Sin registro', tone: 'slate' };
    }

    if (!day.is_working_day) {
        return { label: 'Descanso', tone: 'slate' };
    }

    return { label: day.is_future ? 'Por venir' : 'Sin registro', tone: 'slate' };
}

async function refresh(silent = true) {
    refreshing.value = true;

    try {
        const response = await fetch(props.urls.refresh, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            syncFailed.value = true;

            if (!silent) {
                ElMessage.error('No se pudo actualizar el periodo.');
            }

            return false;
        }

        const data = await response.json();
        attendanceList.value = data.attendance ?? [];
        incidentsList.value = data.incidents ?? [];
        summaryState.value = data.summary ?? summaryState.value;
        lastSyncAt.value = new Date();
        syncFailed.value = false;

        return true;
    } catch (error) {
        syncFailed.value = true;

        if (!silent) {
            ElMessage.error('No se pudo conectar con el servidor.');
        }

        return false;
    } finally {
        refreshing.value = false;
    }
}

/**
 * Background sync: keeps the grid up to date while people register attendance.
 */
async function syncInBackground() {
    const isEditing = attendanceDialogVisible.value || incidentDialogVisible.value;

    if (refreshing.value || isEditing || busyKey.value || document.hidden) {
        return;
    }

    await refresh(true);
}

function startSync() {
    stopSync();
    syncTimer = window.setInterval(syncInBackground, SYNC_INTERVAL);
}

function stopSync() {
    if (syncTimer !== null) {
        window.clearInterval(syncTimer);
        syncTimer = null;
    }
}

function handleVisibilityChange() {
    if (!document.hidden) {
        syncInBackground();
    }
}

/**
 * Instant refresh when the header clock registers an entry, meal or exit.
 */
function handleAttendanceRegistered() {
    refresh(true);
}

onMounted(() => {
    startSync();
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('focus', handleVisibilityChange);
    window.addEventListener('attendance:registered', handleAttendanceRegistered);
});

onBeforeUnmount(() => {
    stopSync();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    window.removeEventListener('focus', handleVisibilityChange);
    window.removeEventListener('attendance:registered', handleAttendanceRegistered);
});

const syncLabel = computed(() => {
    if (refreshing.value) {
        return 'Sincronizando';
    }

    if (syncFailed.value) {
        return 'Sin conexión';
    }

    const time = lastSyncAt.value
        ? lastSyncAt.value.toLocaleTimeString('es-MX', {
              hour: '2-digit',
              minute: '2-digit',
              hour12: false,
          })
        : '';

    return time ? `En vivo · ${time}` : 'En vivo';
});

function openAttendance(employee, day) {
    editingRecord.value = day.record;
    attendancePreset.user_id = employee.id;
    attendancePreset.date = day.date;
    attendanceConflict.value = day.incident ? incidentLabel(day.incident) : null;
    attendanceDialogVisible.value = true;
}

function openIncident(employee, day, incident = null, preset = {}) {
    editingIncident.value = incident;
    incidentPreset.user_id = employee.id;
    incidentPreset.date = day.date;
    incidentPreset.type = preset.type ?? 'retardo';
    incidentPreset.status = preset.status ?? 'pending';
    incidentConflict.value = day.record
        ? `Asistencia ${day.record.check_in ?? '—'} – ${day.record.check_out ?? 'sin salida'}`
        : null;
    incidentDialogVisible.value = true;
}

async function handleSaved(message) {
    await refresh();

    if (message) {
        ElMessage.success(message);
    }
}

async function quickIncident(employee, day, command) {
    const preset = QUICK_INCIDENTS[command];

    if (!preset) {
        return;
    }

    if (day.record || day.retardo) {
        if (!(await confirmDayRecordsRemoval(day, preset.label))) {
            return;
        }
    }

    let minutes = null;

    if (preset.type === 'retardo') {
        minutes = 10;
    }

    busyKey.value = day.key;

    try {
        const response = await sendJson(props.urls.incidentStore, 'POST', {
            user_id: employee.id,
            type: preset.type,
            occurred_on: day.date,
            minutes,
            reason: null,
            status: preset.status,
        });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo registrar la incidencia.'));

            return;
        }

        await refresh();
        ElMessage.success(response.data?.message ?? `${preset.label}: incidencia registrada en el día.`);
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        busyKey.value = null;
    }
}

/**
 * Records that an absence would remove from the day: the attendance record and/or the retardo.
 *
 * @returns {{existing: string, removed: string}}
 */
function dayRecords(day) {
    const existing = [];
    const removed = [];

    if (day.record) {
        const range = day.record.check_in
            ? `${day.record.check_in} – ${day.record.check_out ?? 'sin salida'}`
            : 'sin horario';

        existing.push(`un registro de asistencia (${range})`);
        removed.push('el registro de asistencia');
    }

    if (day.retardo) {
        existing.push(`un retardo de ${day.retardo.minutes_label ?? `${day.retardo.minutes} min`}`);
        removed.push('el retardo');
    }

    return { existing: existing.join(' y '), removed: removed.join(' y ') };
}

/**
 * The day holds attendance or an incident, never both: ask before replacing what exists.
 */
async function confirmDayRecordsRemoval(day, label) {
    const records = dayRecords(day);

    if (!records.existing) {
        return true;
    }

    try {
        await ElMessageBox.confirm(
            `Ese día tiene ${records.existing}. Al agregar «${label}» se quitará ${records.removed} del día.`,
            day.record ? 'Se quitará el registro de asistencia' : 'Se quitará el retardo',
            {
                confirmButtonText: 'Sí, continuar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            },
        );

        return true;
    } catch (error) {
        return false;
    }
}

async function addRetardo(employee, day) {
    let minutes;

    try {
        const result = await ElMessageBox.prompt(
            '¿Cuántos minutos llegó tarde?',
            `Retardo de ${employee.name}`,
            {
                confirmButtonText: 'Guardar',
                cancelButtonText: 'Cancelar',
                inputValue: '10',
                inputPattern: /^\d{1,3}$/,
                inputErrorMessage: 'Escribe solo números (minutos).',
            },
        );

        minutes = Number(result.value);
    } catch (error) {
        return;
    }

    busyKey.value = day.key;

    try {
        const response = await sendJson(props.urls.incidentStore, 'POST', {
            user_id: employee.id,
            type: 'retardo',
            occurred_on: day.date,
            minutes,
            reason: null,
            status: 'pending',
        });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo registrar el retardo.'));

            return;
        }

        await refresh();
        ElMessage.success(
            minutes > toleranceMinutes.value
                ? `Retardo de ${minutes} min registrado · fuera de la tolerancia de ${toleranceMinutes.value} min.`
                : `Retardo de ${minutes} min registrado.`,
        );
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        busyKey.value = null;
    }
}

async function removeIncident(incident, label) {
    try {
        await ElMessageBox.confirm(
            `Se eliminará «${label}» de ese día. Esta acción no se puede deshacer.`,
            'Quitar registro',
            {
                confirmButtonText: 'Sí, quitar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            },
        );
    } catch (error) {
        return;
    }

    const response = await sendDelete(incident.delete_url);

    if (!response.ok) {
        ElMessage.error(errorMessage(response, 'No se pudo quitar el registro.'));

        return;
    }

    await refresh();
    ElMessage.success('Registro eliminado.');
}

function handleCommand(command, employee, day) {
    switch (command) {
        case 'attendance':
            openAttendance(employee, day);
            break;
        case 'retardo':
            addRetardo(employee, day);
            break;
        case 'falta-justificada':
        case 'falta-injustificada':
        case 'vacaciones':
        case 'descanso':
        case 'permiso-con-goce':
        case 'permiso-sin-goce':
        case 'incapacidad-laboral':
        case 'incapacidad-general':
            quickIncident(employee, day, command);
            break;
        case 'incident':
            openIncident(employee, day);
            break;
        case 'edit-incident':
            openIncident(employee, day, day.incident);
            break;
        case 'remove-retardo':
            removeIncident(day.retardo, `Retardo de ${day.retardo.minutes_label}`);
            break;
        case 'remove-incident':
            removeIncident(day.incident, incidentLabel(day.incident));
            break;
    }
}

function openNewIncident() {
    editingIncident.value = null;
    incidentConflict.value = null;
    incidentPreset.user_id = props.users[0]?.id ?? null;
    incidentPreset.date = today.value;
    incidentPreset.type = 'retardo';
    incidentPreset.status = 'pending';
    incidentDialogVisible.value = true;
}
</script>

<template>
    <div class="period-detail">
        <a class="back" :href="urls.index">
            <el-icon :size="15"><ArrowLeft /></el-icon>
            Volver a periodos de nómina
        </a>

        <section class="hero">
            <div class="hero__glow"></div>

            <div class="hero__body">
                <p class="hero__eyebrow">
                    {{ settings.frequency_label }}
                    <span class="hero__chip" :class="`hero__chip--${period.status}`">{{ period.status_label }}</span>
                </p>

                <h1 class="hero__title">{{ period.label }}</h1>

                <p class="hero__meta">
                    {{ period.start_label }} — {{ period.end_label }}
                    <span class="hero__meta-days">
                        <span class="hero__dot">·</span>
                        {{ period.days }} días
                    </span>
                </p>

                <div class="hero__facts">
                    <span class="fact">
                        <el-icon :size="13"><Calendar /></el-icon>
                        Pago {{ period.payment_weekday?.toLowerCase() }} {{ period.payment_label }}
                    </span>
                    <span class="fact">
                        <el-icon :size="13"><Timer /></el-icon>
                        {{ period.is_open ? 'Cierra' : 'Cerró' }} {{ period.closes_label }}
                    </span>
                    <span class="fact fact--wide">
                        <el-icon :size="13"><Clock /></el-icon>
                        {{ summaryState.worked_label }} trabajadas · {{ summaryState.overtime_label }} extra ·
                        tolerancia {{ settings.tolerance_label }}
                    </span>
                </div>
            </div>
        </section>

        <div class="stats">
            <button
                type="button"
                class="stats__toggle"
                :aria-expanded="summaryOpen"
                :aria-label="summaryOpen ? 'Ocultar resumen del periodo' : 'Ver resumen del periodo'"
                @click="summaryOpen = !summaryOpen"
            >
                <span class="stats__chips">
                    <span class="stats__chip">
                        <strong>{{ summaryState.attendance_count }}</strong>
                        {{ summaryState.attendance_count === 1 ? 'registro' : 'registros' }}
                    </span>
                    <span class="stats__chip">
                        <strong>{{ summaryState.incidents_count }}</strong>
                        {{ summaryState.incidents_count === 1 ? 'incidencia' : 'incidencias' }}
                    </span>
                </span>

                <span class="stats__more">
                    <span class="stats__more-text">{{ summaryOpen ? 'Ocultar' : 'Ver más' }}</span>
                    <el-icon :size="12" class="stats__chevron" :class="{ 'stats__chevron--open': summaryOpen }">
                        <ArrowDown />
                    </el-icon>
                </span>
            </button>

            <section class="summary" :class="{ 'summary--open': summaryOpen }">
                <div class="summary__card">
                    <span class="summary__icon summary__icon--indigo"><el-icon><Calendar /></el-icon></span>
                    <div>
                        <p class="summary__value">{{ summaryState.attendance_count }}</p>
                        <p class="summary__label">Asistencias</p>
                    </div>
                </div>

                <div class="summary__card">
                    <span class="summary__icon summary__icon--emerald"><el-icon><Clock /></el-icon></span>
                    <div>
                        <p class="summary__value">{{ summaryState.worked_label }}</p>
                        <p class="summary__label">Trabajado</p>
                    </div>
                </div>

                <div class="summary__card">
                    <span class="summary__icon summary__icon--violet"><el-icon><Timer /></el-icon></span>
                    <div>
                        <p class="summary__value">{{ summaryState.overtime_label }}</p>
                        <p class="summary__label">Extra</p>
                    </div>
                </div>

                <div class="summary__card">
                    <span class="summary__icon summary__icon--amber"><el-icon><Warning /></el-icon></span>
                    <div>
                        <p class="summary__value">{{ summaryState.incidents_count }}</p>
                        <p class="summary__label">
                            Incidencias · {{ summaryState.retardos_count }}
                            {{ summaryState.retardos_count === 1 ? 'retardo' : 'retardos' }}
                        </p>
                        <p v-if="summaryState.retardos_over_tolerance" class="summary__note">
                            {{ summaryState.retardos_over_tolerance }} fuera de tolerancia
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <div class="toolbar">
            <el-input
                v-model="search"
                class="toolbar__search"
                placeholder="Buscar empleado"
                clearable
                :prefix-icon="Search"
            />

            <div class="toolbar__filters">
                <el-popover
                    trigger="click"
                    placement="bottom-start"
                    width="min(300px, calc(100vw - 24px))"
                    popper-class="days-popper"
                >
                    <template #reference>
                        <button
                            type="button"
                            class="filter-btn"
                            :class="{ 'filter-btn--active': !allDatesSelected }"
                            :aria-label="`Filtrar días: ${dayFilterLabel}`"
                        >
                            <el-icon :size="14"><Calendar /></el-icon>
                            <span class="filter-btn__label">{{ dayFilterLabel }}</span>
                            <el-icon :size="11" class="filter-btn__chevron"><ArrowDown /></el-icon>
                        </button>
                    </template>

                    <div class="days-panel">
                        <div class="days-panel__head">
                            <p class="days-panel__title">Días del periodo</p>
                            <button
                                type="button"
                                class="days-panel__all"
                                :disabled="allDatesSelected"
                                @click="selectAllDates"
                            >
                                Todos
                            </button>
                        </div>

                        <div class="days-panel__grid">
                            <button
                                v-for="day in days"
                                :key="day.date"
                                type="button"
                                class="day-chip"
                                :class="{
                                    'day-chip--active': selectedDates.includes(day.date),
                                    'day-chip--today': day.is_today,
                                }"
                                :aria-pressed="selectedDates.includes(day.date)"
                                @click="toggleDate(day.date)"
                            >
                                <span class="day-chip__weekday">{{ day.weekday_short }}</span>
                                <span class="day-chip__number">{{ day.day_number }}</span>
                            </button>
                        </div>

                        <label class="days-panel__switch">
                            <el-switch v-model="onlyWithActivity" size="small" />
                            Solo con actividad
                        </label>

                        <p class="days-panel__hint">
                            Mostrando {{ selectedDates.length }} de {{ days.length }} días.
                        </p>
                    </div>
                </el-popover>

                <a
                    class="toolbar__prenomina"
                    :href="prenominaUrl"
                    target="_blank"
                    rel="noopener"
                    title="Abrir la prenómina para imprimir o guardar en PDF"
                >
                    <el-icon :size="14"><Printer /></el-icon>
                    <span class="btn-label btn-label--full">Prenómina</span>
                    <span class="btn-label btn-label--short">PDF</span>
                </a>
            </div>

            <div class="toolbar__actions">
                <span
                    class="sync"
                    :class="{ 'sync--busy': refreshing, 'sync--error': syncFailed }"
                    :title="`Los datos se actualizan solos cada ${SYNC_INTERVAL / 1000} segundos`"
                    role="status"
                    aria-live="polite"
                >
                    <span class="sync__dot"></span>
                    <span class="sync__label">{{ syncLabel }}</span>
                </span>

                <el-button type="primary" :icon="Plus" @click="openNewIncident">
                    <span class="btn-label btn-label--full">Nueva incidencia</span>
                    <span class="btn-label btn-label--short">Incidencia</span>
                </el-button>
            </div>
        </div>

        <div v-if="employeeRows.length" class="employees">
            <article v-for="row in employeeRows" :key="row.user.id" class="employee">
                <header class="employee__head">
                    <el-avatar :size="40" :src="row.user.photo_url" class="employee__avatar">
                        {{ row.user.initials }}
                    </el-avatar>

                    <div class="employee__identity">
                        <p class="employee__name">
                            {{ row.user.name }}
                            <span v-if="!row.user.is_active" class="employee__badge">Inactivo</span>
                        </p>
                        <p class="employee__meta">
                            {{ row.user.schedule_name ?? 'Sin horario' }}
                            <span v-if="row.user.schedule_range">· {{ row.user.schedule_range }}</span>
                        </p>
                    </div>

                    <div class="employee__totals">
                        <span>{{ row.totals.records }} {{ row.totals.records === 1 ? 'registro' : 'registros' }}</span>
                        <span>{{ row.totals.worked_label }}</span>
                        <span v-if="row.totals.overtime_label !== '0 min'" class="employee__extra">
                            +{{ row.totals.overtime_label }}
                        </span>
                        <span>{{ row.totals.incidents }} {{ row.totals.incidents === 1 ? 'incidencia' : 'incidencias' }}</span>
                    </div>
                </header>

                <div class="employee__scroll">
                    <div class="grid">
                        <div class="grid__head">
                            <span>Fecha</span>
                            <span>Entrada</span>
                            <span>Comida</span>
                            <span>Salida</span>
                            <span>Trabajado</span>
                            <span>Extra</span>
                            <span>Estado</span>
                            <span></span>
                        </div>

                        <div
                            v-for="day in row.days"
                            :key="day.key"
                            class="grid__row"
                            :class="{
                                'grid__row--today': day.is_today,
                                'grid__row--rest': !day.is_working_day,
                                'grid__row--future': day.is_future,
                            }"
                        >
                            <span class="cell cell--date">
                                <strong>{{ day.day_number }}</strong>
                                <small>{{ day.weekday_short }}</small>
                            </span>

                            <template v-if="day.incident">
                                <span class="cell cell--band" :class="`band--${tone(day.incident)}`">
                                    <span class="band__label">{{ incidentLabel(day.incident) }}</span>
                                    <span v-if="day.incident.reason" class="band__hint">
                                        {{ day.incident.reason }}
                                    </span>
                                </span>
                            </template>

                            <template v-else>
                                <span class="cell cell--time">
                                    <template v-if="day.record?.check_in">{{ day.record.check_in }}</template>
                                    <template v-else-if="!day.late">—</template>
                                    <small
                                        v-if="day.late"
                                        class="cell__tag"
                                        :class="{ 'cell__tag--over': day.late.exceeds }"
                                        :title="lateTitle(day.late)"
                                    >
                                        +{{ day.late.label }}
                                    </small>
                                </span>

                                <span class="cell cell--time">
                                    {{ day.record?.meal_out ?? '—' }} – {{ day.record?.meal_in ?? '—' }}
                                </span>

                                <span class="cell cell--time">{{ day.record?.check_out ?? '—' }}</span>

                                <span class="cell cell--time">{{ day.record?.worked_label ?? '—' }}</span>

                                <span class="cell cell--time">
                                    <span v-if="day.record?.has_overtime" class="cell__extra">
                                        +{{ day.record.overtime_label }}
                                    </span>
                                    <template v-else>—</template>
                                </span>

                                <span class="cell cell--status">
                                    <span class="pill" :class="`pill--${dayStatus(day).tone}`">
                                        {{ dayStatus(day).label }}
                                    </span>
                                </span>

                                <span v-if="day.record || day.late" class="cell cell--info">
                                    <template v-if="day.record">
                                        <span class="cell--info-times">
                                            {{ day.record.check_in ?? '—' }} – {{ day.record.check_out ?? '—' }}
                                        </span>
                                        <span v-if="day.record.worked_label" class="cell--info-worked">
                                            {{ day.record.worked_label }}
                                        </span>
                                        <span v-if="day.record.has_overtime" class="cell__extra">
                                            +{{ day.record.overtime_label }}
                                        </span>
                                    </template>
                                    <span
                                        v-if="day.late"
                                        class="cell__tag"
                                        :class="{ 'cell__tag--over': day.late.exceeds }"
                                    >
                                        {{ day.late.label }} de retardo
                                    </span>
                                </span>
                            </template>

                            <span class="cell cell--actions">
                                <el-dropdown
                                    trigger="click"
                                    placement="bottom-end"
                                    :teleported="true"
                                    @command="(command) => handleCommand(command, row.user, day)"
                                >
                                    <button
                                        type="button"
                                        class="more"
                                        :aria-label="`Acciones del ${day.weekday_label} ${day.date_label}`"
                                        :disabled="busyKey === day.key"
                                    >
                                        <el-icon :size="16"><MoreFilled /></el-icon>
                                    </button>

                                    <template #dropdown>
                                        <el-dropdown-menu>
                                            <el-dropdown-item command="attendance" :icon="EditPen">
                                                {{ day.record ? 'Editar asistencia' : 'Registrar asistencia' }}
                                            </el-dropdown-item>

                                            <el-dropdown-item
                                                v-if="!day.retardo && !day.incident"
                                                command="retardo"
                                                :icon="Timer"
                                            >
                                                Agregar retardo
                                            </el-dropdown-item>
                                            <el-dropdown-item v-else-if="day.retardo" command="remove-retardo" :icon="Delete">
                                                Quitar retardo
                                            </el-dropdown-item>

                                            <el-dropdown-item
                                                v-if="!day.incident"
                                                command="falta-injustificada"
                                                divided
                                                :icon="Warning"
                                            >
                                                Falta injustificada
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="falta-justificada">
                                                Falta justificada
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="vacaciones">
                                                Vacaciones
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="descanso">
                                                Día de descanso
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="permiso-con-goce">
                                                Permiso con goce
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="permiso-sin-goce">
                                                Permiso sin goce
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="incapacidad-laboral">
                                                Incapacidad laboral
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="!day.incident" command="incapacidad-general">
                                                Incapacidad general
                                            </el-dropdown-item>

                                            <el-dropdown-item v-if="!day.incident" command="incident" :icon="ChatDotRound">
                                                Otra incidencia…
                                            </el-dropdown-item>

                                            <el-dropdown-item v-if="day.incident" command="edit-incident" divided :icon="EditPen">
                                                Editar incidencia
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="day.incident" command="remove-incident" :icon="Delete">
                                                Quitar incidencia
                                            </el-dropdown-item>
                                        </el-dropdown-menu>
                                    </template>
                                </el-dropdown>
                            </span>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <el-empty v-else :image-size="90" :description="emptyDescription" />

        <AttendanceFormDialog
            v-model="attendanceDialogVisible"
            :record="editingRecord"
            :users="users"
            :statuses="attendanceStatuses"
            :default-date="attendancePreset.date"
            :default-user-id="attendancePreset.user_id"
            :conflict-label="attendanceConflict"
            :store-url="urls.attendanceStore"
            @saved="(payload) => handleSaved(payload?.message ?? 'Registro de asistencia guardado.')"
        />

        <IncidentFormDialog
            v-model="incidentDialogVisible"
            :incident="editingIncident"
            :users="users"
            :types="incidentTypes"
            :statuses="incidentStatuses"
            :preset-type="incidentPreset.type"
            :preset-status="incidentPreset.status"
            :default-date="incidentPreset.date"
            :default-user-id="incidentPreset.user_id"
            :conflict-label="incidentConflict"
            :store-url="urls.incidentStore"
            @saved="(payload) => handleSaved(payload?.message ?? 'Incidencia guardada.')"
        />
    </div>
</template>

<style scoped>
.period-detail {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    width: fit-content;
    font-size: 0.8rem;
    font-weight: 600;
    color: #64748b;
    text-decoration: none;
    transition: color 0.15s ease;
}

.back:hover {
    color: #4338ca;
}

/* Hero */
.hero {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    overflow: hidden;
    padding: 22px 24px;
    border-radius: 20px;
    background:
        radial-gradient(120% 140% at 0% 0%, rgba(129, 140, 248, 0.35) 0%, rgba(67, 56, 202, 0) 55%),
        linear-gradient(135deg, #1e1b4b 0%, #312e81 55%, #4338ca 100%);
    color: #eef2ff;
    box-shadow: 0 28px 50px -34px rgba(49, 46, 129, 0.85);
}

.hero__glow {
    position: absolute;
    top: -70px;
    right: -40px;
    width: 220px;
    height: 220px;
    border-radius: 999px;
    background: rgba(129, 140, 248, 0.35);
    filter: blur(50px);
}

.hero__body {
    position: relative;
    min-width: 0;
    flex: 1;
}

.hero__eyebrow {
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

.hero__chip {
    padding: 2px 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    font-size: 0.64rem;
    letter-spacing: 0.06em;
    color: #e0e7ff;
}

.hero__chip--open {
    background: #34d399;
    color: #064e3b;
}

.hero__chip--closed {
    background: rgba(255, 255, 255, 0.18);
    color: #e2e8f0;
}

.hero__chip--upcoming {
    background: #fbbf24;
    color: #78350f;
}

.hero__title {
    margin: 6px 0 0;
    font-size: 1.55rem;
    line-height: 1.2;
    font-weight: 650;
    letter-spacing: -0.01em;
    color: #fff;
}

.hero__meta {
    margin: 4px 0 0;
    font-size: 0.82rem;
    color: #c7d2fe;
}

.hero__dot {
    margin: 0 4px;
    color: rgba(255, 255, 255, 0.45);
}

.hero__meta-days {
    white-space: nowrap;
}

.hero__facts {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 12px;
}

.fact {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.12);
    font-size: 0.72rem;
    color: #e0e7ff;
}

.hero__actions {
    position: relative;
    flex-shrink: 0;
}

.hero__actions :deep(.el-button--primary) {
    --el-button-bg-color: #ffffff;
    --el-button-border-color: #ffffff;
    --el-button-text-color: #3730a3;
    --el-button-hover-bg-color: #eef2ff;
    --el-button-hover-border-color: #eef2ff;
    --el-button-hover-text-color: #312e81;
    font-weight: 600;
}

/* Resumen */
.stats {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.stats__toggle {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    padding: 9px 12px;
    border: 1px solid #e6eaf2;
    border-radius: 14px;
    background: #fff;
    text-align: left;
    cursor: pointer;
    box-shadow: 0 14px 26px -28px rgba(15, 23, 42, 0.5);
}

.stats__chips {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.stats__chip {
    padding: 3px 8px;
    border-radius: 999px;
    background: #eef2ff;
    font-size: 0.68rem;
    font-weight: 500;
    color: #3730a3;
    white-space: nowrap;
}

.stats__chip strong {
    font-weight: 700;
}

.stats__more {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
    font-size: 0.68rem;
    font-weight: 650;
    color: #64748b;
}

.stats__chevron {
    transition: transform 0.18s ease;
}

.stats__chevron--open {
    transform: rotate(180deg);
}

.summary {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

.summary__card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid #e6eaf2;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 16px 32px -32px rgba(15, 23, 42, 0.5);
}

.summary__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 12px;
}

.summary__icon--indigo {
    background: #eef2ff;
    color: #4f46e5;
}

.summary__icon--emerald {
    background: #ecfdf5;
    color: #059669;
}

.summary__icon--violet {
    background: #f5f3ff;
    color: #7c3aed;
}

.summary__icon--amber {
    background: #fffbeb;
    color: #b45309;
}

.summary__value {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    color: #0f172a;
}

.summary__label {
    margin: 0;
    font-size: 0.74rem;
    color: #64748b;
}

.summary__note {
    margin: 2px 0 0;
    font-size: 0.66rem;
    font-weight: 700;
    color: #be123c;
}

/* Toolbar */
.toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.toolbar__search {
    width: min(300px, 100%);
}

.toolbar__actions {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-left: auto;
}

.toolbar__filters {
    display: flex;
    align-items: center;
    gap: 8px;
}

.sync {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    background: #ecfdf5;
    font-size: 0.7rem;
    font-weight: 600;
    color: #047857;
    white-space: nowrap;
}

.sync__dot {
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.6);
    animation: sync-pulse 2.4s ease-out infinite;
}

.sync--busy {
    background: #eef2ff;
    color: #4338ca;
}

.sync--busy .sync__dot {
    background: #6366f1;
    box-shadow: none;
    animation: sync-blink 1s ease-in-out infinite;
}

.sync--error {
    background: #fff1f2;
    color: #be123c;
}

.sync--error .sync__dot {
    background: #f43f5e;
    box-shadow: none;
    animation: none;
}

@keyframes sync-pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.55);
    }

    70% {
        box-shadow: 0 0 0 6px rgba(16, 185, 129, 0);
    }

    100% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
    }
}

@keyframes sync-blink {
    0%,
    100% {
        opacity: 1;
    }

    50% {
        opacity: 0.35;
    }
}

.filter-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 11px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    font: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    color: #475569;
    cursor: pointer;
    transition: border-color 0.15s ease, background 0.15s ease, color 0.15s ease;
}

.filter-btn:hover {
    border-color: #c7d2fe;
    color: #4338ca;
}

.filter-btn--active {
    border-color: #c7d2fe;
    background: #eef2ff;
    color: #4338ca;
}

.filter-btn__chevron {
    color: #94a3b8;
}

.toolbar__prenomina {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 12px;
    border: 1px solid #c7d2fe;
    border-radius: 10px;
    background: #eef2ff;
    font-size: 0.78rem;
    font-weight: 600;
    color: #4338ca;
    text-decoration: none;
    transition: background 0.15s ease, border-color 0.15s ease;
}

.toolbar__prenomina:hover {
    border-color: #a5b4fc;
    background: #e0e7ff;
}

/* Panel de días */
.days-panel {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.days-panel__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.days-panel__title {
    margin: 0;
    font-size: 0.8rem;
    font-weight: 650;
    color: #0f172a;
}

.days-panel__all {
    border: 0;
    background: none;
    font: inherit;
    font-size: 0.72rem;
    font-weight: 600;
    color: #4f46e5;
    cursor: pointer;
}

.days-panel__all:disabled {
    color: #cbd5e1;
    cursor: default;
}

.days-panel__grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 4px;
}

.day-chip {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1px;
    padding: 5px 0;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #fff;
    font: inherit;
    color: #64748b;
    cursor: pointer;
    transition: border-color 0.15s ease, background 0.15s ease, color 0.15s ease;
}

.day-chip__weekday {
    font-size: 0.56rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.day-chip__number {
    font-size: 0.78rem;
    font-weight: 700;
    color: #334155;
}

.day-chip:hover {
    border-color: #c7d2fe;
}

.day-chip--active {
    border-color: #6366f1;
    background: #6366f1;
    color: #e0e7ff;
}

.day-chip--active .day-chip__number {
    color: #fff;
}

.day-chip--today:not(.day-chip--active) {
    border-color: #fbbf24;
}

.days-panel__switch {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.74rem;
    font-weight: 500;
    color: #475569;
    cursor: pointer;
}

.days-panel__hint {
    margin: 0;
    font-size: 0.68rem;
    color: #94a3b8;
}

.btn-label--short {
    display: none;
}

/* Empleados */
.employees {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.employee {
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 45px -40px rgba(15, 23, 42, 0.45);
    overflow: hidden;
}

.employee__head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    border-bottom: 1px solid #eef2f7;
    background: #fbfdff;
}

.employee__avatar {
    flex-shrink: 0;
    background: #e0e7ff;
    color: #4338ca;
    font-weight: 600;
}

.employee__identity {
    min-width: 0;
    flex: 1;
}

.employee__name {
    margin: 0;
    font-size: 0.9rem;
    font-weight: 650;
    color: #0f172a;
}

.employee__badge {
    margin-left: 6px;
    padding: 1px 7px;
    border-radius: 999px;
    background: #f1f5f9;
    font-size: 0.62rem;
    font-weight: 700;
    color: #64748b;
}

.employee__meta {
    margin: 2px 0 0;
    font-size: 0.74rem;
    color: #94a3b8;
}

.employee__totals {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    font-size: 0.7rem;
    color: #64748b;
}

.employee__totals span {
    padding: 3px 9px;
    border-radius: 999px;
    background: #f1f5f9;
    white-space: nowrap;
}

.employee__extra {
    background: #ecfdf5 !important;
    color: #047857;
    font-weight: 600;
}

.employee__scroll {
    overflow-x: auto;
}

.cell--info {
    display: none;
}

.grid {
    min-width: 690px;
}

.grid__head,
.grid__row {
    display: grid;
    grid-template-columns: 70px 80px minmax(96px, 1fr) 76px minmax(88px, 1fr) 72px 118px 42px;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
}

.grid__head {
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #94a3b8;
    background: #f8fafc;
    border-bottom: 1px solid #eef2f7;
}

.grid__row {
    border-bottom: 1px solid #f4f7fb;
    transition: background 0.15s ease;
}

.grid__row:last-child {
    border-bottom: 0;
}

.grid__row:hover {
    background: #fbfdff;
}

.grid__row--today {
    background: #eef2ff;
}

.grid__row--today:hover {
    background: #e6ebff;
}

.grid__row--rest {
    background: #fcfdff;
}

.grid__row--future {
    opacity: 0.7;
}

.cell {
    min-width: 0;
    font-size: 0.8rem;
    color: #1e293b;
}

.cell--date {
    display: flex;
    align-items: baseline;
    gap: 5px;
}

.cell--date strong {
    font-size: 0.88rem;
    color: #0f172a;
}

.cell--date small {
    font-size: 0.68rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #94a3b8;
}

.cell--time {
    font-variant-numeric: tabular-nums;
    color: #334155;
}

.cell__tag {
    margin-left: 5px;
    padding: 1px 6px;
    border-radius: 999px;
    background: #fef3c7;
    font-size: 0.62rem;
    font-weight: 700;
    color: #92400e;
}

.cell__tag--over {
    background: #ffe4e6;
    color: #9f1239;
}

.cell__extra {
    padding: 1px 7px;
    border-radius: 999px;
    background: #ecfdf5;
    font-size: 0.7rem;
    font-weight: 700;
    color: #047857;
}

.cell--band {
    grid-column: 2 / 8;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 2px 8px;
    padding: 7px 12px;
    border-radius: 10px;
    font-size: 0.78rem;
    font-weight: 600;
    text-align: center;
}

.band__label {
    white-space: nowrap;
}

.band__hint {
    font-size: 0.7rem;
    font-weight: 500;
    opacity: 0.8;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
}

.band--amber {
    background: #fef3c7;
    color: #92400e;
}

.band--rose {
    background: #ffe4e6;
    color: #9f1239;
}

.band--violet {
    background: #ede9fe;
    color: #5b21b6;
}

.band--sky {
    background: #e0f2fe;
    color: #075985;
}

.band--orange {
    background: #ffedd5;
    color: #9a3412;
}

.band--teal {
    background: #ccfbf1;
    color: #115e59;
}

.band--emerald {
    background: #d1fae5;
    color: #065f46;
}

.band--slate {
    background: #f1f5f9;
    color: #475569;
}

.pill {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 600;
    white-space: nowrap;
}

.pill--emerald {
    background: #ecfdf5;
    color: #047857;
}

.pill--amber {
    background: #fef3c7;
    color: #92400e;
}

.pill--rose {
    background: #ffe4e6;
    color: #9f1239;
}

.pill--violet {
    background: #ede9fe;
    color: #5b21b6;
}

.pill--sky {
    background: #e0f2fe;
    color: #075985;
}

.pill--orange {
    background: #ffedd5;
    color: #9a3412;
}

.pill--teal {
    background: #ccfbf1;
    color: #115e59;
}

.pill--slate {
    background: #f1f5f9;
    color: #64748b;
}

.cell--actions {
    display: flex;
    justify-content: flex-end;
}

.more {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border: 1px solid transparent;
    border-radius: 9px;
    background: transparent;
    color: #64748b;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.more:hover {
    border-color: #e2e8f0;
    background: #fff;
    color: #4338ca;
}

.more:focus-visible {
    outline: none;
    border-color: #a5b4fc;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.16);
}

@media (max-width: 900px) {
    .summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .period-detail {
        gap: 12px;
    }

    .back {
        font-size: 0.72rem;
    }

    .hero {
        gap: 0;
        padding: 14px 16px;
        border-radius: 16px;
    }

    .hero__eyebrow {
        font-size: 0.62rem;
    }

    .hero__chip {
        padding: 1px 7px;
        font-size: 0.6rem;
    }

    .hero__title {
        margin-top: 4px;
        font-size: 1.02rem;
        line-height: 1.3;
    }

    .hero__meta {
        margin-top: 2px;
        font-size: 0.72rem;
    }

    .hero__facts {
        gap: 5px;
        margin-top: 8px;
    }

    .fact {
        gap: 4px;
        padding: 3px 8px;
        font-size: 0.64rem;
    }

    .fact--wide {
        display: none;
    }

    .stats__toggle {
        display: flex;
        padding: 8px 10px;
    }

    .stats__chip {
        padding: 2px 7px;
        font-size: 0.64rem;
    }

    .stats__more {
        font-size: 0.64rem;
    }

    .summary {
        display: none;
        gap: 8px;
    }

    .summary.summary--open {
        display: grid;
    }

    .summary__card {
        gap: 8px;
        padding: 10px;
        border-radius: 12px;
    }

    .summary__icon {
        width: 30px;
        height: 30px;
        border-radius: 9px;
    }

    .summary__icon :deep(.el-icon) {
        font-size: 15px;
    }

    .summary__value {
        font-size: 0.86rem;
        white-space: nowrap;
    }

    .summary__label {
        font-size: 0.63rem;
        line-height: 1.25;
    }

    .toolbar {
        gap: 8px;
    }

    .toolbar__search {
        width: 100%;
    }

    .toolbar__filters {
        width: 100%;
        gap: 8px;
    }

    .filter-btn {
        flex: 1 1 auto;
        justify-content: center;
        min-width: 0;
        padding: 7px 9px;
        font-size: 0.74rem;
    }

    .filter-btn__label {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .toolbar__prenomina {
        flex: 0 0 auto;
        padding: 7px 10px;
        font-size: 0.74rem;
    }

    .toolbar__actions {
        width: 100%;
        gap: 8px;
    }

    .sync {
        padding: 4px 8px;
        font-size: 0.64rem;
    }

    .toolbar__actions :deep(.el-button) {
        flex: 1 1 auto;
        min-width: 0;
        margin-left: 0;
        padding: 8px 10px;
        font-size: 0.82rem;
    }

    .btn-label--full {
        display: none;
    }

    .btn-label--short {
        display: inline;
    }

    .employee__head {
        flex-wrap: wrap;
        gap: 10px;
        padding: 12px;
    }

    .employee__totals {
        width: 100%;
        gap: 5px;
        font-size: 0.64rem;
    }

    .employee__totals span {
        padding: 2px 7px;
    }

    .employee {
        border-radius: 14px;
    }

    /* Cada día como tarjeta compacta, sin scroll horizontal */
    .employee__scroll {
        overflow-x: visible;
    }

    .grid {
        min-width: 0;
    }

    .grid__head {
        display: none;
    }

    .grid__row {
        grid-template-columns: auto 1fr auto;
        grid-template-areas:
            'date status actions'
            'info info info';
        gap: 6px 8px;
        padding: 9px 12px;
    }

    .cell--date {
        grid-area: date;
    }

    .cell--date strong {
        font-size: 0.8rem;
    }

    .cell--date small {
        font-size: 0.62rem;
    }

    .cell--status {
        grid-area: status;
        justify-self: start;
    }

    .cell--actions {
        grid-area: actions;
    }

    .cell--time {
        display: none;
    }

    .cell--band {
        grid-area: info;
        grid-column: auto;
        justify-content: center;
        gap: 2px 8px;
        padding: 5px 9px;
        font-size: 0.72rem;
    }

    .band__hint {
        white-space: normal;
        overflow: visible;
        text-overflow: clip;
    }

    .cell--info {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        grid-area: info;
        font-size: 0.72rem;
        font-variant-numeric: tabular-nums;
        color: #64748b;
    }

    .cell--info-times {
        font-weight: 600;
        color: #334155;
    }

    .cell--info-worked {
        padding: 1px 7px;
        border-radius: 999px;
        background: #f1f5f9;
        font-size: 0.66rem;
        font-weight: 600;
        color: #475569;
    }

    .cell--info .cell__tag {
        margin-left: 0;
        font-size: 0.66rem;
    }

    .pill {
        font-size: 0.64rem;
        padding: 1px 7px;
    }
}

@media (max-width: 400px) {
    .stats__more-text {
        display: none;
    }
}
</style>
