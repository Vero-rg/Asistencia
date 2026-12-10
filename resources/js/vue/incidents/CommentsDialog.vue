<script setup>
import { computed, ref, watch } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import { ChatDotRound, Delete } from '@element-plus/icons-vue';

import { errorMessage, sendDelete, sendJson } from './api';

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
    incident: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue', 'updated']);

const TYPE_TONES = {
    retardo: 'amber',
    falta: 'rose',
    permiso_con_goce: 'sky',
    permiso_sin_goce: 'orange',
    vacaciones: 'amber',
    descanso: 'emerald',
    incapacidad_laboral: 'violet',
    incapacidad_general: 'slate',
};

const comments = ref([]);
const body = ref('');
const submitting = ref(false);
const deletingId = ref(null);

const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

const typeTone = computed(() => TYPE_TONES[props.incident?.type] ?? 'slate');

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            comments.value = [...(props.incident?.comments ?? [])];
            body.value = '';
        }
    },
);

async function addComment() {
    const text = body.value.trim();

    if (!text || !props.incident) {
        return;
    }

    submitting.value = true;

    try {
        const response = await sendJson(props.incident.comments_url, 'POST', { body: text });

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo agregar el comentario.'));
            return;
        }

        comments.value = response.data.comments ?? [];
        body.value = '';
        emit('updated', response.data);
        ElMessage.success('Comentario agregado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        submitting.value = false;
    }
}

async function removeComment(comment) {
    try {
        await ElMessageBox.confirm('Se eliminará este comentario.', 'Eliminar comentario', {
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            type: 'warning',
            confirmButtonClass: 'el-button--danger',
        });
    } catch (error) {
        return;
    }

    deletingId.value = comment.id;

    try {
        const response = await sendDelete(comment.delete_url);

        if (!response.ok) {
            ElMessage.error(errorMessage(response, 'No se pudo eliminar el comentario.'));
            return;
        }

        comments.value = response.data.comments ?? [];
        emit('updated', response.data);
        ElMessage.success('Comentario eliminado.');
    } catch (error) {
        ElMessage.error('No se pudo conectar con el servidor.');
    } finally {
        deletingId.value = null;
    }
}
</script>

<template>
    <el-dialog
        v-model="visible"
        title="Comentarios y seguimiento"
        width="min(620px, 94vw)"
        top="6vh"
        :close-on-click-modal="false"
    >
        <div v-if="incident" class="comment-head">
            <el-avatar :size="44" :src="incident.photo_url" class="comment-head__avatar">
                {{ incident.initials }}
            </el-avatar>
            <div class="comment-head__info">
                <p class="comment-head__name">{{ incident.user_name }}</p>
                <p class="comment-head__meta">
                    <span :class="['type-tag', `type-tag--${typeTone}`]">{{ incident.type_label }}</span>
                    <span>{{ incident.weekday_label }} {{ incident.date_label }}</span>
                    <span v-if="incident.minutes_label" class="comment-head__minutes">+{{ incident.minutes_label }}</span>
                </p>
            </div>
        </div>

        <div v-if="comments.length" class="comment-list">
            <article v-for="comment in comments" :key="comment.id" class="comment-item">
                <el-avatar :size="32" class="comment-item__avatar">
                    {{ comment.author_initials }}
                </el-avatar>
                <div class="comment-item__body">
                    <div class="comment-item__head">
                        <span class="comment-item__author">{{ comment.author_name }}</span>
                        <span class="comment-item__date">{{ comment.created_label }}</span>
                        <el-button
                            link
                            type="danger"
                            :icon="Delete"
                            :loading="deletingId === comment.id"
                            class="comment-item__delete"
                            @click="removeComment(comment)"
                        />
                    </div>
                    <p class="comment-item__text">{{ comment.body }}</p>
                </div>
            </article>
        </div>

        <el-empty
            v-else
            :image-size="72"
            description="Todavía no hay comentarios. Agrega el primero para dar seguimiento."
        />

        <div class="comment-composer">
            <el-input
                v-model="body"
                type="textarea"
                :rows="3"
                maxlength="1000"
                show-word-limit
                placeholder="Escribe una nota de seguimiento, justificación o acuerdo con el empleado."
            />
            <div class="comment-composer__actions">
                <el-button
                    type="primary"
                    :icon="ChatDotRound"
                    :loading="submitting"
                    :disabled="!body.trim()"
                    @click="addComment"
                >
                    Agregar comentario
                </el-button>
            </div>
        </div>

        <template #footer>
            <el-button @click="visible = false">Cerrar</el-button>
        </template>
    </el-dialog>
</template>

<style scoped>
.comment-head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 14px;
    background: var(--ios-srf-muted);
}

.comment-head__avatar {
    background: var(--ios-tint-soft-2);
    font-weight: 600;
    color: var(--ios-tint-strong);
}

.comment-head__info {
    min-width: 0;
}

.comment-head__name {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 600;
    color: var(--ios-text);
}

.comment-head__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 4px 0 0;
    font-size: 0.76rem;
    color: var(--ios-text-muted);
}

.comment-head__minutes {
    font-weight: 600;
    color: var(--ios-warning-deep-2);
}

.comment-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
    max-height: 300px;
    margin-top: 16px;
    padding-right: 4px;
    overflow-y: auto;
}

.comment-item {
    display: flex;
    gap: 10px;
    padding: 12px 14px;
    border: 1px solid var(--ios-line-soft);
    border-radius: 12px;
    background: var(--ios-srf-solid);
}

.comment-item__avatar {
    flex-shrink: 0;
    background: var(--ios-tint-soft);
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--ios-tint-strong);
}

.comment-item__body {
    min-width: 0;
    flex: 1;
}

.comment-item__head {
    display: flex;
    align-items: center;
    gap: 8px;
}

.comment-item__author {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--ios-text-deep);
}

.comment-item__date {
    font-size: 0.7rem;
    color: var(--ios-text-faint);
}

.comment-item__delete {
    margin-left: auto;
}

.comment-item__text {
    margin: 6px 0 0;
    font-size: 0.82rem;
    line-height: 1.55;
    color: var(--ios-text-3);
    white-space: pre-line;
}

.comment-composer {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid var(--ios-line-soft);
}

.comment-composer__actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 10px;
}

.type-tag {
    display: inline-flex;
    align-items: center;
    padding: 1px 8px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 600;
}

.type-tag--amber {
    background: var(--ios-warning-soft);
    color: var(--ios-warning-text-2);
}

.type-tag--rose {
    background: var(--ios-danger-soft);
    color: var(--ios-danger-text-2);
}

.type-tag--sky {
    background: var(--ios-info-soft);
    color: var(--ios-info-text);
}

.type-tag--violet {
    background: var(--ios-violet-soft);
    color: var(--ios-violet-deep);
}

.type-tag--orange {
    background: var(--ios-warning-soft-3);
    color: var(--ios-warning-deep-2);
}

.type-tag--teal {
    background: var(--ios-success-soft);
    color: var(--ios-success-deep-2);
}

.type-tag--emerald {
    background: var(--ios-success-soft);
    color: var(--ios-success-text);
}

.type-tag--slate {
    background: var(--ios-srf-soft);
    color: var(--ios-text-3);
}
</style>
