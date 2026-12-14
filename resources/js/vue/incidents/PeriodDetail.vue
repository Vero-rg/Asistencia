<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowLeft,
    ArrowLeftBold,
    ArrowRightBold,
    Calendar,
    Check,
    Clock,
    Close,
    Delete,
    EditPen,
    MapLocation,
    MoreFilled,
    Plus,
    Printer,
    Search,
    Timer,
    Warning,
} from '@element-plus/icons-vue';

import AttendanceFormDialog from './AttendanceFormDialog.vue';
import IncidentFormDialog from './IncidentFormDialog.vue';
import PunchFormDialog from './PunchFormDialog.vue';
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
    navigation: {
        type: Object,
        default: () => ({ previous: null, next: null }),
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
    summary: {
        type: Object,
        default: () => ({}),
    },
    urls: {
        type: Object,
        required: true,
    },
    /**
     * Permisos del usuario para editar o eliminar registros del periodo.
     */
    can: {
        type: Object,
        default: () => ({ manage: true, delete: true }),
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

const attendanceList = ref([...props.attendance]);
const incidentsList = ref([...props.incidents]);
const summaryState = ref({ ...props.summary });
const search = ref('');
const refreshing = ref(false);
const busyKey = ref(null);
const summaryOpen = ref(false);
const lateOpenKey = ref(null);
const selectedDates = ref(props.days.map((day) => day.date));
const onlyWithActivity = ref(false);

const SYNC_INTERVAL = 15000;
let syncTimer = null;

const attendanceDialogVisible = ref(false);
const editingRecord = ref(null);
const attendancePreset = reactive({ user_id: null, date: '' });
const attendanceConflict = ref(null);

const incidentDialogVisible = ref(false);
const editingIncident = ref(null);
const incidentPreset = reactive({ type: '', user_id: null, date: '' });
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

/**
 * Hover hint of a late check-in: schedule start, tolerance and elapsed lateness.
 */
function lateHint(day) {
    const record = day.record;

    if (!record?.late_exceeds) {
        return null;
    }

    const scheduled = record.scheduled_start_label ?? '—';
    const tolerance = record.tolerance_minutes ?? toleranceMinutes.value;

    return `Entrada ${record.check_in} · horario ${scheduled} · tolerancia ${tolerance} min · retardo de ${record.late_label}`;
}

/**
 * Detail of the retardo, shown on hover or by tapping the clock.
 */
function lateDetail(day) {
    const record = day.record;

    if (!record?.late_exceeds) {
        return null;
    }

    return {
        label: `Retardo de ${record.late_label ?? '—'}`,
        entry: `Entrada ${record.check_in ?? '—'} · horario ${record.scheduled_start_label ?? '—'}`,
        tolerance: `Tolerancia ${record.tolerance_minutes ?? toleranceMinutes.value} min`,
    };
}

function openLate(key) {
    lateOpenKey.value = key;
}

function closeLate() {
    lateOpenKey.value = null;
}

/**
 * Any click outside the late chip closes its detail.
 */
function handleDocumentClick() {
    closeLate();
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

const receiptsUrl = computed(() => {
    const params = new URLSearchParams({ vista: 'empleado' });

    if (!allDatesSelected.value) {
        selectedDates.value.forEach((date) => params.append('dias[]', date));
    }

    return `${props.urls.recibos}?${params.toString()}`;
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

                return {
                    ...day,
                    key,
                    is_working_day: user.has_schedule
                        ? (user.working_days ?? []).includes(day.iso_weekday)
                        : false,
                    has_schedule: Boolean(user.has_schedule),
                    record: attendanceMap.value.get(key) ?? null,
                    incident: dayIncidents[0] ?? null,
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
                hasActivity: days.some((day) => day.record || day.incident),
            };
        })
        .filter((row) => !onlyWithActivity.value || row.hasActivity);
});

/*
 * Detalle de los registros del día: cada marca de reloj con la ubicación GPS
 * capturada en el kiosco. El modal se rearma con el estado vivo para que
 * cualquier sincronización refresque las horas sin cerrar la ventana.
 */
const recordsDialogVisible = ref(false);
const recordsPreset = reactive({ user_id: null, date: '' });

const recordsRow = computed(
    () => employeeRows.value.find((row) => row.user.id === recordsPreset.user_id) ?? null,
);

const recordsDay = computed(
    () => recordsRow.value?.days.find((day) => day.date === recordsPreset.date) ?? null,
);

const recordsPunches = computed(() => recordsDay.value?.record?.punches ?? []);

const recordsRegistered = computed(
    () => recordsPunches.value.filter((punch) => punch.time).length,
);

const recordsLocated = computed(
    () => recordsPunches.value.filter((punch) => punch.time && punch.location).length,
);

function punchCount(day) {
    return (day.record?.punches ?? []).filter((punch) => punch.time).length;
}

function punchCountLabel(day) {
    const total = punchCount(day);

    return total === 1 ? '1 registro' : `${total} registros`;
}

function dayLocated(day) {
    return (day.record?.punches ?? []).some((punch) => punch.time && punch.location);
}

function mapsUrl(location) {
    if (!location) {
        return null;
    }

    return `https://www.google.com/maps?q=${location.lat},${location.lng}`;
}

function coordLabel(location) {
    if (!location) {
        return null;
    }

    return `${Number(location.lat).toFixed(5)}, ${Number(location.lng).toFixed(5)}`;
}

function openRecords(employee, day) {
    recordsPreset.user_id = employee.id;
    recordsPreset.date = day.date;
    recordsDialogVisible.value = true;
}

function editFromRecords() {
    const row = recordsRow.value;
    const day = recordsDay.value;

    if (!row || !day) {
        return;
    }

    recordsDialogVisible.value = false;
    openAttendance(row.user, day);
}

/*
 * Edición en línea de una marca del día (hora) y alta de una marca nueva.
 */
const editingPunchKey = ref(null);
const editingPunchTime = ref('');
const savingPunchKey = ref(null);
const punchDialogVisible = ref(false);
const punchPreset = reactive({ user_id: null, user_name: '', date: '' });

/**
 * Avisa a la barra de reloj (u otras islas) que la asistencia de hoy cambió.
 */
function notifyAttendanceChanged() {
    window.dispatchEvent(new CustomEvent('attendance:changed'));
}

function startPunchEdit(punch) {
    if (!props.can.manage || !punch.time) {
        return;
    }

    editingPunchKey.value = punch.key;
    editingPunchTime.value = punch.time;
}

function cancelPunchEdit() {
    editingPunchKey.value = null;
    editingPunchTime.value = '';
}

async function savePunch(punch) {
    if (!editingPunchTime.value) {
        ElMessage.error('Indica la hora del registro.');

        return;
    }

    savingPunchKey.value = punch.key;

    try {
        const response = await sendJson(punch.update_url, 'PUT', {
            event: punch.key,
            time: editingPunchTime.value,
        });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo actualizar el registro.'));

            return;
        }

        cancelPunchEdit();
        await refresh();
        notifyAttendanceChanged();

        if (response.data?.message) {
            ElMessage.success(response.data.message);
        }
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        savingPunchKey.value = null;
    }
}

