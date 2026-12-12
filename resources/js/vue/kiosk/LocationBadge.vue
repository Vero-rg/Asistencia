<script setup>
import { computed } from 'vue';
import { Aim, CircleCheck, Loading } from '@element-plus/icons-vue';

const props = defineProps({
    /** Estado de la ubicación: idle | asking | ready | blocked | denied | error | unsupported. */
    status: {
        type: String,
        default: 'idle',
    },
    /** Texto corto que describe el estado actual. */
    label: {
        type: String,
        default: '',
    },
    /** El empleado puede tocar el indicador para volver a pedir la ubicación. */
    canRetry: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['retry']);

/** Color del indicador: verde listo, ámbar mientras llega y rojo si falló. */
const toneClass = computed(() => {
    if (props.status === 'ready') {
        return 'border-emerald-400/40 bg-emerald-500/15 text-emerald-200';
    }

    if (['blocked', 'denied', 'error'].includes(props.status)) {
        return 'border-rose-400/40 bg-rose-500/15 text-rose-200';
    }

    return 'border-white/15 bg-white/[0.06] text-slate-300';
});

const title = computed(() => (props.canRetry ? `${props.label}. Toca para reintentar.` : props.label));
</script>

<template>
    <button
        type="button"
        class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-[0.6rem] font-semibold tracking-[0.12em] uppercase transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-300"
        :class="[toneClass, canRetry ? 'cursor-pointer hover:brightness-125 active:scale-95' : 'cursor-default']"
        :disabled="!canRetry"
        :title="title"
        @click="emit('retry')"
    >
        <el-icon :size="12" :class="{ 'is-loading': status === 'asking' }">
            <Loading v-if="status === 'asking'" />
            <CircleCheck v-else-if="status === 'ready'" />
            <Aim v-else />
        </el-icon>

        <span class="leading-none">{{ label }}</span>
    </button>
</template>
