<script setup>
import { computed } from 'vue';

const props = defineProps({
    /** Trazo del icono: 'edit' | 'trash'. */
    icon: {
        type: String,
        default: 'edit',
    },
    /** Nombre accesible del botón. */
    label: {
        type: String,
        required: true,
    },
    /** Texto del tooltip; si no se indica, se usa `label`. */
    hint: {
        type: String,
        default: '',
    },
    /** 'neutral' para editar, 'danger' para eliminar. */
    tone: {
        type: String,
        default: 'neutral',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['click']);

const isLocked = computed(() => props.disabled || props.loading);
</script>

<template>
    <el-tooltip :content="hint || label" placement="top" :show-after="180" :hide-after="0">
        <span class="icon-action-holder">
            <button
                type="button"
                class="icon-action"
                :class="`icon-action--${tone}`"
                :aria-label="label"
                :disabled="isLocked"
                @click="emit('click', $event)"
            >
                <svg
                    v-if="loading"
                    class="icon-action__spinner"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <circle cx="12" cy="12" r="9" />
                </svg>

                <svg
                    v-else-if="icon === 'trash'"
                    class="icon-action__glyph"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path d="M3 6h18" />
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />
                    <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                    <path d="M10 11v6" />
                    <path d="M14 11v6" />
                </svg>

                <svg v-else class="icon-action__glyph" viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        d="M21.17 6.81a1 1 0 0 0-3.99-3.98L3.84 16.17a2 2 0 0 0-.5.83L2.02 21.35a.5.5 0 0 0 .62.62l4.36-1.32a2 2 0 0 0 .83-.5z"
                    />
                    <path d="m15 5 4 4" />
                </svg>
            </button>
        </span>
    </el-tooltip>
</template>

<style scoped>
.icon-action-holder {
    display: inline-flex;
    align-items: center;
}

.icon-action {
    display: inline-grid;
    place-items: center;
    width: 34px;
    height: 34px;
    padding: 0;
    border: 1px solid transparent;
    border-radius: 11px;
    background-color: transparent;
    color: var(--ios-text-muted);
    cursor: pointer;
    -webkit-tap-highlight-color: transparent;
    transition:
        background-color 0.16s ease,
        border-color 0.16s ease,
        color 0.16s ease,
        transform 0.16s ease;
}

.icon-action__glyph {
    width: 17px;
    height: 17px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.9;
    stroke-linecap: round;
    stroke-linejoin: round;
}

/* Editar: se tiñe del acento al pasar el cursor. */
.icon-action--neutral:hover {
    border-color: var(--ios-line);
    background-color: var(--ios-srf-soft);
    color: var(--ios-tint-strong);
}

.icon-action--danger:hover {
    border-color: var(--ios-danger-line);
    background-color: var(--ios-danger-soft);
    color: var(--ios-danger-text);
}

.icon-action:active {
    transform: scale(0.94);
}

.icon-action:focus-visible {
    outline: none;
    border-color: var(--ios-tint-light);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
    color: var(--ios-tint-strong);
}

.icon-action:disabled {
    opacity: 0.42;
    border-color: transparent;
    background-color: transparent;
    cursor: not-allowed;
    transform: none;
}

.icon-action__spinner {
    width: 15px;
    height: 15px;
    fill: none;
    stroke: currentColor;
    stroke-width: 2.4;
    stroke-linecap: round;
    stroke-dasharray: 42 57;
    animation: icon-action-spin 0.75s linear infinite;
}

@keyframes icon-action-spin {
    to {
        transform: rotate(360deg);
    }
}

/* En pantallas táctiles no hay hover: el icono arranca un poco más visible. */
@media (hover: none) {
    .icon-action {
        color: var(--ios-text-muted);
    }
}

@media (prefers-reduced-motion: reduce) {
    .icon-action {
        transition: none;
    }

    .icon-action:active {
        transform: none;
    }

    .icon-action__spinner {
        animation-duration: 2s;
    }
}
</style>
