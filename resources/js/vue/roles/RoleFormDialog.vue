<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { CircleCheck, Loading, Lock } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    role: {
        type: Object,
        default: null,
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
});

const emit = defineEmits(['update:modelValue', 'saved']);

const formRef = ref(null);
const submitting = ref(false);
const serverErrors = ref({});
const selected = ref([]);

const form = reactive({
    name: '',
    description: '',
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.role?.id));

const isAdmin = computed(() => Boolean(props.role?.is_admin));

const dialogTitle = computed(() => (isEditing.value ? 'Editar rol' : 'Nuevo rol'));

const rules = {
    name: [{ required: true, message: 'Escribe el nombre del rol', trigger: 'blur' }],
};

const groupedPermissions = computed(() => {
    const groupList = [];

    props.modules.forEach((module) => {
        const items = props.permissions.filter((permission) => permission.module === module.value);

        if (!items.length) {
            return;
        }

        groupList.push({
            value: module.value,
            label: module.label,
            items,
            total: items.length,
            selectedCount: items.filter((permission) => selected.value.includes(permission.key)).length,
        });
    });

    return groupList;
});

const selectedCount = computed(() => selected.value.length);

const allSelected = computed(
    () => props.permissions.length > 0 && selected.value.length === props.permissions.length,
);

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            hydrate();
        }
    },
);

function hydrate() {
    form.name = props.role?.name ?? '';
    form.description = props.role?.description ?? '';

    selected.value = props.role ? [...props.role.permission_keys] : [];

    serverErrors.value = {};
    formRef.value?.clearValidate();
}

function isModuleAllSelected(group) {
    return group.selectedCount === group.total;
}

function isModulePartiallySelected(group) {
    return group.selectedCount > 0 && group.selectedCount < group.total;
}

function toggleModule(group) {
    if (isAdmin.value) {
        return;
    }

    const keys = group.items.map((permission) => permission.key);

    if (isModuleAllSelected(group)) {
        selected.value = selected.value.filter((key) => !keys.includes(key));

        return;
    }

    selected.value = [...new Set([...selected.value, ...keys])];
}

function selectAll() {
    if (isAdmin.value) {
        return;
    }

    selected.value = props.permissions.map((permission) => permission.key);
}

function clearAll() {
    if (isAdmin.value) {
        return;
    }

    selected.value = [];
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    try {
        const response = await sendJson(
            isEditing.value ? props.role.update_url : props.storeUrl,
            isEditing.value ? 'PUT' : 'POST',
            {
                name: form.name.trim(),
                description: form.description?.trim() || null,
                permissions: selected.value,
            },
        );

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error(response.data?.message ?? 'Revisa los datos del rol.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar el rol.'));
            }

            return;
        }

        emit('saved', response.data);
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
        class="ios-dialog role-dialog"
        width="min(900px, 96vw)"
        top="4vh"
        :close-on-click-modal="false"
    >
        <template #header>
            <div class="ios-dialog-head">
                <span class="ios-dialog-head__icon">
                    <el-icon :size="17"><Lock /></el-icon>
                </span>
                <div class="ios-dialog-head__text">
                    <p class="ios-dialog-head__eyebrow">Roles y permisos</p>
                    <h2 class="ios-dialog-head__title">{{ dialogTitle }}</h2>
                    <p class="ios-dialog-head__hint">
                        Define el nombre del rol y marca lo que su personal puede ver y hacer en cada módulo.
                    </p>
                </div>
            </div>
        </template>

        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="role-form"
            @submit.prevent="submit"
        >
            <section class="identity-card">
                <el-form-item label="Nombre del rol" prop="name" :error="serverErrors.name">
                    <el-input
                        v-model="form.name"
                        maxlength="80"
                        placeholder="Ej. Recursos Humanos, Supervisor de turno"
                    />
                </el-form-item>

                <el-form-item label="Descripción" prop="description" :error="serverErrors.description">
                    <el-input
                        v-model="form.description"
                        maxlength="255"
                        show-word-limit
                        placeholder="¿Para qué sirve este rol?"
                    />
                </el-form-item>
            </section>

            <el-alert
                v-if="isAdmin"
                type="warning"
                :closable="false"
                show-icon
                title="El rol Administrador siempre conserva todos los permisos"
                description="Puedes cambiar su nombre o descripción, pero no quitarle permisos para no perder el control del sistema."
            />

            <section class="permissions-card">
                <header class="permissions-card__head">
                    <div>
                        <p class="permissions-card__title">Permisos del rol</p>
                        <p class="permissions-card__hint">
                            Marca lo que este rol puede ver y hacer en cada módulo.
                        </p>
                    </div>

                    <div class="permissions-card__actions">
                        <span class="permissions-card__count">
                            {{ selectedCount }} / {{ permissions.length }} seleccionados
                        </span>
                        <el-button v-if="!isAdmin" link type="primary" size="small" @click="selectAll">
                            Todos
                        </el-button>
                        <el-button v-if="!isAdmin" link size="small" @click="clearAll">
                            Ninguno
                        </el-button>
                    </div>
                </header>

                <p v-if="serverErrors.permissions" class="permissions-card__error">
                    {{ serverErrors.permissions }}
                </p>

                <div class="module-grid">
                    <article v-for="group in groupedPermissions" :key="group.value" class="module-card">
                        <header class="module-card__head">
                            <div class="module-card__title">
                                <span class="module-card__dot"></span>
                                {{ group.label }}
                                <span class="module-card__count">{{ group.selectedCount }}/{{ group.total }}</span>
                            </div>

                            <el-checkbox
                                :model-value="isModuleAllSelected(group)"
                                :indeterminate="isModulePartiallySelected(group)"
                                :disabled="isAdmin"
                                @change="toggleModule(group)"
                            />
                        </header>

                        <div class="module-card__list">
                            <el-checkbox
                                v-for="permission in group.items"
                                :key="permission.key"
                                v-model="selected"
                                :value="permission.key"
                                :disabled="isAdmin"
                                class="module-card__item"
                            >
                                <span class="module-card__name">{{ permission.name }}</span>
                                <code class="module-card__key">{{ permission.key }}</code>
                            </el-checkbox>
                        </div>
                    </article>
                </div>

                <div v-if="isAdmin" class="permissions-card__lock">
                    <el-icon><Lock /></el-icon>
                    Todos los permisos están bloqueados para el rol Administrador.
                </div>
            </section>
        </el-form>

        <template #footer>
            <div class="ios-dialog__actions">
                <button type="button" class="ios-button ios-button--secondary" @click="visible = false">
                    Cancelar
                </button>

                <button
                    type="button"
                    class="ios-button ios-button--primary"
                    :disabled="submitting"
                    @click="submit"
                >
                    <el-icon v-if="submitting" :size="15" class="is-spinning"><Loading /></el-icon>
                    <el-icon v-else :size="15"><CircleCheck /></el-icon>
                    <span>{{ isEditing ? 'Guardar cambios' : 'Crear rol' }}</span>
                </button>
            </div>
        </template>
    </el-dialog>
