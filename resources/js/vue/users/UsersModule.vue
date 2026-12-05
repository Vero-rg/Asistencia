<script setup>
import { computed, onMounted, ref } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import {
    CircleCheck,
    Clock,
    CopyDocument,
    Delete,
    EditPen,
    Key,
    Plus,
    Refresh,
    Search,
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

function resetFilters() {
    search.value = '';
    statusFilter.value = '';
    roleFilter.value = '';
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
                    <el-button :icon="Refresh" @click="resetFilters">Limpiar</el-button>
                    <el-button type="primary" :icon="Plus" @click="openCreate">Nuevo usuario</el-button>
                </div>
            </div>

            <div v-if="filteredUsers.length" class="employee-list">
                <article
                    v-for="user in filteredUsers"
                    :key="user.id"
                    class="employee-row"
                    :class="{ 'employee-row--inactive': user.status !== 'active' }"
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

                    <div class="employee-row__actions">
                        <el-tooltip content="Ver ficha" placement="top">
                            <el-button link type="primary" :icon="View" tag="a" :href="user.show_url" />
                        </el-tooltip>
                        <el-tooltip content="Editar" placement="top">
                            <el-button link type="primary" :icon="EditPen" @click="openEdit(user)" />
                        </el-tooltip>
                        <el-tooltip
                            :content="user.is_self ? 'No puedes eliminar tu propia cuenta' : 'Eliminar'"
                            placement="top"
                        >
                            <span>
                                <el-button
                                    link
                                    type="danger"
                                    :icon="Delete"
                                    :disabled="user.is_self"
                                    :loading="deletingId === user.id"
                                    @click="confirmDelete(user)"
                                />
                            </span>
                        </el-tooltip>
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
                <el-button v-if="hasFilters" :icon="Refresh" @click="resetFilters">
                    Limpiar filtros
                </el-button>
            </div>

            <p class="table-footer">
                Mostrando {{ filteredUsers.length }} de {{ rows.length }} usuario(s).
            </p>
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
    transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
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

.empty-panel {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 20px 16px 12px;
}

.table-footer {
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

    .toolbar__actions {
        width: 100%;
        margin-left: 0;
    }

    .toolbar__actions :deep(.el-button) {
        flex: 1;
        margin-left: 0;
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
