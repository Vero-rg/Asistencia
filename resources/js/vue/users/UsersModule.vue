<script setup>
import { computed, ref, watch } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowUp,
    CaretBottom,
    CaretTop,
    CircleCheck,
    Clock,
    Delete,
    EditPen,
    Filter,
    Key,
    MoreFilled,
    Plus,
    Search,
    Sort,
    UserFilled,
    View,
} from '@element-plus/icons-vue';

import { errorMessage, sendDelete } from './api';

const props = defineProps({
    users: {
        type: Array,
        default: () => [],
    },
    createUrl: {
        type: String,
        default: '',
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
const deletingId = ref(null);

const roleOptions = computed(() => {
    const map = new Map();

    rows.value.forEach((user) => {
        if (user.role_id && user.role_name) {
            map.set(user.role_id, user.role_name);
        }
    });

    return [...map.entries()].map(([value, label]) => ({ value, label }));
});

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
        shortLabel: 'Usuarios',
        value: rows.value.length,
        icon: UserFilled,
        tone: 'indigo',
    },
    {
        key: 'active',
        label: 'Activos',
        shortLabel: 'Activos',
        value: rows.value.filter((user) => user.status === 'active').length,
        icon: CircleCheck,
        tone: 'emerald',
    },
    {
        key: 'access',
        label: 'Con acceso al sistema',
        shortLabel: 'Con acceso',
        value: rows.value.filter((user) => user.has_system_access).length,
        icon: Key,
        tone: 'amber',
    },
    {
        key: 'schedule',
        label: 'Sin horario asignado',
        shortLabel: 'Sin horario',
        value: rows.value.filter((user) => !user.schedule_id).length,
        icon: Clock,
        tone: 'violet',
    },
]);

const statsOpen = ref(false);
const filtersOpen = ref(false);

const activeFiltersCount = computed(() => (statusFilter.value ? 1 : 0) + (roleFilter.value ? 1 : 0));

const hasFilters = computed(() => Boolean(search.value || statusFilter.value || hasRoleFilter.value));

/**
 * The creation flow lives on its own page instead of a dialog.
 */
function openCreate() {
    if (props.createUrl) {
        window.location.assign(props.createUrl);
    }
}

/**
 * Editing also has a dedicated page so it matches the creation form.
 */
