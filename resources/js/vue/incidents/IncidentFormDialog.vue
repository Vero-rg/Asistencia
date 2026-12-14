<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import { CircleCheck, Loading, WarningFilled } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    incident: {
        type: Object,
        default: null,
    },
    users: {
        type: Array,
        default: () => [],
    },
    types: {
        type: Array,
        default: () => [],
    },
    presetType: {
        type: String,
        default: '',
    },
    defaultDate: {
        type: String,
        default: '',
    },
    defaultUserId: {
        type: [Number, String],
        default: null,
    },
    conflictLabel: {
        type: String,
        default: null,
    },
    checkUrl: {
        type: String,
        default: '',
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

/** El backend valida el mismo límite (IncidentRequest). */
const REASON_MAX_LENGTH = 120;

/** La falta nunca se guarda «a secas»: siempre es justificada o injustificada. */
const FALTA_TYPE = 'falta';

const FALTA_JUSTIFIED = 'justified';
const FALTA_UNJUSTIFIED = 'rejected';

/** Estado con el que abre el formulario cuando el tipo elegido es falta. */
const FALTA_DEFAULT_STATUS = FALTA_UNJUSTIFIED;

/** Falta capturada antes de este cambio, que puede seguir esperando revisión. */
const PENDING_STATUS = 'pending';

/** Estados de la falta, en el orden en que aparecen dentro de la lista de tipos. */
const faltaStatuses = [
    { value: FALTA_UNJUSTIFIED, label: 'Falta injustificada' },
    { value: FALTA_JUSTIFIED, label: 'Falta justificada' },
];

/** Valor del selector: la falta lleva su estado pegado («falta|rejected»). */
function choiceValue(type, status) {
    return type === FALTA_TYPE ? `${FALTA_TYPE}|${status}` : type;
}

const form = reactive({
    user_id: null,
    type: '',
    occurred_on: '',
    reason: '',
    status: '',
});

/** Lo que el servidor reporta del día elegido. */
const existingIncident = ref(null);
const existingAttendance = ref(null);
/** Incidencia existente que se abrió desde el aviso para cambiar solo su estado. */
const localEdit = ref(null);
const checking = ref(false);
let checkToken = 0;

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const activeIncident = computed(() => localEdit.value ?? props.incident);

const isEditing = computed(() => Boolean(activeIncident.value?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar incidencia' : 'Nueva incidencia'));

/** Hay otra incidencia (distinta de la que se edita) ocupando ese día. */
const hasConflict = computed(() => {
    const found = existingIncident.value;

    if (!found) {
        return false;
    }

    return found.id !== activeIncident.value?.id;
});

/**
 * Tipos del selector: la falta se abre en injustificada / justificada para
 * elegir el estado en la misma lista y no en un campo aparte.
 */
const typeChoices = computed(() => {
    const choices = [];

    props.types.forEach((type) => {
        if (type.value !== FALTA_TYPE) {
            choices.push({ value: type.value, label: type.label });

            return;
        }

        faltaStatuses.forEach((option) => {
            choices.push({ value: choiceValue(FALTA_TYPE, option.value), label: option.label });
        });

        // Solo aparece al editar una falta que sigue pendiente, para no cambiarla sin querer.
        if (form.status === PENDING_STATUS) {
            choices.push({ value: choiceValue(FALTA_TYPE, PENDING_STATUS), label: 'Falta pendiente' });
        }
    });

    return choices;
});

/** Lo que se ve en el selector: el tipo, con el estado de la falta pegado. */
const typeChoice = computed({
    get: () => choiceValue(form.type, form.status || FALTA_DEFAULT_STATUS),
    set: (value) => {
        const [type, status] = String(value ?? '').split('|');

        form.type = type ?? '';
        form.status = type === FALTA_TYPE ? status || FALTA_DEFAULT_STATUS : '';
    },
});

/** Búsqueda del empleado dentro del selector: nombre, número o puesto. */
const userQuery = ref('');

/** Texto comparable: sin acentos, sin mayúsculas y sin espacios de sobra. */
function normalizeSearch(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

const filteredUsers = computed(() => {
    const tokens = normalizeSearch(userQuery.value).split(/\s+/).filter(Boolean);

    if (!tokens.length) {
        return props.users;
    }

    return props.users.filter((user) => {
        const haystack = normalizeSearch(
            [user.name, user.employee_number, user.position, user.role_name].join(' '),
        );

        // Cada palabra escrita debe aparecer, en cualquier orden: «perez jose» encuentra a «José Pérez».
        return tokens.every((token) => haystack.includes(token));
    });
});

/** `filter-method` del selector: sin esto Element Plus solo compara la etiqueta exacta. */
function filterUsers(query) {
    userQuery.value = query ?? '';
}

/** Aviso de asistencia: la del renglón o la que se encontró al consultar el día. */
const attendanceHint = computed(() => {
    if (props.conflictLabel) {
        return props.conflictLabel;
    }

    const record = existingAttendance.value;

    if (!record) {
        return null;
    }

    return `Asistencia ${record.check_in ?? '—'} – ${record.check_out ?? 'sin salida'}`;
});

const rules = {
    user_id: [{ required: true, message: 'Selecciona al empleado', trigger: 'change' }],
    type: [{ required: true, message: 'Selecciona el tipo', trigger: 'change' }],
    occurred_on: [{ required: true, message: 'Selecciona la fecha', trigger: 'change' }],
};

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            hydrate();
        }
    },
);

watch(
    () => [form.user_id, form.occurred_on],
    () => {
        if (props.modelValue) {
            checkDay();
        }
    },
);

/** Fecha de hoy en formato Y-m-d, sin depender del periodo que se esté viendo. */
function isoToday() {
    const now = new Date();

    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

/**
 * Estado con el que abre el formulario: la falta conserva el que ya tenía y las
 * demás incidencias no manejan estado desde aquí.
 */
function statusFor(incident) {
    return incident?.type === FALTA_TYPE ? incident.status ?? '' : '';
}

/** Toda falta lleva estado: si el formulario quedó en falta sin estado, se asume injustificada. */
function normalizeStatus() {
    form.status = form.type === FALTA_TYPE ? form.status || FALTA_DEFAULT_STATUS : '';
}

function hydrate() {
    const source = props.incident;

    localEdit.value = null;
    existingIncident.value = null;
    existingAttendance.value = null;

    Object.assign(form, {
        user_id: source?.user_id ?? props.defaultUserId ?? null,
        type: source?.type ?? props.presetType ?? props.types[0]?.value ?? '',
        occurred_on: source?.occurred_on || props.defaultDate || isoToday(),
        // El detalle se muestra en el renglón del día, por eso se guarda corto.
        reason: (source?.reason ?? '').slice(0, REASON_MAX_LENGTH),
        status: statusFor(source),
    });

    normalizeStatus();
    userQuery.value = '';
    serverErrors.value = {};
    formRef.value?.clearValidate();
    checkDay();
}

/**
 * Consulta si el empleado ya tiene algo registrado ese día, para avisar antes
 * de reemplazar una incidencia (por ejemplo, un día de descanso).
 */
async function checkDay() {
    existingIncident.value = null;
    existingAttendance.value = null;

    if (!props.checkUrl || !form.user_id || !form.occurred_on) {
        return;
    }

    const token = ++checkToken;
    const query = new URLSearchParams({
        user_id: String(form.user_id),
        date: form.occurred_on,
    });

    checking.value = true;

    try {
        const response = await fetch(`${props.checkUrl}?${query.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok || token !== checkToken) {
            return;
        }

        const data = await response.json();

        existingIncident.value = data.incident ?? null;
        existingAttendance.value = data.attendance ?? null;
    } catch (error) {
        // Es solo un aviso: si la consulta falla, el formulario sigue funcionando.
    } finally {
        if (token === checkToken) {
            checking.value = false;
        }
    }
}

/**
 * Pasa el formulario a editar la incidencia que ya estaba ese día.
 */
function useExisting() {
    const incident = existingIncident.value;

    if (!incident) {
        return;
    }

    localEdit.value = incident;

    Object.assign(form, {
        user_id: incident.user_id,
        type: incident.type,
        occurred_on: incident.occurred_on,
        reason: (incident.reason ?? '').slice(0, REASON_MAX_LENGTH),
        status: statusFor(incident),
    });

    normalizeStatus();
    serverErrors.value = {};
    formRef.value?.clearValidate();
}

/**
 * Antes de reemplazar la incidencia que ya estaba, se pide confirmación.
 */
async function confirmReplacement() {
    const incident = existingIncident.value;

    if (!incident) {
        return true;
    }

    return ElMessageBox.confirm(
        `${incident.user_name} ya tiene «${incident.type_label}» (${incident.status_label}) el ${incident.date_label}. ` +
            'Si continúas, esa incidencia se reemplaza por la que estás capturando.',
        'Ese día ya tiene una incidencia',
        {
            confirmButtonText: 'Sí, reemplazar',
            cancelButtonText: 'Cancelar',
            type: 'warning',
            distinguishCancelAndClose: true,
        },
    )
        .then(() => true)
        .catch(() => false);
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    if (hasConflict.value && !(await confirmReplacement())) {
        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    const target = activeIncident.value;
    const editing = Boolean(target?.id);

    const payload = {
        user_id: form.user_id,
        type: form.type,
        occurred_on: form.occurred_on,
        reason: form.reason?.trim() || null,
        ...(form.status ? { status: form.status } : {}),
    };

    try {
        const response = await sendJson(
            editing ? target.update_url : props.storeUrl,
            editing ? 'PUT' : 'POST',
            payload,
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar la incidencia.'));
            }

            return;
        }

        emit('saved', response.data);
        visible.value = false;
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
        class="ios-dialog"
        width="min(620px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <template #header>
            <div class="ios-dialog-head">
                <span class="ios-dialog-head__icon">
                    <el-icon :size="17"><WarningFilled /></el-icon>
                </span>
                <div class="ios-dialog-head__text">
                    <p class="ios-dialog-head__eyebrow">Incidencia</p>
                    <h2 class="ios-dialog-head__title">{{ dialogTitle }}</h2>
                    <p class="ios-dialog-head__hint">
                        Un día guarda asistencia o incidencia: al registrar una se quita la otra.
                    </p>
                </div>
            </div>
        </template>

        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="incident-form"
            @submit.prevent="submit"
        >
            <p v-if="attendanceHint" class="ios-note ios-note--warning">
                <el-icon :size="14"><WarningFilled /></el-icon>
                <span>
                    Ese día tiene un registro de asistencia ({{ attendanceHint }}). Al guardar la incidencia se
                    quitará el registro de asistencia.
                </span>
            </p>

            <p v-if="hasConflict" class="ios-note ios-note--warning">
                <el-icon :size="14"><WarningFilled /></el-icon>
                <span>
                    {{ existingIncident.user_name }} ya tiene «{{ existingIncident.type_label }}»
                    ({{ existingIncident.status_label.toLowerCase() }}) el {{ existingIncident.date_label }}. Si
                    guardas, se reemplaza.
                    <button type="button" class="note-action" @click="useExisting">
                        Cambiar el estado de esa incidencia
                    </button>
                </span>
            </p>

            <el-form-item label="Empleado" prop="user_id" :error="serverErrors.user_id">
                <el-select
                    v-model="form.user_id"
                    filterable
                    :filter-method="filterUsers"
                    placeholder="Busca por nombre o número de empleado"
                    no-data-text="Sin empleados que coincidan"
                    class="field-full"
                >
                    <el-option
                        v-for="user in filteredUsers"
                        :key="user.id"
                        :label="user.name"
                        :value="user.id"
                    >
                        <div class="user-option">
                            <el-avatar :size="24" :src="user.photo_url">{{ user.initials }}</el-avatar>
                            <span class="user-option__name">{{ user.name }}</span>
                            <span class="user-option__meta">#{{ user.employee_number ?? '—' }}</span>
                        </div>
                    </el-option>
                </el-select>
            </el-form-item>

            <div class="form-grid">
                <el-form-item
                    label="Tipo de incidencia"
                    prop="type"
                    :error="serverErrors.type || serverErrors.status"
                >
                    <el-select v-model="typeChoice" class="field-full">
                        <el-option
                            v-for="choice in typeChoices"
                            :key="choice.value"
                            :label="choice.label"
                            :value="choice.value"
                        />
                    </el-select>
                </el-form-item>

                <el-form-item label="Fecha" prop="occurred_on" :error="serverErrors.occurred_on">
                    <el-date-picker
                        v-model="form.occurred_on"
                        type="date"
                        format="DD/MM/YYYY"
                        value-format="YYYY-MM-DD"
                        placeholder="Selecciona la fecha"
                        class="field-full"
                        :clearable="false"
                    />
                </el-form-item>
            </div>

            <el-form-item label="Detalle u observaciones" prop="reason" :error="serverErrors.reason">
                <el-input
                    v-model="form.reason"
                    type="textarea"
                    :rows="3"
                    :maxlength="REASON_MAX_LENGTH"
                    show-word-limit
                    placeholder="Ej. No se presentó por consulta médica."
                />

                <p class="field-hint">
                    Se muestra en el renglón del día: entre más corto, mejor se lee.
                </p>
            </el-form-item>
        </el-form>

        <template #footer>
            <div class="ios-dialog__actions">
                <button type="button" class="ios-button ios-button--secondary" @click="visible = false">
                    Cancelar
                </button>

                <button
                    type="button"
                    class="ios-button ios-button--primary"
                    :disabled="submitting || checking"
                    @click="submit"
                >
                    <el-icon v-if="submitting" :size="15" class="is-spinning"><Loading /></el-icon>
                    <el-icon v-else :size="15"><CircleCheck /></el-icon>
                    <span>
                        {{ submitting ? 'Guardando…' : isEditing ? 'Guardar cambios' : 'Registrar incidencia' }}
                    </span>
                </button>
            </div>
        </template>
    </el-dialog>
</template>

<style scoped>
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 18px;
}

/* Mismo aire que en el diálogo de asistencia entre el aviso y los campos */
.incident-form > p.ios-note {
    margin: 0 0 1.25rem;
}

.field-full {
    width: 100%;
}

.field-hint {
    margin: 4px 0 0;
    font-size: 0.72rem;
    line-height: 1.4;
    color: var(--ios-text-faint);
}

.note-action {
    margin-left: 4px;
    padding: 0;
    border: 0;
    background: none;
    font: inherit;
    font-weight: 650;
    color: var(--ios-tint-strong);
    text-decoration: underline;
    cursor: pointer;
}

.note-action:hover {
    color: var(--ios-text-deep);
}

.user-option {
    display: flex;
    align-items: center;
    gap: 8px;
}

.user-option__name {
    font-weight: 500;
    color: var(--ios-text-deep);
}

.user-option__meta {
    margin-left: auto;
    font-size: 0.72rem;
    color: var(--ios-text-faint);
}

.is-spinning {
    animation: dialog-spin 0.9s linear infinite;
}

@keyframes dialog-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 640px) {
    .form-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
