<script setup>
import { computed, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    ArrowDown,
    ArrowUp,
    Connection,
    Key,
    Lock,
    Management,
    Plus,
    Search,
    UserFilled,
} from '@element-plus/icons-vue';

import IconAction from '../components/IconAction.vue';
import PermissionFormDialog from './PermissionFormDialog.vue';
import RoleFormDialog from './RoleFormDialog.vue';
import { errorMessage, sendDelete } from './api';

const props = defineProps({
    roles: {
        type: Array,
        default: () => [],
    },
    permissions: {
        type: Array,
        default: () => [],
    },
    modules: {
        type: Array,
        default: () => [],
    },
    storeUrl: {
        type: String,
        required: true,
    },
    permissionStoreUrl: {
        type: String,
        required: true,
    },
});

const rows = ref([...props.roles]);
const permissionRows = ref([...props.permissions]);

const activeTab = ref('roles');
const search = ref('');
const permissionSearch = ref('');
const moduleFilter = ref('');

const roleDialogVisible = ref(false);
const editingRole = ref(null);
const permissionDialogVisible = ref(false);
const editingPermission = ref(null);
const deletingRoleId = ref(null);
const deletingPermissionId = ref(null);

const statsOpen = ref(false);

const liveStats = computed(() => [
    {
        key: 'roles',
        label: 'Roles',
        shortLabel: 'Roles',
        value: rows.value.length,
        icon: Management,
        tone: 'indigo',
    },
    {
        key: 'permissions',
        label: 'Permisos',
        shortLabel: 'Permisos',
        value: permissionRows.value.length,
        icon: Key,
        tone: 'violet',
    },
    {
        key: 'assignments',
        label: 'Permisos asignados',
        shortLabel: 'Asignados',
        value: rows.value.reduce((total, role) => total + role.permissions_count, 0),
        icon: Connection,
        tone: 'amber',
    },
    {
        key: 'users',
        label: 'Usuarios con rol',
        shortLabel: 'Usuarios',
        value: rows.value.reduce((total, role) => total + role.users_count, 0),
        icon: UserFilled,
        tone: 'emerald',
    },
]);

const permissionsByModule = computed(() => {
    const map = {};

    permissionRows.value.forEach((permission) => {
        if (!map[permission.module]) {
            map[permission.module] = [];
        }

        map[permission.module].push(permission);
    });

    return map;
});

const filteredRoles = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return rows.value;
    }

    return rows.value.filter((role) =>
        [role.name, role.slug, role.description]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term)),
    );
});

const filteredPermissionGroups = computed(() => {
    const term = permissionSearch.value.trim().toLowerCase();

    return props.modules
        .filter((module) => !moduleFilter.value || module.value === moduleFilter.value)
        .map((module) => {
            const items = (permissionsByModule.value[module.value] ?? []).filter((permission) => {
                if (!term) {
                    return true;
                }

                return [permission.name, permission.key, permission.description]
                    .filter(Boolean)
                    .some((value) => String(value).toLowerCase().includes(term));
            });

            return { ...module, items };
        })
        .filter((group) => group.items.length > 0);
});

const tabs = computed(() => [
    { key: 'roles', label: 'Roles', shortLabel: 'Roles', count: rows.value.length },
    {
        key: 'permissions',
        label: 'Catálogo de permisos',
        shortLabel: 'Permisos',
        count: permissionRows.value.length,
    },
]);

function moduleCoverage(role) {
    return props.modules
        .map((module) => {
            const items = permissionsByModule.value[module.value] ?? [];

            return {
                value: module.value,
                label: module.label,
                total: items.length,
                granted: items.filter((permission) => role.permission_keys.includes(permission.key)).length,
            };
        })
        .filter((module) => module.total > 0);
}

function coverageTone(module) {
    if (module.granted === 0) {
        return 'none';
    }

    return module.granted === module.total ? 'full' : 'partial';
}

function openCreateRole() {
    editingRole.value = null;
    roleDialogVisible.value = true;
}

function openEditRole(role) {
    editingRole.value = role;
    roleDialogVisible.value = true;
}

function openCreatePermission() {
    editingPermission.value = null;
    permissionDialogVisible.value = true;
}

function openEditPermission(permission) {
    editingPermission.value = permission;
    permissionDialogVisible.value = true;
}

