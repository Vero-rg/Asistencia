<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { Delete, Lock, UploadFilled } from '@element-plus/icons-vue';

import { errorMessage, fieldErrors, sendForm } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    user: {
        type: Object,
        default: null,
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
});

const emit = defineEmits(['update:modelValue', 'saved']);

const formRef = ref(null);
const fileInput = ref(null);
const submitting = ref(false);
const serverErrors = ref({});
const photoFile = ref(null);
const photoRemoved = ref(false);
const photoObjectUrl = ref(null);

const form = reactive({
    name: '',
    employee_number: '',
    hire_date: '',
    position: '',
    schedule_id: null,
    status: 'active',
    has_system_access: true,
    email: '',
    role_id: null,
});

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const isEditing = computed(() => Boolean(props.user?.id));

const dialogTitle = computed(() => (isEditing.value ? 'Editar usuario' : 'Nuevo usuario'));

const initials = computed(() => {
    const value = String(form.name)
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');

    return value || '?';
});

const previewSrc = computed(() => {
    if (photoFile.value) {
        return photoObjectUrl.value;
    }

    if (photoRemoved.value) {
        return null;
    }

    return props.user?.photo_url ?? null;
});

const rules = computed(() => ({
    name: [{ required: true, message: 'Escribe el nombre completo', trigger: 'blur' }],
    employee_number: [{ required: true, message: 'Escribe el número de empleado', trigger: 'blur' }],
    hire_date: [{ required: true, message: 'Selecciona la fecha de ingreso', trigger: 'change' }],
    position: [{ required: true, message: 'Escribe el puesto', trigger: 'blur' }],
    schedule_id: [{ required: true, message: 'Selecciona un horario', trigger: 'change' }],
    status: [{ required: true, message: 'Selecciona el estatus', trigger: 'change' }],
    ...(form.has_system_access
        ? {
              email: [
                  { required: true, message: 'Escribe el correo del usuario', trigger: 'blur' },
                  { type: 'email', message: 'El correo no es válido', trigger: ['blur', 'change'] },
              ],
              role_id: [{ required: true, message: 'Selecciona un rol', trigger: 'change' }],
          }
        : {}),
}));

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            hydrate();
        }
    },
);

function hydrate() {
    const source = props.user;

    Object.assign(form, {
        name: source?.name ?? '',
        employee_number: source?.employee_number ?? '',
        hire_date: source?.hire_date ?? '',
        position: source?.position ?? '',
        schedule_id: source?.schedule_id ?? null,
        status: source?.status ?? 'active',
        has_system_access: source ? Boolean(source.has_system_access) : true,
        email: source?.email ?? '',
        role_id: source?.role_id ?? null,
    });

    releaseObjectUrl();
    photoFile.value = null;
    photoRemoved.value = false;
    serverErrors.value = {};

    formRef.value?.clearValidate();
}

function close() {
    visible.value = false;
}

function releaseObjectUrl() {
    if (photoObjectUrl.value) {
        URL.revokeObjectURL(photoObjectUrl.value);
        photoObjectUrl.value = null;
    }
}

function pickPhoto() {
    fileInput.value?.click();
}

function onPhotoSelected(event) {
    const file = event.target.files?.[0];
    event.target.value = '';

    if (!file) {
        return;
    }

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        ElMessage.error('La imagen debe ser JPG, PNG o WEBP.');
        return;
    }

    if (file.size > 2 * 1024 * 1024) {
        ElMessage.error('La imagen no debe pesar más de 2 MB.');
        return;
    }

    releaseObjectUrl();
    photoObjectUrl.value = URL.createObjectURL(file);
    photoFile.value = file;
    photoRemoved.value = false;
}

function removePhoto() {
    releaseObjectUrl();
    photoFile.value = null;
    photoRemoved.value = Boolean(props.user?.photo_url);
}