</template>

<style scoped>
.role-form {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.identity-card {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 18px;
    padding: 16px 18px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 16px;
    background: var(--ios-srf-muted);
}

.identity-card :deep(.el-form-item) {
    margin-bottom: 0;
}

.role-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: var(--ios-text-3);
}

.permissions-card {
    padding: 16px 18px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 16px;
}

.permissions-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.permissions-card__title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 650;
    color: var(--ios-text);
}

.permissions-card__hint {
    margin: 2px 0 0;
    font-size: 0.8rem;
    color: var(--ios-text-faint);
}

.permissions-card__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.permissions-card__count {
    padding: 3px 10px;
    border-radius: 999px;
    background: var(--ios-tint-soft);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ios-tint-strong);
}

.permissions-card__error {
    margin: 0 0 10px;
    font-size: 0.76rem;
    font-weight: 500;
    color: var(--ios-danger-text);
}

.module-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.module-card {
    border: 1px solid var(--ios-line-soft);
    border-radius: 14px;
    background: var(--ios-srf-solid);
    overflow: hidden;
}

.module-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 14px;
    background: var(--ios-srf-muted);
    border-bottom: 1px solid var(--ios-line-soft);
}

.module-card__title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 0.88rem;
    font-weight: 650;
    color: var(--ios-text-deep);
}

.module-card__dot {
    width: 8px;
    height: 8px;
    border-radius: 999px;
    background: var(--ios-accent-from);
}

.module-card__count {
    padding: 1px 8px;
    border-radius: 999px;
    background: var(--ios-srf-alt);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ios-text-muted);
}

.module-card__list {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 12px 10px;
}

.module-card__item {
    height: auto;
    align-items: flex-start;
    padding: 4px 0;
}

.module-card__item :deep(.el-checkbox__label) {
    display: flex;
    flex-direction: column;
    gap: 2px;
    white-space: normal;
}

.module-card__name {
    font-size: 0.9rem;
    font-weight: 500;
    line-height: 1.35;
    color: var(--ios-text-2);
}

.module-card__key {
    font-size: 0.72rem;
    color: var(--ios-text-faint);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}

.permissions-card__lock {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 12px;
    padding: 6px 12px;
    border-radius: 10px;
    background: var(--ios-warning-soft);
    font-size: 0.74rem;
    font-weight: 500;
    color: var(--ios-warning-text-2);
}

.role-form :deep(.el-alert__title) {
    font-size: 0.82rem;
    font-weight: 600;
}

.role-form :deep(.el-alert__description) {
    font-size: 0.78rem;
    line-height: 1.5;
}

:global(.role-dialog) {
    display: flex;
    flex-direction: column;
    max-height: 92vh;
}

:global(html .ios-dialog.role-dialog .el-dialog__header),
:global(html .ios-dialog.role-dialog .el-dialog__footer) {
    flex: 0 0 auto;
}

:global(html .ios-dialog.role-dialog .el-dialog__body) {
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
}

.is-spinning {
    animation: role-spin 0.9s linear infinite;
}

@keyframes role-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 720px) {
    .identity-card,
    .module-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .module-grid {
        gap: 8px;
    }

    .module-card__list {
        padding: 6px 10px 8px;
    }
}

@media (max-width: 520px) {
    :global(.role-dialog) {
        width: 94vw !important;
        max-height: 90vh;
    }

    :global(.role-dialog .el-dialog__header) {
        margin-right: 0;
        padding: 14px 16px 10px;
    }

    :global(.role-dialog .el-dialog__body) {
        padding: 0 16px 12px;
    }

    :global(.role-dialog .el-dialog__footer) {
        display: flex;
        flex-direction: column-reverse;
        gap: 8px;
        padding: 12px 16px;
    }

    :global(.role-dialog .el-dialog__footer .el-button) {
        width: 100%;
        margin-left: 0;
    }
}
</style>
