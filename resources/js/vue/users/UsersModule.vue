<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    CaretBottom,
    CaretTop,
    CircleCheck,
    Clock,
    CopyDocument,
    Delete,
    EditPen,
    Key,
    MoreFilled,
    Plus,
    Search,
    Sort,
    UserFilled,
    View,
} from '@element-plus/icons-vue';

import UserFormDialog from './UserFormDialog.vue';
import { errorMessage, sendDelete } from './api';

const props = defineProps({
    users: {
        type: Array,
        default: () => [],
    },
    roles: {
        type: Array,
        default: () => [],
    },
    schedules: {
        type: Array,
        default: () => [],
    },
    storeUrl: {
        type: String,
        required: true,
    },
    editUserId: {
        type: Number,
        default: null,
    },
});

const rows = ref([...props.users]);
const search = ref('');
const statusFilter = ref('');
const roleFilter = ref('');
const page = ref(1);
const pageSize = ref(10);
const listRef = ref(null);
const sortKey = ref('name');
const sortDirection = ref('asc');
const formVisible = ref(false);
const editingUser = ref(null);
const deletingId = ref(null);
const passwordVisible = ref(false);
const generatedPassword = ref('');
const generatedFor = ref('');

const hasRoleFilter = computed(
    () => roleFilter.value !== '' && roleFilter.value !== null && roleFilter.value !== undefined,
);

const filteredUsers = computed(() => {
    const term = search.value.trim().toLowerCase();

    return rows.value.filter((user) => {
        if (statusFilter.value && user.status !== statusFilter.value) {
            return false;
        }

        if (hasRoleFilter.value && user.role_id !== roleFilter.value) {
            return false;
        }

        if (!term) {
            return true;
        }

        return [user.name, user.employee_number, user.email, user.position, user.role_name, user.schedule_name]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term));
    });
});

const sortColumns = [
    { key: 'name', label: 'Empleado', align: 'start' },
    { key: 'schedule', label: 'Horario', align: 'start' },
    { key: 'role', label: 'Rol', align: 'start' },
    { key: 'status', label: 'Estatus', align: 'start' },
];

const sortOptions = [
    { value: 'name', label: 'Nombre' },
    { value: 'schedule', label: 'Horario' },
    { value: 'role', label: 'Rol' },
    { value: 'status', label: 'Estatus' },
];

/**
 * Comparable value for each sortable column. Empty values always sort last.
 */
function sortValue(user, key) {
    switch (key) {
        case 'schedule':
            return user.schedule_name ?? '';
        case 'role':
            return user.role_name ?? '';
        case 'status':
            return user.status_label ?? '';
        default:
            return user.name ?? '';
    }
}

const sortedUsers = computed(() => {
    const direction = sortDirection.value === 'asc' ? 1 : -1;

    return [...filteredUsers.value].sort((first, second) => {
        const a = sortValue(first, sortKey.value);
        const b = sortValue(second, sortKey.value);

        if (a === '' && b === '') {
            return 0;
        }

        if (a === '') {
            return 1;
        }

        if (b === '') {
            return -1;
        }

        return a.localeCompare(b, 'es', { sensitivity: 'base', numeric: true }) * direction;
    });
});

function toggleSort(key) {
    if (sortKey.value === key) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';

        return;
    }

    sortKey.value = key;
    sortDirection.value = 'asc';
}

function ariaSort(key) {
    if (sortKey.value !== key) {
        return 'none';
    }

    return sortDirection.value === 'asc' ? 'ascending' : 'descending';
}