async function submit() {
    const valid = await formRef.value?.validate().catch(() => false);

    if (!valid) {
        return;
    }

    submitting.value = true;
    serverErrors.value = {};

    const payload = new FormData();
    payload.append('name', form.name.trim());
    payload.append('employee_number', form.employee_number.trim());
    payload.append('hire_date', form.hire_date);
    payload.append('position', form.position.trim());
    payload.append('schedule_id', form.schedule_id ? String(form.schedule_id) : '');
    payload.append('status', form.status);
    payload.append('has_system_access', form.has_system_access ? '1' : '0');

    if (form.has_system_access) {
        payload.append('email', form.email.trim());
        payload.append('role_id', form.role_id ? String(form.role_id) : '');
    }

    if (photoFile.value) {
        payload.append('photo', photoFile.value);
    }

    if (photoRemoved.value) {
        payload.append('remove_photo', '1');
    }

    if (isEditing.value) {
        payload.append('_method', 'PUT');
    }

    try {
        const response = await sendForm(isEditing.value ? props.user.update_url : props.storeUrl, payload);

        if (!response.ok) {
            if (response.status === 422 && response.data?.errors) {
                serverErrors.value = fieldErrors(response.data.errors);
                ElMessage.error('Revisa los datos marcados en el formulario.');
            } else {
                ElMessage.error(errorMessage(response, 'No se pudo guardar el usuario.'));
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
        :title="dialogTitle"
        width="min(860px, 95vw)"
        top="4vh"
        :close-on-click-modal="false"
        class="user-dialog"
    >
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            class="user-form"
            @submit.prevent="submit"
        >
            <section class="section-card">
                <header class="section-head">
                    <div>
                        <p class="section-title">Datos del empleado</p>
                        <p class="section-hint">Información general del personal registrado.</p>
                    </div>
                </header>

                <div class="identity-grid">
                    <div class="photo-field">
                        <div class="photo-frame">
                            <el-avatar :size="104" :src="previewSrc" class="photo-avatar">
                                {{ initials }}
                            </el-avatar>
                        </div>

                        <div class="photo-actions">
                            <el-button size="small" :icon="UploadFilled" @click="pickPhoto">Subir foto</el-button>
                            <el-button
                                v-if="previewSrc"
                                size="small"
                                text
                                type="danger"
                                :icon="Delete"
                                @click="removePhoto"
                            >
                                Quitar
                            </el-button>
                        </div>

                        <p class="photo-hint">JPG, PNG o WEBP · máx. 2 MB</p>

                        <input
                            ref="fileInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="photo-input"
                            @change="onPhotoSelected"
                        >
                    </div>

                    <div class="fields-grid">
                        <el-form-item label="Nombre completo" prop="name" :error="serverErrors.name">
                            <el-input v-model="form.name" placeholder="Ej. Ana López Martínez" maxlength="120" />
                        </el-form-item>

                        <el-form-item
                            label="Número de empleado"
                            prop="employee_number"
                            :error="serverErrors.employee_number"
                        >
                            <el-input v-model="form.employee_number" placeholder="Ej. EMP-0001" maxlength="30" />
                        </el-form-item>

                        <el-form-item label="Fecha de ingreso" prop="hire_date" :error="serverErrors.hire_date">
                            <el-date-picker
                                v-model="form.hire_date"
                                type="date"
                                format="DD/MM/YYYY"
                                value-format="YYYY-MM-DD"
                                placeholder="Selecciona la fecha"
                                class="field-control"
                            />
                        </el-form-item>

                        <el-form-item label="Puesto" prop="position" :error="serverErrors.position">
                            <el-input v-model="form.position" placeholder="Ej. Analista de sistemas" maxlength="120" />
                        </el-form-item>

                        <el-form-item label="Horario" prop="schedule_id" :error="serverErrors.schedule_id">
                            <el-select
                                v-model="form.schedule_id"
                                placeholder="Selecciona un horario"
                                class="field-control"
                                filterable
                                clearable
                            >
                                <el-option
                                    v-for="schedule in schedules"
                                    :key="schedule.value"
                                    :label="schedule.label"
                                    :value="schedule.value"
                                />
                            </el-select>
                        </el-form-item>

                        <el-form-item label="Estatus" prop="status" :error="serverErrors.status">
                            <el-radio-group v-model="form.status" class="status-group">
                                <el-radio-button value="active">Activo</el-radio-button>
                                <el-radio-button value="inactive">Inactivo</el-radio-button>
                            </el-radio-group>
                        </el-form-item>
                    </div>
                </div>
            </section>

            <section class="section-card">
                <header class="section-head section-head--row">
                    <div>
                        <p class="section-title">Acceso al sistema</p>
                        <p class="section-hint">
                            Actívalo para que el usuario inicie sesión con correo y contraseña.
                        </p>
                    </div>

                    <div class="access-toggle">
                        <span class="access-toggle__state" :class="{ 'access-toggle__state--on': form.has_system_access }">
                            {{ form.has_system_access ? 'Habilitado' : 'Deshabilitado' }}
                        </span>
                        <el-switch v-model="form.has_system_access" size="large" />
                    </div>
                </header>

                <div v-if="form.has_system_access" class="fields-grid">
                    <el-form-item label="Correo electrónico" prop="email" :error="serverErrors.email">
                        <el-input v-model="form.email" placeholder="usuario@empresa.com" autocomplete="off" />
                    </el-form-item>

                    <el-form-item label="Rol en el sistema" prop="role_id" :error="serverErrors.role_id">
                        <el-select v-model="form.role_id" placeholder="Selecciona un rol" class="field-control">
                            <el-option
                                v-for="role in roles"
                                :key="role.value"
                                :label="role.label"
                                :value="role.value"
                            />
                        </el-select>
                    </el-form-item>

                    <el-form-item label="Contraseña" class="fields-grid__full">
                        <div class="password-note">
                            <el-icon :size="18"><Lock /></el-icon>
                            <div>
                                <p class="password-note__title">
                                    {{ isEditing ? 'La contraseña se conserva' : 'Contraseña automática' }}
                                </p>
                                <p class="password-note__text">
                                    {{
                                        isEditing
                                            ? 'Si el usuario ya tenía acceso, conserva su contraseña actual. Si apenas se habilita, el sistema generará una temporal.'
                                            : 'Al guardar se generará una contraseña temporal que verás una sola vez para compartirla.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </el-form-item>
                </div>

                <div v-else class="access-off">
                    <el-icon :size="20"><Lock /></el-icon>
                    <div>
                        <p class="access-off__title">Sin acceso al sistema</p>
                        <p class="access-off__text">
                            El empleado quedará en el directorio del personal, pero no podrá iniciar sesión.
                        </p>
                    </div>
                </div>
            </section>
        </el-form>

        <template #footer>
            <el-button @click="close">Cancelar</el-button>
            <el-button type="primary" :loading="submitting" @click="submit">
                {{ isEditing ? 'Guardar cambios' : 'Crear usuario' }}
            </el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.user-form {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.section-card {
    padding: 16px 18px;
    border: 1px solid #eef2f7;
    border-radius: 16px;
    background: #fff;
}

.section-card:first-child {
    background: #f8fafc;
}

.section-head {
    margin-bottom: 14px;
}

.section-head--row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.section-title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 650;
    color: #0f172a;
}

.section-hint {
    margin: 2px 0 0;
    font-size: 0.76rem;
    line-height: 1.5;
    color: #94a3b8;
}

.identity-grid {
    display: grid;
    grid-template-columns: 160px minmax(0, 1fr);
    gap: 8px 24px;
}

.photo-field {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    text-align: center;
}

.photo-frame {
    display: inline-flex;
    padding: 5px;
    border-radius: 24px;
    background: linear-gradient(160deg, #eef2ff, #e0e7ff);
    box-shadow: 0 12px 24px -20px rgba(79, 70, 229, 0.7);
}

.photo-avatar {
    background: #e0e7ff;
    font-size: 1.7rem;
    font-weight: 600;
    color: #4338ca;
    border-radius: 20px;
}

.photo-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 4px;
}

.photo-hint {
    margin: 0;
    font-size: 0.68rem;
    color: #a8b3c4;
}

.photo-input {
    display: none;
}

.fields-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 20px;
}

.fields-grid__full {
    grid-column: 1 / -1;
}

.field-control {
    width: 100%;
}

.status-group {
    display: flex;
    width: 100%;
}

.status-group :deep(.el-radio-button) {
    flex: 1;
}

.status-group :deep(.el-radio-button__inner) {
    width: 100%;
}

.access-toggle {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
}

.access-toggle__state {
    font-size: 0.74rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    color: #94a3b8;
}

.access-toggle__state--on {
    color: #059669;
}

.password-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 12px;
    background: #eef2ff;
    color: #4338ca;
}

.password-note__title {
    margin: 0;
    font-size: 0.82rem;
    font-weight: 650;
}

.password-note__text {
    margin: 2px 0 0;
    font-size: 0.76rem;
    line-height: 1.5;
    color: #6366f1;
}

.access-off {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 14px 16px;
    border: 1px dashed #dbe1ec;
    border-radius: 12px;
    background: #f8fafc;
    color: #64748b;
}

.access-off__title {
    margin: 0;
    font-size: 0.82rem;
    font-weight: 650;
    color: #475569;
}

.access-off__text {
    margin: 2px 0 0;
    font-size: 0.76rem;
    line-height: 1.5;
    color: #94a3b8;
}

.user-form :deep(.el-form-item__label) {
    font-size: 0.82rem;
    font-weight: 500;
    color: #475569;
}

.user-form :deep(.el-form-item) {
    margin-bottom: 16px;
}

.user-form :deep(.el-select),
.user-form :deep(.el-date-editor.el-input) {
    width: 100%;
}

:global(.user-dialog) {
    display: flex;
    flex-direction: column;
    max-height: 92vh;
}

:global(.user-dialog .el-dialog__body) {
    overflow-y: auto;
}

@media (max-width: 720px) {
    .identity-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .photo-field {
        padding-bottom: 8px;
    }

    .fields-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