function openEdit(user) {
    window.location.assign(user.edit_url);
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
</script>

<template>
    <div class="users-module">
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

        <section class="panel">
            <div class="toolbar">
                <el-input
                    v-model="search"
                    class="toolbar__search"
                    placeholder="Buscar por nombre, número, correo, puesto o rol"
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

                <div class="toolbar__filters" :class="{ 'is-open': filtersOpen }">
                    <el-select
                        v-model="statusFilter"
                        class="toolbar__filter"
                        placeholder="Todos los estatus"
                        clearable
                    >
                        <el-option label="Activos" value="active" />
                        <el-option label="Inactivos" value="inactive" />
                    </el-select>

                    <el-select v-model="roleFilter" class="toolbar__filter" placeholder="Todos los roles" clearable>
                        <el-option
                            v-for="role in roleOptions"
                            :key="role.value"
                            :label="role.label"
                            :value="role.value"
                        />
                    </el-select>
                </div>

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
                    :aria-label="sortDirection === 'asc' ? 'Orden ascendente' : 'Orden descendente'"
                    @click="sortDirection = sortDirection === 'asc' ? 'desc' : 'asc'"
                >
                    <span class="sort-bar__direction-label">
                        {{ sortDirection === 'asc' ? 'Ascendente' : 'Descendente' }}
                    </span>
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
    </div>
</template>

<style scoped>
.users-module {
    display: flex;
    flex-direction: column;
    gap: 16px;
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
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 18px;
    border: 1px solid var(--ios-card-line);
    border-radius: 1.25rem;
    background: var(--ios-glass);
    box-shadow: 0 24px 46px -38px rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(16px);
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

.stat-card--emerald .stat-card__icon {
    background: var(--ios-success-soft);
    color: var(--ios-success-text-2);
}

.stat-card--amber .stat-card__icon {
    background: var(--ios-warning-soft);
    color: var(--ios-warning-text-3);
}

.stat-card--violet .stat-card__icon {
    background: var(--ios-violet-soft);
    color: var(--ios-violet);
}

.stat-card__value {
    margin: 0;
    font-size: 1.45rem;
    font-weight: 650;
    line-height: 1.2;
    color: var(--ios-text);
}

.stat-card__label {
    margin: 0;
    font-size: 0.76rem;
    color: var(--ios-text-muted);
}

/* Panel y filtros */
.panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 18px;
    border: 1px solid var(--ios-card-line);
    border-radius: 1.5rem;
    background: var(--ios-glass);
    box-shadow: 0 26px 54px -40px rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(16px);
}

.toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

/* Campos de Element Plus con acabado iOS */
.toolbar :deep(.el-input__wrapper),
.toolbar :deep(.el-select__wrapper) {
    min-height: 2.6rem;
    border-radius: 0.9rem;
    background-color: var(--ios-srf-muted);
    box-shadow: 0 0 0 1px var(--ios-line) inset;
    transition: background-color 0.18s ease, box-shadow 0.18s ease;
}

.toolbar :deep(.el-input__wrapper:hover),
.toolbar :deep(.el-select__wrapper:hover) {
    background-color: var(--ios-srf-soft);
}

.toolbar :deep(.el-input__wrapper.is-focus),
.toolbar :deep(.el-select__wrapper.is-focused) {
    background-color: var(--ios-srf-solid);
    box-shadow: 0 0 0 1px var(--ios-tint-bright) inset, 0 0 0 4px rgba(99, 102, 241, 0.14);
}

.toolbar :deep(.el-input__inner),
.toolbar :deep(.el-select__selected-item) {
    font-size: 0.86rem;
    color: var(--ios-text);
}

.toolbar__search {
    width: min(340px, 100%);
}

.toolbar__filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.filters-toggle {
    display: none;
    align-items: center;
    gap: 5px;
    padding: 6px 11px;
    border: 1px solid var(--ios-line);
    border-radius: 0.8rem;
    background: var(--ios-srf-muted);
    font: inherit;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ios-text-3);
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.filters-toggle:hover {
    background: var(--ios-srf-soft);
    color: var(--ios-text-2);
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

.toolbar__filter {
    width: 175px;
}

.toolbar__actions {
    display: flex;
    gap: 8px;
    margin-left: auto;
}

/* Botón primario igual al de "Crear usuario" */
.toolbar__actions :deep(.el-button--primary) {
    min-height: 2.6rem;
    padding: 0 1.15rem;
    border: 0;
    border-radius: 0.9rem;
    background-image: linear-gradient(180deg, var(--ios-accent-from), var(--ios-accent-to));
    box-shadow: 0 16px 28px -18px rgba(79, 70, 229, 0.75);
    font-weight: 600;
    letter-spacing: 0.01em;
    transition: box-shadow 0.18s ease, transform 0.18s ease;
}

.toolbar__actions :deep(.el-button--primary:hover) {
    background-image: linear-gradient(180deg, var(--ios-accent-to), var(--ios-accent-deep));
    box-shadow: 0 18px 30px -18px rgba(67, 56, 202, 0.8);
}

.toolbar__actions :deep(.el-button--primary:active) {
    transform: scale(0.985);
}

.toolbar__actions :deep(.el-button--primary .el-icon) {
    font-size: 15px;
}

/* Ordenamiento */
.sort-bar {
    display: none;
    gap: 8px;
}

.sort-bar :deep(.el-select__wrapper) {
    min-height: 2.2rem;
    border-radius: 0.8rem;
    background-color: var(--ios-srf-muted);
    box-shadow: 0 0 0 1px var(--ios-line) inset;
}

.sort-bar :deep(.el-button) {
    min-height: 2.2rem;
    border-color: var(--ios-line);
    border-radius: 0.8rem;
    background-color: var(--ios-srf-muted);
    font-weight: 600;
    color: var(--ios-text-3);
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
    color: var(--ios-text-faint);
    cursor: pointer;
    transition: color 0.15s ease;
}

.sort-button:hover {
    color: var(--ios-tint-strong);
}

.sort-button:focus-visible {
    outline: none;
    border-radius: 4px;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
}

.sort-button.is-sorted {
    color: var(--ios-tint-strong);
}

.sort-button__icon {
    color: var(--ios-text-ghost);
}

.sort-button.is-sorted .sort-button__icon {
    color: var(--ios-tint-fg);
}

/* Lista de empleados */
.employee-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.employee-row {
    display: grid;
    grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr) minmax(0, 1.15fr) 128px auto;
    align-items: center;
    gap: 16px;
    padding: 14px 16px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 1.15rem;
    background: var(--ios-srf-solid);
    cursor: pointer;
    transition: transform 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
}

.employee-row:focus-visible {
    outline: none;
    border-color: var(--ios-tint-light);
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.14);
}