const paginatedUsers = computed(() => {
    const start = (page.value - 1) * pageSize.value;

    return sortedUsers.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    filteredUsers.value.length === 0 ? 0 : (page.value - 1) * pageSize.value + 1,
);

const rangeEnd = computed(() => Math.min(page.value * pageSize.value, filteredUsers.value.length));

const footerLabel = computed(() => {
    const total = filteredUsers.value.length;
    const noun = total === 1 ? 'usuario' : 'usuarios';

    if (total === 0) {
        return 'Sin usuarios para mostrar.';
    }

    const range = `${rangeStart.value}–${rangeEnd.value} de ${total} ${noun}`;

    return total === rows.value.length ? `Mostrando ${range}.` : `Mostrando ${range} (filtrados de ${rows.value.length}).`;
});

watch([search, statusFilter, roleFilter], () => {
    page.value = 1;
});

watch([sortKey, sortDirection], () => {
    page.value = 1;
});

watch(pageSize, () => {
    page.value = 1;
});

watch(page, (current, previous) => {
    if (current === previous) {
        return;
    }

    listRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
});

watch(
    () => filteredUsers.value.length,
    (total) => {
        const lastPage = Math.max(1, Math.ceil(total / pageSize.value));

        if (page.value > lastPage) {
            page.value = lastPage;
        }
    },
);

const stats = computed(() => [
    {
        key: 'total',
        label: 'Usuarios registrados',
        value: rows.value.length,
        icon: UserFilled,
        tone: 'indigo',
    },
    {
        key: 'active',
        label: 'Activos',
        value: rows.value.filter((user) => user.status === 'active').length,
        icon: CircleCheck,
        tone: 'emerald',
    },
    {
        key: 'access',
        label: 'Con acceso al sistema',
        value: rows.value.filter((user) => user.has_system_access).length,
        icon: Key,
        tone: 'amber',
    },
    {
        key: 'schedule',
        label: 'Sin horario asignado',
        value: rows.value.filter((user) => !user.schedule_id).length,
        icon: Clock,
        tone: 'violet',
    },
]);

const hasFilters = computed(() => Boolean(search.value || statusFilter.value || hasRoleFilter.value));

function openCreate() {
    editingUser.value = null;
    formVisible.value = true;
}

function openEdit(user) {
    editingUser.value = user;
    formVisible.value = true;
}

/**
 * Open the read-only sheet for a user (row click or the "Ver ficha" action).
 */
function openDetail(user) {
    window.location.href = user.show_url;
}

function handleRowAction(command, user) {
    if (command === 'view') {
        openDetail(user);
        return;
    }

    if (command === 'edit') {
        openEdit(user);
        return;
    }

    if (command === 'delete') {
        confirmDelete(user);
    }
}

/**
 * Open the edit dialog when the page is loaded from "?editar=ID".
 */
onMounted(() => {
    if (!props.editUserId) {
        return;
    }

    const user = rows.value.find((row) => row.id === props.editUserId);

    if (user) {
        openEdit(user);
    }
});

function handleSaved(payload) {
    const saved = payload?.user;

    if (saved) {
        const index = rows.value.findIndex((row) => row.id === saved.id);

        if (index === -1) {
            rows.value = [saved, ...rows.value];
        } else {
            rows.value.splice(index, 1, saved);
        }
    }

    formVisible.value = false;
    ElMessage.success(payload?.message ?? 'Cambios guardados.');

    if (payload?.generated_password) {
        generatedPassword.value = payload.generated_password;
        generatedFor.value = `${saved?.name ?? ''} · ${saved?.email ?? ''}`;
        passwordVisible.value = true;
    }
}

async function confirmDelete(user) {
    try {
        await ElMessageBox.confirm(
            `Se eliminará la cuenta de ${user.name} (#${user.employee_number ?? '—'}). Esta acción no se puede deshacer.`,
            'Eliminar usuario',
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

    deletingId.value = user.id;

    try {
        const response = await sendDelete(user.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el usuario.'));
            return;
        }

        rows.value = rows.value.filter((row) => row.id !== user.id);
        ElMessage.success(response.data?.message ?? 'Usuario eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingId.value = null;
    }
}

async function copyPassword() {
    try {
        await navigator.clipboard.writeText(generatedPassword.value);
        ElMessage.success('Contraseña copiada al portapapeles.');
    } catch (error) {
        ElMessage.warning('Copia la contraseña manualmente.');
    }
}
</script>

<template>
    <div class="users-module">
        <div class="stats-grid">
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

        <section class="panel">
            <div class="toolbar">
                <el-input
                    v-model="search"
                    class="toolbar__search"
                    placeholder="Buscar por nombre, número, correo, puesto o rol"
                    clearable
                    :prefix-icon="Search"
                />

                <el-select v-model="statusFilter" class="toolbar__filter" placeholder="Todos los estatus" clearable>
                    <el-option label="Activos" value="active" />
                    <el-option label="Inactivos" value="inactive" />
                </el-select>

                <el-select v-model="roleFilter" class="toolbar__filter" placeholder="Todos los roles" clearable>
                    <el-option
                        v-for="role in roles"
                        :key="role.value"
                        :label="role.label"
                        :value="role.value"
                    />
                </el-select>

                <div class="toolbar__actions">
                    <el-button type="primary" :icon="Plus" @click="openCreate">Nuevo usuario</el-button>
                </div>
            </div>

            <div class="sort-bar">
                <el-select v-model="sortKey" class="sort-bar__select" aria-label="Ordenar por">
                    <el-option
                        v-for="option in sortOptions"
                        :key="option.value"
                        :label="option.label"
                        :value="option.value"
                    />
                </el-select>

                <el-button
                    class="sort-bar__direction"
                    :icon="sortDirection === 'asc' ? CaretTop : CaretBottom"
                    @click="sortDirection = sortDirection === 'asc' ? 'desc' : 'asc'"
                >
                    {{ sortDirection === 'asc' ? 'Ascendente' : 'Descendente' }}
                </el-button>
            </div>

            <div class="employee-header" role="row">
                <div
                    v-for="column in sortColumns"
                    :key="column.key"
                    role="columnheader"
                    :aria-sort="ariaSort(column.key)"
                    class="employee-header__cell"
                >
                    <button
                        type="button"
                        class="sort-button"
                        :class="{ 'is-sorted': sortKey === column.key }"
                        @click="toggleSort(column.key)"
                    >
                        {{ column.label }}
                        <el-icon :size="12" class="sort-button__icon">
                            <CaretTop v-if="sortKey === column.key && sortDirection === 'asc'" />
                            <CaretBottom v-else-if="sortKey === column.key" />
                            <Sort v-else />
                        </el-icon>
                    </button>
                </div>

                <div class="employee-header__cell" aria-hidden="true"></div>
            </div>

            <div v-if="filteredUsers.length" ref="listRef" class="employee-list">
                <article
                    v-for="user in paginatedUsers"
                    :key="user.id"
                    class="employee-row"
                    :class="{ 'employee-row--inactive': user.status !== 'active' }"
                    role="link"
                    tabindex="0"
                    :aria-label="`Ver ficha de ${user.name}`"
                    @click="openDetail(user)"
                    @keydown.enter.prevent="openDetail(user)"
                    @keydown.space.prevent="openDetail(user)"
                >
                    <div class="employee-row__identity">
                        <el-avatar :size="48" :src="user.photo_url" class="employee-avatar">
                            {{ user.initials }}
                        </el-avatar>

                        <div class="employee-row__info">
                            <p class="employee-row__name">
                                {{ user.name }}
                                <span v-if="user.is_self" class="mini-badge mini-badge--self">Tú</span>
                                <span v-if="!user.has_system_access" class="mini-badge">Sin acceso</span>
                            </p>
                            <p class="employee-row__meta">
                                #{{ user.employee_number ?? '—' }}
                                <span class="employee-row__dot">·</span>
                                {{ user.position ?? 'Sin puesto' }}
                            </p>
                        </div>
                    </div>

                    <div class="employee-row__block">
                        <span class="block-label">Horario</span>
                        <template v-if="user.schedule_name">
                            <p class="cell-strong">{{ user.schedule_name }}</p>
                            <p class="cell-muted">{{ user.schedule_summary ?? user.schedule_time }}</p>
                        </template>
                        <p v-else class="cell-muted">Sin horario</p>
                    </div>

                    <div class="employee-row__block">
                        <span class="block-label">Acceso</span>
                        <template v-if="user.has_system_access">
                            <el-tag type="primary" effect="plain" size="small" round>
                                {{ user.role_name ?? 'Sin rol' }}
                            </el-tag>
                            <p class="cell-muted cell-email">{{ user.email }}</p>
                        </template>
                        <p v-else class="cell-muted">Sin acceso</p>
                    </div>

                    <div class="employee-row__status">
                        <span class="block-label">Estatus</span>
                        <el-tag :type="user.status === 'active' ? 'success' : 'info'" effect="light" round>
                            {{ user.status_label }}
                        </el-tag>
                        <p v-if="user.last_login_label" class="cell-muted cell-login">
                            {{ user.last_login_label }}
                        </p>
                    </div>

                    <div class="employee-row__actions" @click.stop @keydown.stop>
                        <el-dropdown
                            trigger="click"
                            placement="bottom-end"
                            :teleported="true"
                            @command="(command) => handleRowAction(command, user)"
                        >
                            <button
                                type="button"
                                class="row-menu-trigger"
                                :aria-label="`Acciones para ${user.name}`"
                                :disabled="deletingId === user.id"
                            >
                                <el-icon :size="18"><MoreFilled /></el-icon>
                            </button>

                            <template #dropdown>
                                <el-dropdown-menu>
                                    <el-dropdown-item command="view" :icon="View">
                                        Ver ficha
                                    </el-dropdown-item>
                                    <el-dropdown-item command="edit" :icon="EditPen">
                                        Editar
                                    </el-dropdown-item>
                                    <el-dropdown-item
                                        command="delete"
                                        :icon="Delete"
                                        divided
                                        :disabled="user.is_self"
                                    >
                                        {{ user.is_self ? 'No puedes eliminarte' : 'Eliminar' }}
                                    </el-dropdown-item>
                                </el-dropdown-menu>
                            </template>
                        </el-dropdown>
                    </div>
                </article>
            </div>

            <div v-else class="empty-panel">
                <el-empty
                    :image-size="90"
                    :description="
                        hasFilters
                            ? 'No encontramos usuarios con esos filtros.'
                            : 'Todavía no hay usuarios registrados. Crea el primero con «Nuevo usuario».'
                    "
                />
            </div>

            <div class="table-footer">
                <p class="table-footer__count">{{ footerLabel }}</p>

                <el-pagination
                    v-if="filteredUsers.length"
                    v-model:current-page="page"
                    v-model:page-size="pageSize"
                    :page-sizes="[5, 10, 25, 50]"
                    :total="filteredUsers.length"
                    layout="sizes, prev, pager, next"
                    background
                />
            </div>
        </section>

        <UserFormDialog
            v-model="formVisible"
            :user="editingUser"
            :roles="roles"
            :schedules="schedules"
            :store-url="storeUrl"
            @saved="handleSaved"
        />

        <el-dialog
            v-model="passwordVisible"
            title="Contraseña temporal generada"
            width="min(460px, 92vw)"
            align-center
        >
            <el-alert
                type="warning"
                :closable="false"
                show-icon
                title="Guárdala ahora"
                description="Por seguridad, esta contraseña solo se muestra una vez. Compártela con el usuario y pídele que la cambie al iniciar sesión."
            />

            <div class="password-box">
                <p class="password-box__user">{{ generatedFor }}</p>
                <el-input :model-value="generatedPassword" readonly>
                    <template #append>
                        <el-button :icon="CopyDocument" @click="copyPassword">Copiar</el-button>
                    </template>
                </el-input>
            </div>

            <template #footer>
                <el-button type="primary" @click="passwordVisible = false">Entendido</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<style scoped>
.users-module {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

/* Métricas */
.stats-grid {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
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

.stat-card__value {
    margin: 0;
    font-size: 1.45rem;
    font-weight: 650;
    line-height: 1.2;
    color: #0f172a;
}

.stat-card__label {
    margin: 0;
    font-size: 0.76rem;
    color: #64748b;
}

/* Panel y filtros */
.panel {
    display: flex;
    flex-direction: column;
    gap: 14px;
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
    width: 175px;
}

.toolbar__actions {
    display: flex;
    gap: 8px;
    margin-left: auto;
}

/* Ordenamiento */
.sort-bar {
    display: none;
    gap: 8px;
}

.sort-bar__select {
    flex: 1;
    min-width: 0;
}

.employee-header {
    display: grid;
    grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr) minmax(0, 1.15fr) 128px auto;
    align-items: center;
    gap: 16px;
    padding: 0 14px;
}

.employee-header__cell {
    min-width: 0;
}

.sort-button {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 0;
    border: 0;
    background: transparent;
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #94a3b8;
    cursor: pointer;
    transition: color 0.15s ease;
}

.sort-button:hover {
    color: #4338ca;
}

.sort-button:focus-visible {
    outline: none;
    border-radius: 4px;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
}

.sort-button.is-sorted {
    color: #4338ca;
}

.sort-button__icon {
    color: #cbd5e1;
}

.sort-button.is-sorted .sort-button__icon {
    color: #6366f1;
}

/* Lista de empleados */
.employee-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.employee-row {
    display: grid;
    grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr) minmax(0, 1.15fr) 128px auto;
    align-items: center;
    gap: 16px;
    padding: 12px 14px;
    border: 1px solid #eef2f7;
    border-radius: 14px;
    background: #fcfdff;
    cursor: pointer;
    transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}

.employee-row:focus-visible {
    outline: none;
    border-color: #a5b4fc;
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.14);
}

.employee-row:hover {
    transform: translateY(-1px);
    border-color: #dbe1ec;
    background: #fff;
    box-shadow: 0 18px 34px -34px rgba(15, 23, 42, 0.55);
}

.employee-row--inactive {
    background: #fbfcfe;
}

.employee-row__identity {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.employee-avatar {
    flex-shrink: 0;
    background: #e0e7ff;
    font-weight: 600;
    color: #4338ca;
    box-shadow: 0 0 0 3px #fff, 0 0 0 4px #eef2f7;
}

.employee-row__info {
    min-width: 0;
}

.employee-row__name {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin: 0;
    font-size: 0.9rem;
    font-weight: 650;
    color: #0f172a;
}

.employee-row__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
    margin: 3px 0 0;
    font-size: 0.74rem;
    color: #94a3b8;
}

.employee-row__dot {
    color: #cbd5e1;
}

.mini-badge {
    padding: 1px 7px;
    border-radius: 999px;
    background: #f1f5f9;
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    color: #64748b;
}

.mini-badge--self {
    background: #eef2ff;
    color: #4338ca;
}

.employee-row__block {
    min-width: 0;
}

.block-label {
    display: none;
}

.cell-strong {
    margin: 0;
    font-size: 0.82rem;
    font-weight: 500;
    color: #1e293b;
}

.cell-muted {
    margin: 2px 0 0;
    font-size: 0.73rem;
    color: #94a3b8;
    overflow: hidden;
    text-overflow: ellipsis;
}

.cell-email {
    max-width: 190px;
    white-space: nowrap;
}

.cell-login {
    white-space: nowrap;
}

.employee-row__status {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 3px;
}

.employee-row__actions {
    display: flex;
    gap: 2px;
    justify-content: flex-end;
}

.row-menu-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border: 1px solid transparent;
    border-radius: 10px;
    background: transparent;
    color: #64748b;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.row-menu-trigger:hover {
    border-color: #e2e8f0;
    background: #fff;
    color: #4338ca;
}

.row-menu-trigger:focus-visible {
    outline: none;
    border-color: #a5b4fc;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.16);
}

.empty-panel {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 20px 16px 12px;
}

.table-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-top: 4px;
}

.table-footer__count {
    margin: 0;
    font-size: 0.76rem;
    color: #94a3b8;
}

.password-box {
    margin-top: 16px;
}

.password-box__user {
    margin: 0 0 8px;
    font-size: 0.82rem;
    font-weight: 500;
    color: #475569;
}

@media (max-width: 1100px) {
    .employee-header {
        display: none;
    }

    .sort-bar {
        display: flex;
    }

    .employee-row {
        grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr) auto;
    }

    .employee-row__status {
        grid-column: 1 / -1;
        flex-direction: row;
        align-items: center;
        gap: 10px;
        padding-top: 8px;
        border-top: 1px dashed #eef2f7;
    }
}