function applyState(payload) {
    if (Array.isArray(payload?.roles)) {
        rows.value = payload.roles;
    }

    if (Array.isArray(payload?.permissions)) {
        permissionRows.value = payload.permissions;
    }
}

function handleRoleSaved(payload) {
    applyState(payload);
    roleDialogVisible.value = false;
    ElMessage.success(payload?.message ?? 'Rol guardado.');
}

function handlePermissionSaved(payload) {
    applyState(payload);
    permissionDialogVisible.value = false;
    ElMessage.success(payload?.message ?? 'Permiso guardado.');
}

async function confirmDeleteRole(role) {
    try {
        await ElMessageBox.confirm(
            `Se eliminará el rol «${role.name}» y sus ${role.permissions_count} permiso(s) asignados. Esta acción no se puede deshacer.`,
            'Eliminar rol',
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

    deletingRoleId.value = role.id;

    try {
        const response = await sendDelete(role.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el rol.'));

            return;
        }

        applyState(response.data);
        ElMessage.success(response.data?.message ?? 'Rol eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingRoleId.value = null;
    }
}

async function confirmDeletePermission(permission) {
    const note = permission.roles_count > 0
        ? ` Se quitará de ${permission.roles_count} rol(es).`
        : '';

    try {
        await ElMessageBox.confirm(
            `Se eliminará el permiso «${permission.name}».${note}`,
            'Eliminar permiso',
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

    deletingPermissionId.value = permission.id;

    try {
        const response = await sendDelete(permission.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el permiso.'));

            return;
        }

        applyState(response.data);
        ElMessage.success(response.data?.message ?? 'Permiso eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingPermissionId.value = null;
    }
}
</script>

<template>
    <div class="roles-module">
        <button
            type="button"
            class="stats-summary"
            :aria-expanded="statsOpen"
            @click="statsOpen = !statsOpen"
        >
            <span class="stats-summary__chips">
                <span v-for="stat in liveStats" :key="stat.key" class="stats-summary__chip">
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
            <div v-for="stat in liveStats" :key="stat.key" class="stat-card" :class="`stat-card--${stat.tone}`">
                <span class="stat-card__icon">
                    <el-icon :size="20"><component :is="stat.icon" /></el-icon>
                </span>
                <div class="stat-card__body">
                    <p class="stat-card__value">{{ stat.value }}</p>
                    <p class="stat-card__label">{{ stat.label }}</p>
                </div>
            </div>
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
                <span class="module-tabs__label-full">{{ tab.label }}</span>
                <span class="module-tabs__label-short">{{ tab.shortLabel }}</span>
                <span class="module-tabs__count">{{ tab.count }}</span>
            </button>
        </div>

        <section v-show="activeTab === 'roles'" class="panel">
            <div class="toolbar">
                <el-input
                    v-model="search"
                    class="toolbar__search"
                    placeholder="Buscar rol por nombre o descripción"
                    clearable
                    :prefix-icon="Search"
                />

                <div class="toolbar__actions">
                    <el-button type="primary" :icon="Plus" @click="openCreateRole">Nuevo rol</el-button>
                </div>
            </div>

            <div v-if="filteredRoles.length" class="role-grid">
                <article
                    v-for="role in filteredRoles"
                    :key="role.id"
                    class="role-card"
                    :class="{ 'role-card--admin': role.is_admin }"
                >
                    <header class="role-card__head">
                        <span class="role-card__icon">
                            <el-icon :size="20">
                                <component :is="role.is_admin ? Lock : Management" />
                            </el-icon>
                        </span>

                        <div class="role-card__title">
                            <div class="role-card__name-row">
                                <h3 class="role-card__name">{{ role.name }}</h3>
                                <el-tag v-if="role.is_admin" type="warning" effect="light" round size="small">
                                    Protegido
                                </el-tag>
                            </div>
                            <code class="role-card__slug">{{ role.slug }}</code>
                        </div>

                        <span class="role-card__users">
                            <el-icon :size="13"><UserFilled /></el-icon>
                            {{ role.users_count }}
                        </span>
                    </header>

                    <p class="role-card__description">
                        {{ role.description || 'Sin descripción.' }}
                    </p>

                    <div class="role-card__coverage">
                        <span
                            v-for="module in moduleCoverage(role)"
                            :key="module.value"
                            :class="['coverage-chip', `coverage-chip--${coverageTone(module)}`]"
                            :title="`${module.granted} de ${module.total} permisos`"
                        >
                            {{ module.label }}
                            <b>{{ module.granted }}/{{ module.total }}</b>
                        </span>
                    </div>

                    <footer class="role-card__foot">
                        <span class="role-card__count">{{ role.permissions_count }} permiso(s)</span>

                        <div class="role-card__actions">
                            <IconAction
                                icon="edit"
                                :label="`Editar ${role.name}`"
                                hint="Editar rol"
                                @click="openEditRole(role)"
                            />

                            <IconAction
                                icon="trash"
                                tone="danger"
                                :label="`Eliminar ${role.name}`"
                                :hint="
                                    role.is_admin
                                        ? 'El rol Administrador no se puede eliminar'
                                        : role.users_count > 0
                                          ? 'Tiene usuarios asignados; reasígnalos primero'
                                          : 'Eliminar rol'
                                "
                                :disabled="role.is_admin || role.users_count > 0"
                                :loading="deletingRoleId === role.id"
                                @click="confirmDeleteRole(role)"
                            />
                        </div>
                    </footer>
                </article>
            </div>

            <div v-else class="empty-panel">
                <el-empty
                    :image-size="90"
                    :description="
                        rows.length ? 'No encontramos roles con esa búsqueda.' : 'Todavía no hay roles creados.'
                    "
                />
                <el-button v-if="!rows.length" type="primary" :icon="Plus" @click="openCreateRole">
                    Crear el primer rol
                </el-button>
            </div>
        </section>

        <section v-show="activeTab === 'permissions'" class="panel">
            <div class="toolbar">
                <el-input
                    v-model="permissionSearch"
                    class="toolbar__search"
                    placeholder="Buscar permiso por nombre, clave o descripción"
                    clearable
                    :prefix-icon="Search"
                />

                <el-select v-model="moduleFilter" class="toolbar__filter" placeholder="Todos los módulos" clearable>
                    <el-option
                        v-for="module in modules"
                        :key="module.value"
                        :label="module.label"
                        :value="module.value"
                    />
                </el-select>

                <div class="toolbar__actions">
                    <el-button type="primary" :icon="Plus" @click="openCreatePermission">
                        <span class="btn-label-full">Nuevo permiso</span>
                        <span class="btn-label-short">Nuevo</span>
                    </el-button>
                </div>
            </div>

            <div v-if="filteredPermissionGroups.length" class="permission-groups">
                <section v-for="group in filteredPermissionGroups" :key="group.value" class="permission-group">
                    <header class="permission-group__head">
                        <h3 class="permission-group__title">{{ group.label }}</h3>
                        <span class="permission-group__count">
                        {{ group.items.length }}<span class="permission-group__count-word"> permiso(s)</span>
                    </span>
                        <span class="permission-group__line"></span>
                    </header>

                    <div class="permission-list">
                        <article v-for="permission in group.items" :key="permission.id" class="permission-row">
                            <span class="permission-row__icon">
                                <el-icon :size="15"><Key /></el-icon>
                            </span>

                            <div class="permission-row__body">
                                <div class="permission-row__title">
                                    <span class="permission-row__name">{{ permission.name }}</span>
                                    <code class="permission-row__key">{{ permission.key }}</code>
                                </div>
                                <p class="permission-row__description">
                                    {{ permission.description || 'Sin descripción.' }}
                                </p>
                            </div>

                            <span class="permission-row__roles">
                                {{ permission.roles_count }} rol(es)
                            </span>

                            <div class="permission-row__actions">
                                <IconAction
                                    icon="edit"
                                    :label="`Editar ${permission.name}`"
                                    hint="Editar permiso"
                                    @click="openEditPermission(permission)"
                                />

                                <IconAction
                                    icon="trash"
                                    tone="danger"
                                    :label="`Eliminar ${permission.name}`"
                                    hint="Eliminar permiso"
                                    :loading="deletingPermissionId === permission.id"
                                    @click="confirmDeletePermission(permission)"
                                />
                            </div>
                        </article>
                    </div>
                </section>
            </div>

            <div v-else class="empty-panel">
                <el-empty
                    :image-size="90"
                    :description="
                        permissionRows.length
                            ? 'No encontramos permisos con ese filtro.'
                            : 'Todavía no hay permisos en el catálogo.'
                    "
                />
                <el-button
                    v-if="!permissionRows.length"
                    type="primary"
                    :icon="Plus"
                    @click="openCreatePermission"
                >
                    Crear el primer permiso
                </el-button>
            </div>
        </section>

        <RoleFormDialog
            v-model="roleDialogVisible"
            :role="editingRole"
            :permissions="permissionRows"
            :modules="modules"
            :store-url="storeUrl"
            @saved="handleRoleSaved"
        />

        <PermissionFormDialog
            v-model="permissionDialogVisible"
            :permission="editingPermission"
            :modules="modules"
            :store-url="permissionStoreUrl"
            @saved="handlePermissionSaved"
        />
    </div>
</template>

<style scoped>
.roles-module {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

/* Métricas */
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

/* Pestañas */
.module-tabs {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    width: fit-content;
    padding: 4px;
    border-radius: 14px;
    background: var(--ios-srf-alt);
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
    color: var(--ios-text-muted);
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
}

.module-tabs__label-short {
    display: none;
}

.btn-label-short {
    display: none;
}

.module-tabs__button:hover {
    color: var(--ios-text-2);
}

.module-tabs__button--active {
    background: var(--ios-srf-solid);
    color: var(--ios-text);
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
    background: var(--ios-srf-strong);
    font-size: 0.68rem;
    font-weight: 700;
    color: var(--ios-text-3);
}

.module-tabs__button--active .module-tabs__count {
    background: var(--ios-tint-soft-2);
    color: var(--ios-tint-strong);
}

/* Paneles */
.panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 20px;
    border: 1px solid var(--ios-line);
    border-radius: 18px;
    background: var(--ios-srf-solid);
    box-shadow: 0 20px 45px -38px rgba(15, 23, 42, 0.45);
}

.toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.toolbar__search {
    width: min(360px, 100%);
}

.toolbar__filter {
    width: 200px;
}

.toolbar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-left: auto;
}

/* Tarjetas de rol */
.role-grid {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
}

.role-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px;
    border: 1px solid var(--ios-line);
    border-radius: 18px;
    background: var(--ios-srf-solid);
    box-shadow: 0 22px 44px -42px rgba(15, 23, 42, 0.55);
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}

.role-card:hover {
    transform: translateY(-2px);
    border-color: var(--ios-line);
    box-shadow: 0 28px 50px -40px rgba(15, 23, 42, 0.6);
}

.role-card--admin {
    background:
        radial-gradient(120% 140% at 100% 0%, rgba(251, 191, 36, 0.12) 0%, rgba(255, 255, 255, 0) 55%),
        var(--ios-srf-solid);
    border-color: var(--ios-warning-line);
}

.role-card__head {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.role-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 12px;
    background: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
}

.role-card--admin .role-card__icon {
    background: var(--ios-warning-soft);
    color: var(--ios-warning-text-3);
}

.role-card__title {
    flex: 1;
    min-width: 0;
}

.role-card__name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.role-card__name {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 650;
    color: var(--ios-text);
    overflow-wrap: anywhere;
}

.role-card__slug {
    display: inline-block;
    margin-top: 2px;
    padding: 1px 7px;
    border-radius: 6px;
    background: var(--ios-srf-soft);
    font-size: 0.66rem;
    font-weight: 600;
    color: var(--ios-text-muted);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}

.role-card__users {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ios-text-3);
    white-space: nowrap;
}

.role-card__description {
    margin: 0;
    font-size: 0.78rem;
    line-height: 1.5;
    color: var(--ios-text-muted);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.role-card__coverage {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.coverage-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 600;
}

.coverage-chip b {
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.coverage-chip--full {
    background: var(--ios-success-soft);
    color: var(--ios-success-text);
}

.coverage-chip--partial {
    background: var(--ios-tint-soft);
    color: var(--ios-tint-strong);
}

.coverage-chip--none {
    background: var(--ios-srf-soft);
    color: var(--ios-text-faint);
}

.role-card__foot {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: auto;
    padding-top: 12px;
    border-top: 1px solid var(--ios-line-soft);
}

.role-card__count {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--ios-text-3);
}

.role-card__actions {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
}

/* Permisos */
.permission-groups {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.permission-group__head {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
}

.permission-group__title {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--ios-text);
}

.permission-group__count {
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--ios-srf-alt);
    font-size: 0.68rem;
    font-weight: 700;
    color: var(--ios-text-muted);
}

.permission-group__line {
    flex: 1;
    height: 1px;
    background: linear-gradient(to right, var(--ios-srf-strong), rgba(226, 232, 240, 0));
}

.permission-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.permission-row {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 14px;
    background: var(--ios-srf-tint);
    transition: border-color 0.15s ease, background 0.15s ease;
}

.permission-row:hover {
    border-color: var(--ios-line);
    background: var(--ios-srf-solid);
}

.permission-row__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    flex-shrink: 0;
    border-radius: 9px;
    background: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
}

.permission-row__body {
    flex: 1;
    min-width: 0;
}

.permission-row__title {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.permission-row__name {
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--ios-text-deep);
}

.permission-row__key {
    padding: 1px 7px;
    border-radius: 6px;
    background: var(--ios-srf-soft);
    font-size: 0.66rem;
    font-weight: 600;
    color: var(--ios-text-muted);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}

.permission-row__description {
    margin: 4px 0 0;
    font-size: 0.76rem;
    line-height: 1.45;
    color: var(--ios-text-faint);
}

.permission-row__roles {
    padding: 3px 10px;
    border-radius: 999px;
    background: var(--ios-srf-soft);
    font-size: 0.68rem;
    font-weight: 700;
    color: var(--ios-text-3);
    white-space: nowrap;
}

.permission-row__actions {
    display: flex;
    align-items: center;
    gap: 4px;
}

.empty-panel {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 20px 16px 12px;
}

@media (max-width: 860px) {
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

    .module-tabs {
        gap: 6px;
        padding: 5px;
        width: 100%;
        flex-wrap: nowrap;
    }

    .module-tabs__button {
        flex: 1;
        justify-content: center;
        gap: 5px;
        padding: 7px 8px;
        font-size: 0.76rem;
        min-width: 0;
    }

    .module-tabs__label-full {
        display: none;
    }

    .module-tabs__label-short {
        display: inline;
    }
}

@media (max-width: 720px) {
    .toolbar__search,
    .toolbar__filter {
        width: 100%;
    }

    .toolbar__actions {
        width: 100%;
        margin-left: 0;
        gap: 8px;
    }

    .toolbar__actions :deep(.el-button) {
        flex: 1 1 0;
        min-width: 0;
        margin-left: 0;
        padding-inline: 6px;
        font-size: 0.76rem;
    }

    .toolbar__actions :deep(.el-button .el-icon) {
        margin-right: 3px;
        font-size: 13px;
    }

    .role-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
    }

    .role-card {
        padding: 12px;
        border-radius: 14px;
        gap: 10px;
    }

    .role-card__head {
        flex-wrap: wrap;
        gap: 8px;
    }

    .role-card__icon {
        width: 32px;
        height: 32px;
        border-radius: 10px;
    }

    .role-card__icon :deep(.el-icon) {
        font-size: 16px;
    }

    .role-card__title {
        flex: 1 1 calc(100% - 44px);
    }

    .role-card__name {
        font-size: 0.9rem;
        overflow-wrap: break-word;
    }

    .role-card__users {
        margin-left: 40px;
    }

    .role-card__coverage {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
    }

    .coverage-chip {
        justify-content: space-between;
    }

    .role-card__description {
        -webkit-line-clamp: 2;
    }

    .permission-row {
        flex-wrap: wrap;
        gap: 8px;
        padding: 10px 12px;
    }

    .permission-row__description {
        -webkit-line-clamp: 2;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .permission-row__roles {
        margin-left: 38px;
    }

    .permission-row__actions {
        margin-left: auto;
    }

    .permission-group__head {
        gap: 8px;
    }

    .permission-group__count {
        white-space: nowrap;
    }

    .permission-group__count-word {
        display: none;
    }

    .btn-label-full {
        display: none;
    }

    .btn-label-short {
        display: inline;
    }

    .permission-row {
        padding: 9px 10px;
    }

    .panel {
        padding: 14px;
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

    .toolbar__actions :deep(.el-button .el-icon) {
        display: none;
    }

    .coverage-chip {
        padding: 2px 7px;
        font-size: 0.64rem;
    }

    .role-card {
        padding: 12px;
        gap: 10px;
    }

    .role-card__description {
        font-size: 0.74rem;
    }

    .role-card__foot {
        gap: 8px;
    }
}

</style>