.employee-row:hover {
    transform: translateY(-1px);
    border-color: var(--ios-line-soft);
    box-shadow: 0 20px 36px -32px rgba(15, 23, 42, 0.6);
}

.employee-row:active {
    transform: scale(0.998);
}

.employee-row--inactive {
    background: var(--ios-srf-tint);
}

.employee-row__identity {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.employee-avatar {
    flex-shrink: 0;
    background: var(--ios-tint-soft-2);
    font-weight: 600;
    color: var(--ios-tint-strong);
    box-shadow: 0 0 0 3px var(--ios-srf-solid), 0 0 0 4px var(--ios-line-soft);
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
    color: var(--ios-text);
}

.employee-row__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
    margin: 3px 0 0;
    font-size: 0.74rem;
    color: var(--ios-text-faint);
}

.employee-row__dot {
    color: var(--ios-text-ghost);
}

.mini-badge {
    padding: 1px 7px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    color: var(--ios-text-muted);
}

.mini-badge--self {
    background: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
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
    color: var(--ios-text-deep);
}

.cell-muted {
    margin: 2px 0 0;
    font-size: 0.73rem;
    color: var(--ios-text-faint);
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
    color: var(--ios-text-muted);
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.row-menu-trigger:hover {
    border-color: var(--ios-line);
    background: var(--ios-srf-solid);
    color: var(--ios-tint-strong);
}

.row-menu-trigger:focus-visible {
    outline: none;
    border-color: var(--ios-tint-light);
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
    color: var(--ios-text-faint);
}

/* Paginación estilo iOS */
.table-footer :deep(.el-pagination.is-background .el-pager li) {
    border-radius: 0.7rem;
    background-color: var(--ios-srf-soft);
    color: var(--ios-text-3);
    font-weight: 600;
}

.table-footer :deep(.el-pagination.is-background .el-pager li.is-active) {
    background-color: var(--ios-accent-to);
    color: #ffffff;
}

.table-footer :deep(.el-pagination.is-background .btn-prev),
.table-footer :deep(.el-pagination.is-background .btn-next) {
    border-radius: 0.7rem;
    background-color: var(--ios-srf-soft);
}

.table-footer :deep(.el-select__wrapper) {
    min-height: 2rem;
    border-radius: 0.7rem;
    background-color: var(--ios-srf-muted);
    box-shadow: 0 0 0 1px var(--ios-line) inset;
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
        border-top: 1px dashed var(--ios-line-soft);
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

    .stat-card__label {
        font-size: 0.68rem;
        line-height: 1.25;
    }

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
        color: var(--ios-text-faint);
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
    .toolbar__search {
        width: 100%;
    }

    .filters-toggle {
        display: inline-flex;
    }

    .toolbar__filters {
        display: none;
        flex-direction: column;
        width: 100%;
        gap: 8px;
    }

    .toolbar__filters.is-open {
        display: flex;
    }

    .toolbar__filters .toolbar__filter {
        width: 100%;
    }

    .sort-bar {
        flex-wrap: nowrap;
    }

    .sort-bar__select {
        flex: 1 1 auto;
        width: auto;
        min-width: 0;
    }

    .sort-bar__direction {
        flex: 0 0 auto;
        width: auto;
        margin-left: 0;
    }

    .toolbar__actions {
        flex: 1 1 auto;
        width: auto;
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
        padding: 14px;
    }

    .employee-row {
        position: relative;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px 10px;
        padding: 12px;
    }

    .employee-row__identity {
        grid-column: 1 / -1;
        padding-right: 34px;
    }

    .employee-row__block {
        grid-column: auto;
    }

    .employee-row__status {
        grid-column: 1 / -1;
        gap: 8px;
        padding-top: 6px;
    }

    .employee-row__actions {
        position: absolute;
        top: 4px;
        right: 4px;
        align-self: auto;
        grid-column: auto;
        grid-row: auto;
        padding-top: 0;
        border-top: 0;
    }

    .cell-email,
    .cell-login {
        display: none;
    }

    .cell-email {
        max-width: 100%;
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

    .sort-bar__direction-label {
        display: none;
    }
}

</style>