@media (max-width: 820px) {
    .employee-row {
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 12px;
    }

    .employee-row__identity,
    .employee-row__status {
        grid-column: 1 / -1;
    }

    .employee-row__block {
        grid-column: 1 / 2;
    }

    .employee-row__actions {
        grid-column: 2 / 3;
        grid-row: 2 / 3;
        align-self: start;
    }

    .block-label {
        display: block;
        margin-bottom: 2px;
        font-size: 0.64rem;
        font-weight: 700;
        letter-spacing: 0.07em;
        text-transform: uppercase;
        color: #a8b3c4;
    }

    .employee-row__status {
        flex-direction: row;
        align-items: center;
        flex-wrap: wrap;
    }

    .employee-row__status .block-label {
        margin-bottom: 0;
    }
}

@media (max-width: 640px) {
    .toolbar__search,
    .toolbar__filter {
        width: 100%;
    }

    .sort-bar {
        flex-wrap: wrap;
    }

    .sort-bar__select,
    .sort-bar__direction {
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

    .table-footer {
        justify-content: center;
    }

    .table-footer__count {
        text-align: center;
    }

    .table-footer :deep(.el-pagination) {
        flex-wrap: wrap;
        justify-content: center;
        row-gap: 6px;
    }

    .panel {
        padding: 16px;
    }

    .employee-row {
        grid-template-columns: minmax(0, 1fr);
    }

    .employee-row__actions {
        grid-column: 1 / -1;
        grid-row: auto;
        justify-content: flex-start;
        padding-top: 6px;
        border-top: 1px dashed #eef2f7;
    }

    .cell-email {
        max-width: 100%;
    }
}
</style>