async function removePunch(punch) {
    if (!punch.time) {
        return;
    }

    try {
        await ElMessageBox.confirm(
            `Se eliminará la marca de «${punch.label}» del ${recordsDay.value?.date_label ?? 'día'}.`,
            'Eliminar registro',
            {
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            },
        );
    } catch (error) {
        return;
    }

    savingPunchKey.value = punch.key;

    try {
        const response = await sendDelete(punch.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el registro.'));

            return;
        }

        if (editingPunchKey.value === punch.key) {
            cancelPunchEdit();
        }

        // Si se borró la última marca, el día completo desaparece: cierra el modal.
        if (response.data?.deleted_id) {
            recordsDialogVisible.value = false;
        }

        await refresh();
        notifyAttendanceChanged();
        ElMessage.success(response.data?.message ?? 'Registro eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        savingPunchKey.value = null;
    }
}

function openNewPunch() {
    const row = recordsRow.value;

    if (!row) {
        return;
    }

    punchPreset.user_id = row.user.id;
    punchPreset.user_name = row.user.name;
    punchPreset.date = recordsPreset.date;
    punchDialogVisible.value = true;
}

async function handlePunchSaved(payload) {
    if (payload?.date) {
        recordsPreset.date = payload.date;
    }

    cancelPunchEdit();
    await refresh();
    notifyAttendanceChanged();
    ElMessage.success(payload?.message ?? 'Registro agregado.');
}

/**
 * Fecha de hoy en formato Y-m-d, independiente del periodo que se esté viendo.
 */
function isoToday() {
    const now = new Date();

    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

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
        permiso_con_goce: 'sky',
        permiso_sin_goce: 'orange',
        vacaciones: 'amber',
        descanso: 'emerald',
        incapacidad_laboral: 'violet',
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

function dayStatus(day) {
    if (day.incident) {
        return { label: incidentLabel(day.incident), tone: tone(day.incident) };
    }

    if (day.record) {
        // El día conserva marcas sueltas (comida o salida) pero ya no tiene entrada.
        if (day.record.status === 'incomplete') {
            return { label: 'Sin entrada', tone: 'slate' };
        }

        if (day.record.late_exceeds) {
            return { label: 'Retardo', tone: 'amber' };
        }

        return {
            label: day.record.status_label === 'Retardo' ? 'Presente' : day.record.status_label,
            tone: 'emerald',
        };
    }

    if (!day.has_schedule) {
        return { label: day.is_future ? 'Por venir' : 'Sin registro', tone: 'slate' };
    }

    if (!day.is_working_day) {
        return { label: 'Día de descanso', tone: 'emerald' };
    }

    return { label: day.is_future ? 'Por venir' : 'Sin registro', tone: 'slate' };
}

/**
 * Día de descanso: el empleado tiene horario asignado y ese día no le toca
 * trabajar. Se marca como tal salvo que haya asistencia o incidencia que mostrar.
 */
function isRestDay(day) {
    return day.has_schedule && !day.is_working_day && !day.record && !day.incident;
}

async function refresh(silent = true) {
    refreshing.value = true;

    try {
        const response = await fetch(props.urls.refresh, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            if (!silent) {
                ElMessage.error('No se pudo actualizar el periodo.');
            }

            return false;
        }

        const data = await response.json();
        attendanceList.value = data.attendance ?? [];
        incidentsList.value = data.incidents ?? [];
        summaryState.value = data.summary ?? summaryState.value;

        return true;
    } catch (error) {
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
    document.addEventListener('click', handleDocumentClick);
    window.addEventListener('focus', handleVisibilityChange);
    window.addEventListener('attendance:registered', handleAttendanceRegistered);
});

onBeforeUnmount(() => {
    stopSync();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    document.removeEventListener('click', handleDocumentClick);
    window.removeEventListener('focus', handleVisibilityChange);
    window.removeEventListener('attendance:registered', handleAttendanceRegistered);
});

function openAttendance(employee, day) {
    editingRecord.value = day.record;
    attendancePreset.user_id = employee.id;
    attendancePreset.date = day.date;
    attendanceConflict.value = day.incident ? incidentLabel(day.incident) : null;
    attendanceDialogVisible.value = true;
}

function openIncident(employee, day, incident = null) {
    editingIncident.value = incident;
    incidentPreset.user_id = employee.id;
    incidentPreset.date = day.date;
    incidentPreset.type = incident?.type ?? props.incidentTypes[0]?.value ?? '';
    incidentConflict.value = day.record
        ? `Asistencia ${day.record.check_in ?? '—'} – ${day.record.check_out ?? 'sin salida'}`
        : null;
    incidentDialogVisible.value = true;
}

async function handleSaved(message) {
    incidentDialogVisible.value = false;
    attendanceDialogVisible.value = false;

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

    if (day.record && !(await confirmDayRecordsRemoval(day, preset.label))) {
        return;
    }

    if (day.incident && !(await confirmIncidentReplacement(day, preset.label))) {
        return;
    }

    busyKey.value = day.key;

    try {
        const response = await sendJson(props.urls.incidentStore, 'POST', {
            user_id: employee.id,
            type: preset.type,
            occurred_on: day.date,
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
 * Attendance range of the day, described for the confirmation message.
 */
function dayRecordLabel(day) {
    if (!day.record) {
        return null;
    }

    const range = day.record.check_in
        ? `${day.record.check_in} – ${day.record.check_out ?? 'sin salida'}`
        : 'sin horario';

    return `un registro de asistencia (${range})`;
}

/**
 * Si el día ya tiene una incidencia, se pregunta antes de reemplazarla.
 */
async function confirmIncidentReplacement(day, label) {
    try {
        await ElMessageBox.confirm(
            `Ese día ya tiene «${incidentLabel(day.incident)}». Al agregar «${label}» se reemplazará esa incidencia.`,
            'Ese día ya tiene una incidencia',
            {
                confirmButtonText: 'Sí, reemplazar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            },
        );

        return true;
    } catch (error) {
        return false;
    }
}

/**
 * The day holds attendance or an incident, never both: ask before replacing what exists.
 */
async function confirmDayRecordsRemoval(day, label) {
    const existing = dayRecordLabel(day);

    if (!existing) {
        return true;
    }

    try {
        await ElMessageBox.confirm(
            `Ese día tiene ${existing}. Al agregar «${label}» se quitará el registro de asistencia del día.`,
            'Se quitará el registro de asistencia',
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

/**
 * Remove the retardo of the day, or mark it again so it counts once more.
 *
 * The check-in time is never touched: only the derived retardo is ignored while it is waived.
 */
async function toggleLateRetardo(day) {
    const record = day.record;

    if (!record?.late_url) {
        return;
    }

    const waived = !record.late_waived;
    busyKey.value = day.key;

    try {
        const response = await sendJson(record.late_url, 'PATCH', { waived });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo actualizar el retardo.'));

            return;
        }

        await refresh();
        ElMessage.success(
            response.data?.message ?? (waived ? 'Se quitó el retardo del día.' : 'El retardo volvió a contar.'),
        );
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        busyKey.value = null;
    }
}

function handleCommand(command, employee, day) {
    if (command === 'records') {
        openRecords(employee, day);

        return;
    }

    if (command === 'remove-incident') {
        if (props.can.delete) {
            removeIncident(day.incident, incidentLabel(day.incident));
        }

        return;
    }

    if (!props.can.manage) {
        return;
    }

    switch (command) {
        case 'attendance':
            openAttendance(employee, day);
            break;
        case 'toggle-late':
            toggleLateRetardo(day);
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
        case 'edit-incident':
            openIncident(employee, day, day.incident);
            break;
    }
}

/**
 * Nueva incidencia: siempre arranca en el día de hoy y sin empleado elegido,
 * para que nadie guarde por error sobre la persona que quedó seleccionada.
 */
function openNewIncident() {
    editingIncident.value = null;
    incidentConflict.value = null;
    incidentPreset.user_id = null;
    incidentPreset.date = isoToday();
    incidentPreset.type = props.incidentTypes[0]?.value ?? '';
    incidentDialogVisible.value = true;
}
</script>

<template>
    <div class="period-detail">
        <a class="back" :href="urls.index">
            <span class="back__icon"><el-icon :size="13"><ArrowLeft /></el-icon></span>
            Volver a periodos de nómina
        </a>

        <section class="hero">
            <span class="hero__accent"></span>

            <div class="hero__body">
                <p class="hero__eyebrow">
                    {{ settings.frequency_label }}
                    <span class="hero__chip" :class="`hero__chip--${period.status}`">{{ period.status_label }}</span>
                </p>

                <div class="hero__title-row">
                    <el-tooltip
                        :content="
                            navigation.previous
                                ? `Periodo anterior · ${navigation.previous.label}`
                                : 'No hay un periodo anterior'
                        "
                        placement="bottom"
                        :show-after="150"
                        :hide-after="0"
                    >
                        <a
                            v-if="navigation.previous"
                            class="pager__btn"
                            :href="navigation.previous.url"
                            :aria-label="`Ir al periodo anterior: ${navigation.previous.label}`"
                        >
                            <el-icon :size="14"><ArrowLeftBold /></el-icon>
                        </a>
                        <span v-else class="pager__btn pager__btn--off" aria-disabled="true">
                            <el-icon :size="14"><ArrowLeftBold /></el-icon>
                        </span>
                    </el-tooltip>

                    <h1 class="hero__title">{{ period.label }}</h1>

                    <el-tooltip
                        :content="
                            navigation.next
                                ? `Periodo siguiente · ${navigation.next.label}`
                                : 'El periodo siguiente se abre cuando cierra el actual'
                        "
                        placement="bottom"
                        :show-after="150"
                        :hide-after="0"
                    >
                        <a
                            v-if="navigation.next"
                            class="pager__btn"
                            :href="navigation.next.url"
                            :aria-label="`Ir al periodo siguiente: ${navigation.next.label}`"
                        >
                            <el-icon :size="14"><ArrowRightBold /></el-icon>
                        </a>
                        <span v-else class="pager__btn pager__btn--off" aria-disabled="true">
                            <el-icon :size="14"><ArrowRightBold /></el-icon>
                        </span>
                    </el-tooltip>
                </div>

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

            <div class="hero__aside">
                <span class="hero__days">
                    <strong>{{ period.days }}</strong>
                    <span>días</span>
                </span>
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
                            {{ summaryState.incidents_count === 1 ? 'Incidencia' : 'Incidencias' }}
                        </p>
                        <p v-if="summaryState.retardos_count" class="summary__note">
                            {{ summaryState.retardos_count }}
                            {{ summaryState.retardos_count === 1 ? 'retardo' : 'retardos' }} fuera de tolerancia ·
                            {{ summaryState.late_label }}
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <div class="toolbar">
            <el-input
                v-model="search"
                class="toolbar__search el-field-island"
                placeholder="Buscar por nombre, número o puesto"
                clearable
                :prefix-icon="Search"
            />

            <div class="toolbar__filters">
                <el-popover
                    trigger="click"
                    placement="bottom-start"
                    width="min(320px, calc(100vw - 24px))"
                    popper-class="ios-pop"
                >
                    <template #reference>
                        <button
                            type="button"
                            class="ios-button ios-button--secondary ios-button--sm filter-btn"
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
                    class="ios-button ios-button--secondary ios-button--sm toolbar__receipts"
                    :href="receiptsUrl"
                    target="_blank"
                    rel="noopener"
                    title="Abrir los recibos del periodo para imprimir o guardar en PDF"
                >
                    <el-icon :size="14"><Printer /></el-icon>
                    <span class="btn-label btn-label--full">Recibos</span>
                    <span class="btn-label btn-label--short">PDF</span>
                </a>
            </div>

            <div class="toolbar__actions">
                <button type="button" class="ios-button ios-button--primary toolbar__new" @click="openNewIncident">
                    <el-icon :size="15"><Plus /></el-icon>
                    <span class="btn-label btn-label--full">Nueva incidencia</span>
                    <span class="btn-label btn-label--short">Incidencia</span>
                </button>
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
                            <span>Registros</span>
                            <span></span>
                        </div>

                        <div
                            v-for="day in row.days"
                            :key="day.key"
                            class="grid__row"
                            :class="{
                                'grid__row--today': day.is_today,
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
                                    <span
                                        v-if="day.incident.reason"
                                        class="band__hint"
                                        :title="day.incident.reason"
                                    >
                                        {{ day.incident.reason }}
                                    </span>
                                </span>
                            </template>

                            <template v-else-if="isRestDay(day)">
                                <span class="cell cell--band band--rest">
                                    <span class="band__label">Día de descanso</span>
                                </span>
                            </template>

                            <template v-else>
                                <span
                                    class="cell cell--time cell--entry"
                                    :class="{ 'cell--empty': !day.record?.check_in }"
                                >
                                    <el-tooltip
                                        v-if="day.record?.late_exceeds"
                                        :visible="lateOpenKey === day.key"
                                        placement="top"
                                        popper-class="late-pop"
                                        :show-after="0"
                                        :hide-after="0"
                                    >
                                        <template #content>
                                            <span class="late-pop__title">{{ lateDetail(day).label }}</span>
                                            <span class="late-pop__row">{{ lateDetail(day).entry }}</span>
                                            <span class="late-pop__row">
                                                {{ lateDetail(day).tolerance }} · fuera de tolerancia
                                            </span>
                                        </template>

                                        <button
                                            type="button"
                                            class="late-chip"
                                            :aria-label="`${lateHint(day)}. Ver detalle del retardo`"
                                            @mouseenter="openLate(day.key)"
                                            @mouseleave="closeLate"
                                            @focus="openLate(day.key)"
                                            @blur="closeLate"
                                            @click.stop="openLate(day.key)"
                                        >
                                            <span>{{ day.record.check_in }}</span>
                                            <el-icon :size="12" class="late-chip__icon"><Clock /></el-icon>
                                        </button>
                                    </el-tooltip>

                                    <template v-else>{{ day.record?.check_in ?? '—' }}</template>
                                </span>

                                <span class="cell cell--time" :class="{ 'cell--empty': !day.record?.meal_out }">
                                    {{ day.record?.meal_out ?? '—' }} – {{ day.record?.meal_in ?? '—' }}
                                </span>

                                <span class="cell cell--time" :class="{ 'cell--empty': !day.record?.check_out }">
                                    {{ day.record?.check_out ?? '—' }}
                                </span>

                                <span class="cell cell--time" :class="{ 'cell--empty': !day.record?.worked_label }">
                                    {{ day.record?.worked_label ?? '—' }}
                                </span>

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

                                <span class="cell cell--records">
                                    <button
                                        v-if="day.record"
                                        type="button"
                                        class="record-chip"
                                        :class="{ 'record-chip--mapped': dayLocated(day) }"
                                        :aria-label="`Ver ${punchCountLabel(day)} del ${day.weekday_label} ${day.date_label}`"
                                        @click.stop="openRecords(row.user, day)"
                                    >
                                        <el-icon :size="12"><MapLocation /></el-icon>
                                        {{ punchCount(day) }}
                                    </button>
                                    <template v-else>—</template>
                                </span>

                                <span class="cell cell--info">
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
                                        <span v-if="day.record.late_exceeds" class="cell__tag">
                                            <el-icon :size="11"><Clock /></el-icon>
                                            {{ day.record.late_label }} de retardo
                                        </span>
                                    </template>
                                </span>
                            </template>

                            <span class="cell cell--actions">
                                <el-dropdown
                                    trigger="click"
                                    placement="bottom-end"
                                    popper-class="ios-menu"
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
                                            <el-dropdown-item
                                                v-if="can.manage"
                                                command="attendance"
                                                :icon="EditPen"
                                            >
                                                {{ day.record ? 'Editar asistencia' : 'Registrar asistencia' }}
                                            </el-dropdown-item>

                                            <el-dropdown-item
                                                v-if="day.record"
                                                command="records"
                                                :icon="MapLocation"
                                            >
                                                Ver registros y ubicación
                                            </el-dropdown-item>

                                            <el-dropdown-item
                                                v-if="can.manage && day.record?.late_exceeds"
                                                command="toggle-late"
                                                :icon="Clock"
                                            >
                                                Quitar retardo
                                            </el-dropdown-item>
                                            <el-dropdown-item
                                                v-else-if="can.manage && day.record?.late_waived && day.record?.late_waivable"
                                                command="toggle-late"
                                                :icon="Clock"
                                            >
                                                Volver a marcar el retardo
                                            </el-dropdown-item>

                                            <template v-if="!day.incident && can.manage">
                                                <el-dropdown-item divided disabled class="ios-menu-label">
                                                    Incidencias
                                                </el-dropdown-item>
                                                <el-dropdown-item command="falta-injustificada">
                                                    Falta injustificada
                                                </el-dropdown-item>
                                                <el-dropdown-item command="falta-justificada">
                                                    Falta justificada
                                                </el-dropdown-item>
                                                <el-dropdown-item command="permiso-con-goce">
                                                    Permiso con goce
                                                </el-dropdown-item>
                                                <el-dropdown-item command="permiso-sin-goce">
                                                    Permiso sin goce
                                                </el-dropdown-item>
                                                <el-dropdown-item command="vacaciones">Vacaciones</el-dropdown-item>
                                                <el-dropdown-item command="descanso">Día de descanso</el-dropdown-item>
                                                <el-dropdown-item command="incapacidad-laboral">
                                                    Incapacidad laboral
                                                </el-dropdown-item>
                                                <el-dropdown-item command="incapacidad-general">
                                                    Incapacidad general
                                                </el-dropdown-item>
                                            </template>

                                            <template v-else-if="day.incident && (can.manage || can.delete)">
                                                <el-dropdown-item
                                                    v-if="can.manage"
                                                    command="edit-incident"
                                                    divided
                                                    :icon="EditPen"
                                                >
                                                    Editar incidencia
                                                </el-dropdown-item>
                                                <el-dropdown-item
                                                    v-if="can.delete"
                                                    command="remove-incident"
                                                    :icon="Delete"
                                                    :divided="!can.manage"
                                                >
                                                    Quitar incidencia
                                                </el-dropdown-item>
                                            </template>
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

        <el-dialog
            v-model="recordsDialogVisible"
            class="ios-dialog record-dialog"
            width="min(560px, 94vw)"
            top="6vh"
            append-to-body
        >
            <template #header>
                <div class="ios-dialog-head">
                    <span class="ios-dialog-head__icon">
                        <el-icon :size="17"><MapLocation /></el-icon>
                    </span>
                    <div class="ios-dialog-head__text">
                        <p class="ios-dialog-head__eyebrow">Registros del día</p>
                        <h2 class="ios-dialog-head__title">
                            {{ recordsRow?.user.name ?? 'Empleado' }}
                        </h2>
                        <p class="ios-dialog-head__hint">
                            {{ recordsDay?.weekday_label }} {{ recordsDay?.date_label }} ·
                            {{ recordsRegistered }} de {{ recordsPunches.length }} registros ·
                            {{ recordsLocated }} con ubicación
                        </p>
                    </div>
                </div>
            </template>

            <ol v-if="recordsPunches.length" class="record-list">
                <li v-for="punch in recordsPunches" :key="punch.key" class="record-list__item">
                    <span class="record-list__label">{{ punch.label }}</span>

                    <span v-if="editingPunchKey === punch.key" class="record-list__editor">
                        <el-time-picker
                            v-model="editingPunchTime"
                            format="HH:mm"
                            value-format="HH:mm"
                            placeholder="HH:MM"
                            size="small"
                            :clearable="false"
                            class="record-list__picker"
                        />
                        <button
                            type="button"
                            class="record-icon record-icon--confirm"
                            :disabled="savingPunchKey === punch.key"
                            aria-label="Guardar hora"
                            @click="savePunch(punch)"
                        >
                            <el-icon :size="14"><Check /></el-icon>
                        </button>
                        <button
                            type="button"
                            class="record-icon"
                            :disabled="savingPunchKey === punch.key"
                            aria-label="Cancelar edición"
                            @click="cancelPunchEdit"
                        >
                            <el-icon :size="14"><Close /></el-icon>
                        </button>
                    </span>

                    <span v-else class="record-list__time-wrap">
                        <span
                            class="record-list__time"
                            :class="{ 'record-list__time--empty': !punch.time }"
                        >
                            {{ punch.time ?? 'Sin registro' }}
                        </span>

                        <span v-if="punch.time && (can.manage || can.delete)" class="record-list__tools">
                            <button
                                v-if="can.manage"
                                type="button"
                                class="record-icon"
                                aria-label="Editar hora"
                                @click="startPunchEdit(punch)"
                            >
                                <el-icon :size="13"><EditPen /></el-icon>
                            </button>
                            <button
                                v-if="can.delete"
                                type="button"
                                class="record-icon record-icon--danger"
                                :disabled="savingPunchKey === punch.key"
                                aria-label="Eliminar registro"
                                @click="removePunch(punch)"
                            >
                                <el-icon :size="13"><Delete /></el-icon>
                            </button>
                        </span>
                    </span>

                    <span v-if="punch.location" class="record-list__place">
                        <a
                            class="record-list__link"
                            :href="mapsUrl(punch.location)"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <el-icon :size="12"><MapLocation /></el-icon>
                            {{ coordLabel(punch.location) }}
                        </a>
                    </span>

                    <span v-else class="record-list__place record-list__place--empty">
                        Sin ubicación
                    </span>
                </li>
            </ol>

            <p v-else class="record-list__empty">Este día todavía no tiene marcas de reloj.</p>

            <template #footer>
                <div class="record-actions">
                    <button type="button" class="ios-button" @click="recordsDialogVisible = false">
                        Cerrar
                    </button>
                    <button
                        v-if="can.manage"
                        type="button"
                        class="ios-button"
                        @click="openNewPunch"
                    >
                        <el-icon :size="15"><Plus /></el-icon>
                        Agregar registro
                    </button>
                    <button
                        v-if="can.manage"
                        type="button"
                        class="ios-button ios-button--primary"
                        @click="editFromRecords"
                    >
                        <el-icon :size="15"><EditPen /></el-icon>
                        Editar asistencia
                    </button>
                </div>
            </template>
        </el-dialog>

        <PunchFormDialog
            v-model="punchDialogVisible"
            :user-id="punchPreset.user_id"
            :user-name="punchPreset.user_name"
            :records="attendanceList"
            :default-date="punchPreset.date"
            :min-date="period.start_date ?? ''"
            :max-date="period.end_date ?? ''"
            :store-url="urls.attendancePunchStore"
            @saved="handlePunchSaved"
        />

        <AttendanceFormDialog
            v-model="attendanceDialogVisible"
            :record="editingRecord"
            :users="users"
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
            :preset-type="incidentPreset.type"
            :default-date="incidentPreset.date"
            :default-user-id="incidentPreset.user_id"
            :conflict-label="incidentConflict"
            :store-url="urls.incidentStore"
            :check-url="urls.incidentCheck"
            @saved="(payload) => handleSaved(payload?.message ?? 'Incidencia guardada.')"
        />
    </div>
</template>

<style>
/*
 * El detalle del retardo se teletransporta a <body>, así que sus estilos van sin `scoped`.
 */
.late-pop.el-popper {
    max-width: 15rem;
    padding: 0.55rem 0.75rem;
    border: 1px solid var(--ios-warning-line);
    border-radius: 0.85rem;
    background: var(--ios-srf-solid);
    color: var(--ios-text-3);
    box-shadow: 0 26px 50px -36px rgba(15, 23, 42, 0.6);
}

.late-pop.el-popper .el-popper__arrow::before {
    border: 1px solid var(--ios-warning-line);
    background: var(--ios-srf-solid);
}

.late-pop__title {
    display: block;
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--ios-warning-text);
}

.late-pop__row {
    display: block;
    margin-top: 0.12rem;
    font-size: 0.68rem;
    font-weight: 500;
    color: var(--ios-text-muted);
    white-space: nowrap;
}

/*
 * El modal de registros también se monta en <body>: sus estilos van sin `scoped`.
 */
.record-dialog .record-list {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.record-dialog .record-list__item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: 0.15rem 0.75rem;
    padding: 0.55rem 0.7rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 0.7rem;
    background: var(--ios-srf-muted);
}

.record-dialog .record-list__label {
    font-size: 0.74rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    color: var(--ios-text-2);
}

.record-dialog .record-list__time {
    font-size: 0.9rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    text-align: right;
    color: var(--ios-text);
}

.record-dialog .record-list__time-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.35rem;
}

.record-dialog .record-list__tools,
.record-dialog .record-list__editor {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.record-dialog .record-list__picker {
    width: 6.6rem;
}

.record-dialog .record-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.5rem;
    height: 1.5rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 0.5rem;
    background-color: var(--ios-srf-solid);
    color: var(--ios-text-2);
    cursor: pointer;
    transition: color 0.16s ease, border-color 0.16s ease, background-color 0.16s ease;
}

.record-dialog .record-icon:hover:not(:disabled) {
    border-color: var(--ios-tint-line);
    color: var(--ios-tint-strong);
}

.record-dialog .record-icon:disabled {
    opacity: 0.5;
    cursor: progress;
}

.record-dialog .record-icon--confirm {
    border-color: transparent;
    background-color: var(--ios-accent, #4f46e5);
    color: #fff;
}

.record-dialog .record-icon--confirm:hover:not(:disabled) {
    color: #fff;
    filter: brightness(1.05);
}

.record-dialog .record-icon--danger:hover:not(:disabled) {
    border-color: #fecaca;
    color: #b91c1c;
}

.record-dialog .record-list__time--empty {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--ios-text-faint);
}

.record-dialog .record-list__place {
    grid-column: 1 / -1;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.7rem;
    color: var(--ios-text-muted);
}

.record-dialog .record-list__place--empty {
    font-style: italic;
    color: var(--ios-text-faint);
}

.record-dialog .record-list__link {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: var(--ios-accent, #4f46e5);
    text-decoration: none;
}

.record-dialog .record-list__link:hover {
    text-decoration: underline;
}

.record-dialog .record-list__empty {
    margin: 0;
    padding: 1rem;
    border: 1px dashed var(--ios-hairline);
    border-radius: 0.7rem;
    font-size: 0.78rem;
    text-align: center;
    color: var(--ios-text-muted);
}

.record-dialog .record-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.5rem;
}
</style>

<style scoped>
.period-detail {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.back {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    width: fit-content;
    padding: 0.35rem 0.85rem 0.35rem 0.4rem;
    border: 1px solid var(--ios-hairline);
    border-radius: 999px;
    background-color: var(--ios-glass);
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--ios-text-muted);
    text-decoration: none;
    box-shadow: 0 10px 22px -24px rgba(15, 23, 42, 0.5);
    transition: color 0.16s ease, border-color 0.16s ease, background-color 0.16s ease;
}

.back__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.4rem;
    height: 1.4rem;
    border-radius: 999px;
    background-color: var(--ios-srf-soft);
    color: var(--ios-text-3);
    transition: background-color 0.16s ease, color 0.16s ease;
}

.back:hover {
    border-color: var(--ios-tint-line);
    background-color: var(--ios-srf-solid);
    color: var(--ios-tint-strong);
}

.back:hover .back__icon {
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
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
    padding: 20px 22px 20px 26px;
    border: 1px solid var(--ios-hairline);
    border-radius: var(--ios-radius-card);
    background: linear-gradient(180deg, var(--ios-srf-solid) 0%, var(--ios-srf-tint) 100%);
    box-shadow: 0 18px 36px -32px rgba(15, 23, 42, 0.5);
}

.hero__accent {
    position: absolute;
    top: 18px;
    bottom: 18px;
    left: 10px;
    width: 3px;
    border-radius: 999px;
    background: linear-gradient(180deg, var(--ios-tint-bright) 0%, var(--ios-accent-deep) 100%);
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
    color: var(--ios-text-faint);
}

.hero__chip {
    padding: 2px 9px;
    border-radius: 999px;
    background-color: var(--ios-srf-soft);
    font-size: 0.64rem;
    letter-spacing: 0.06em;
    color: var(--ios-text-3);
}

.hero__chip--open {
    background-color: var(--ios-success-soft);
    color: var(--ios-success-text);
}

.hero__chip--closed {
    background-color: var(--ios-srf-soft);
    color: var(--ios-text-3);
}

.hero__chip--upcoming {
    background-color: var(--ios-warning-soft);
    color: var(--ios-warning-text-2);
}

.hero__title-row {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
    margin-top: 6px;
}

.hero__title {
    margin: 0;
    min-width: 0;
    font-size: 1.55rem;
    line-height: 1.2;
    font-weight: 650;
    letter-spacing: -0.01em;
    color: var(--ios-text);
}

.hero__meta {
    margin: 4px 0 0;
    font-size: 0.82rem;
    color: var(--ios-text-muted);
}

.hero__dot {
    margin: 0 4px;
    color: var(--ios-text-ghost);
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
    border: 1px solid var(--ios-line-soft);
    border-radius: 999px;
    background-color: var(--ios-srf-muted);
    font-size: 0.72rem;
    color: var(--ios-text-3);
}

.fact .el-icon {
    color: var(--ios-text-faint);
}

.hero__aside {
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

/* Flechas para moverse entre periodos: ambas rodean al nombre del periodo */
.pager__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 30px;
    height: 30px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 999px;
    background-color: var(--ios-srf-muted);
    color: var(--ios-text-faint);
    text-decoration: none;
    transition:
        background-color 0.16s ease,
        border-color 0.16s ease,
        color 0.16s ease,
        transform 0.16s ease;
}

.pager__btn:hover {
    border-color: var(--ios-tint-line);
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.pager__btn:active {
    transform: scale(0.93);
}

.pager__btn:focus-visible {
    outline: none;
    color: var(--ios-tint-strong);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.22);
}

/* Cuando no hay periodo al que saltar la flecha se muestra apagada */
.pager__btn--off,
.pager__btn--off:hover {
    border-color: var(--ios-hairline);
    background-color: transparent;
    color: var(--ios-text-ghost);
    cursor: default;
    transform: none;
}

.hero__days {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 1px;
    min-width: 66px;
    padding: 9px 14px;
    border-radius: 14px;
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.hero__days strong {
    font-size: 1.22rem;
    line-height: 1;
    font-weight: 700;
    letter-spacing: -0.02em;
}

.hero__days span {
    font-size: 0.6rem;
    font-weight: 600;
    letter-spacing: 0.09em;
    text-transform: uppercase;
    color: var(--ios-tint-fg);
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
    border: 1px solid var(--ios-line-soft);
    border-radius: 14px;
    background: var(--ios-srf-solid);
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
    background: var(--ios-tint-soft);
    font-size: 0.68rem;
    font-weight: 500;
    color: var(--ios-tint-deep);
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
    color: var(--ios-text-muted);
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
    border: 1px solid var(--ios-line-soft);
    border-radius: 16px;
    background: var(--ios-srf-solid);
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
    background: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
}

.summary__icon--emerald {
    background: var(--ios-success-soft);
    color: var(--ios-success-text-2);
}

.summary__icon--violet {
    background: var(--ios-violet-soft);
    color: var(--ios-violet);
}

.summary__icon--amber {
    background: var(--ios-warning-soft);
    color: var(--ios-warning-text-2);
}

.summary__value {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--ios-text);
}

.summary__label {
    margin: 0;
    font-size: 0.74rem;
    color: var(--ios-text-muted);
}

.summary__note {
    margin: 2px 0 0;
    font-size: 0.66rem;
    font-weight: 700;
    color: var(--ios-danger-text-2);
}

/* Toolbar */
.toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.toolbar__search {
    width: min(340px, 100%);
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

.filter-btn {
    max-width: 100%;
    padding: 0.5rem 0.8rem;
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--ios-text-3);
}

.filter-btn__label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.filter-btn:hover {
    color: var(--ios-tint-strong);
}

.filter-btn--active {
    border-color: var(--ios-tint-line);
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.filter-btn__chevron {
    color: var(--ios-text-faint);
}

.toolbar__receipts {
    padding: 0.5rem 0.85rem;
    font-size: 0.76rem;
}

.toolbar__new {
    padding: 0.55rem 1rem;
    font-size: 0.8rem;
    line-height: 1.15;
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
    color: var(--ios-text);
}

.days-panel__all {
    border: 0;
    background: none;
    font: inherit;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--ios-tint-fg);
    cursor: pointer;
}

.days-panel__all:disabled {
    color: var(--ios-text-ghost);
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
    border: 1px solid var(--ios-line);
    border-radius: 9px;
    background: var(--ios-srf-solid);
    font: inherit;
    color: var(--ios-text-muted);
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
    color: var(--ios-text-2);
}

.day-chip:hover {
    border-color: var(--ios-tint-line);
}

.day-chip--active {
    border-color: var(--ios-accent-from);
    background: var(--ios-accent-from);
    color: var(--ios-on-tint);
}

.day-chip--active .day-chip__number {
    color: #fff;
}

.day-chip--today:not(.day-chip--active) {
    border-color: var(--ios-warning-line-3);
}

.days-panel__switch {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.74rem;
    font-weight: 500;
    color: var(--ios-text-3);
    cursor: pointer;
}

.days-panel__hint {
    margin: 0;
    font-size: 0.68rem;
    color: var(--ios-text-faint);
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
    border: 1px solid var(--ios-card-line);
    border-radius: var(--ios-radius-card);
    background-color: var(--ios-glass);
    box-shadow: 0 24px 50px -40px rgba(15, 23, 42, 0.5);
    overflow: hidden;
}

.employee__head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    border-bottom: 1px solid var(--ios-hairline);
    background-image: linear-gradient(180deg, var(--ios-glass-soft), var(--ios-card-line));
}

.employee__avatar {
    flex-shrink: 0;
    background: var(--ios-tint-soft-2);
    color: var(--ios-tint-strong);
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
    color: var(--ios-text);
}

.employee__badge {
    margin-left: 6px;
    padding: 1px 7px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.62rem;
    font-weight: 700;
    color: var(--ios-text-muted);
}

.employee__meta {
    margin: 2px 0 0;
    font-size: 0.74rem;
    color: var(--ios-text-faint);
}

.employee__totals {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    font-size: 0.7rem;
    color: var(--ios-text-muted);
}

.employee__totals span {
    padding: 3px 9px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    white-space: nowrap;
}

.employee__extra {
    background: var(--ios-success-soft) !important;
    color: var(--ios-success-text);
    font-weight: 600;
}

.employee__scroll {
    overflow-x: auto;
}

.cell--info {
    display: none;
}

.grid {
    min-width: 812px;
}

.grid__head,
.grid__row {
    display: grid;
    /* Columnas iguales: cubren todo el ancho de la tabla con el mismo espacio entre sí. */
    grid-template-columns: repeat(8, minmax(80px, 1fr)) 34px;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
}

.grid__head {
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-align: center;
    text-transform: uppercase;
    color: var(--ios-text-faint);
    background-color: var(--ios-srf-muted);
    border-bottom: 1px solid var(--ios-hairline);
}

.grid__row {
    border-bottom: 1px solid rgba(148, 163, 184, 0.14);
    transition: background-color 0.15s ease;
}

.grid__row:last-child {
    border-bottom: 0;
}

.grid__row:hover {
    background: var(--ios-srf-tint);
}

.grid__row--today {
    background: var(--ios-tint-soft);
}

.grid__row--today:hover {
    background: var(--ios-tint-soft-3);
}

.grid__row--future {
    opacity: 0.7;
}

.cell {
    min-width: 0;
    font-size: 0.82rem;
    /* Centrado en su columna: el espacio entre columnas queda parejo de lado a lado. */
    text-align: center;
    color: var(--ios-text-deep);
}

.cell--date {
    display: flex;
    justify-content: center;
    align-items: baseline;
    gap: 5px;
}

.cell--date strong {
    font-size: 0.88rem;
    color: var(--ios-text);
}

.cell--date small {
    font-size: 0.68rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--ios-text-faint);
}

.cell--time {
    font-variant-numeric: tabular-nums;
    font-weight: 600;
    letter-spacing: 0.005em;
    color: var(--ios-text);
    white-space: nowrap;
}

/* Las horas ya capturadas se leen más que los guiones de los huecos vacíos. */
.cell--empty {
    font-weight: 500;
    color: var(--ios-text-ghost);
}

.cell--entry {
    display: inline-flex;
    align-items: center;
    /* Se pega al centro de su columna, igual que el resto de las horas. */
    justify-self: center;
    gap: 5px;
}

/* Retardo fuera de la tolerancia: la entrada se marca en ámbar y lleva un reloj. */
.late-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 1px 7px 1px 6px;
    border: 1px solid var(--ios-warning-line);
    border-radius: 999px;
    background: var(--ios-warning-soft-2);
    font: inherit;
    font-variant-numeric: tabular-nums;
    font-weight: 700;
    color: var(--ios-warning-text);
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.late-chip:hover,
.late-chip:focus-visible {
    outline: none;
    border-color: var(--ios-warning-line-3);
    background: var(--ios-warning-line);
}

.late-chip__icon {
    color: var(--ios-warning-text-3);
}

.cell__tag {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    margin-left: 5px;
    padding: 1px 6px;
    border-radius: 999px;
    background: var(--ios-warning-soft-2);
    font-size: 0.62rem;
    font-weight: 700;
    color: var(--ios-warning-text);
}

.cell__extra {
    padding: 1px 7px;
    border-radius: 999px;
    background: var(--ios-success-soft);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ios-success-text);
}

.cell--band {
    grid-column: 2 / 9;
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
    background: var(--ios-warning-soft-2);
    color: var(--ios-warning-text);
}

.band--rose {
    background: var(--ios-danger-soft-2);
    color: var(--ios-danger-text-3);
}

.band--violet {
    background: var(--ios-violet-soft-2);
    color: var(--ios-violet-deepest);
}

.band--sky {
    background: var(--ios-info-soft-2);
    color: var(--ios-info-text-2);
}

.band--orange {
    background: var(--ios-warning-soft-4);
    color: var(--ios-warning-deep);
}

.band--teal {
    background: var(--ios-success-soft-2);
    color: var(--ios-success-deep-2);
}

/* Día de descanso: la etiqueta usa el mismo verde que la incidencia «Día de
   descanso», tanto si el descanso viene del horario como si se registra a mano.
   La fila se deja con su fondo normal: solo se pinta la etiqueta, como el resto
   de las incidencias. */
.band--emerald,
.band--rest {
    background: var(--ios-success-soft-2);
    color: var(--ios-success-deep);
}

.band--slate {
    background: var(--ios-srf-soft);
    color: var(--ios-text-3);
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
    background: var(--ios-success-soft);
    color: var(--ios-success-text);
}

.pill--amber {
    background: var(--ios-warning-soft-2);
    color: var(--ios-warning-text);
}

.pill--rose {
    background: var(--ios-danger-soft-2);
    color: var(--ios-danger-text-3);
}

.pill--violet {
    background: var(--ios-violet-soft-2);
    color: var(--ios-violet-deepest);
}

.pill--sky {
    background: var(--ios-info-soft-2);
    color: var(--ios-info-text-2);
}

.pill--orange {
    background: var(--ios-warning-soft-4);
    color: var(--ios-warning-deep);
}

.pill--teal {
    background: var(--ios-success-soft-2);
    color: var(--ios-success-deep-2);
}

.pill--slate {
    background: var(--ios-srf-soft);
    color: var(--ios-text-muted);
}

.cell--actions {
    display: flex;
    justify-content: flex-end;
}

.cell--records {
    display: flex;
    justify-content: center;
}

.record-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 2px 8px;
    border: 1px solid var(--ios-hairline);
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.7rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: var(--ios-text-muted);
    cursor: pointer;
    transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.record-chip:hover {
    border-color: var(--ios-tint-line, var(--ios-hairline));
    background: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.record-chip:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
}

.record-chip--mapped {
    border-color: rgba(16, 185, 129, 0.32);
    background: rgba(16, 185, 129, 0.12);
    color: #047857;
}

.more {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border: 1px solid transparent;
    border-radius: 999px;
    background-color: var(--ios-srf-soft);
    color: var(--ios-text-muted);
    cursor: pointer;
    transition: background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
}

.more:hover {
    background-color: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.more:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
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
        flex-direction: column;
        align-items: stretch;
        gap: 0;
        padding: 14px 16px 14px 20px;
        border-radius: var(--ios-radius-card);
    }

    .hero__accent {
        top: 14px;
        bottom: 14px;
        left: 8px;
        width: 2px;
    }

    /* En móvil los días ya se muestran junto al rango de fechas del periodo */
    .hero__aside {
        display: none;
    }

    .pager__btn {
        width: 34px;
        height: 34px;
    }

    .hero__eyebrow {
        font-size: 0.62rem;
    }

    .hero__chip {
        padding: 1px 7px;
        font-size: 0.6rem;
    }

    .hero__title-row {
        gap: 10px;
        margin-top: 4px;
    }

    .hero__title {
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

    .toolbar__receipts {
        flex: 0 0 auto;
        padding: 7px 10px;
        font-size: 0.74rem;
    }

    .toolbar__actions {
        width: 100%;
        gap: 8px;
    }

    .toolbar__new {
        flex: 1 1 auto;
        min-width: 0;
        padding: 0.55rem 0.8rem;
        font-size: 0.78rem;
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
        border-radius: 1.25rem;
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

    .cell--records {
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
        color: var(--ios-text-muted);
    }

    .cell--info-times {
        font-weight: 600;
        color: var(--ios-text-2);
    }

    .cell--info-worked {
        padding: 1px 7px;
        border-radius: 999px;
        background: var(--ios-srf-soft);
        font-size: 0.66rem;
        font-weight: 600;
        color: var(--ios-text-3);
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
