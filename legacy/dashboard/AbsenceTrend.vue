<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Chart from 'chart.js/auto';
import { TrendCharts } from '@element-plus/icons-vue';

const props = defineProps({
    /** Un elemento por día, del más antiguo al más reciente. */
    days: {
        type: Array,
        default: () => [],
    },
    /** Personas activas: base del índice de ausentismo. */
    activeUsers: {
        type: Number,
        default: 0,
    },
});

const RANGES = [7, 14, 30];

const FILTERS = [
    { value: 'all', label: 'Faltas', tone: 'slate' },
    { value: 'justified', label: 'Justificadas', tone: 'amber' },
    { value: 'unjustified', label: 'Injustificadas', tone: 'rose' },
];

const COLORS = {
    justified: { line: '#f59e0b', fill: 'rgba(245, 158, 11, 0.12)' },
    unjustified: { line: '#f43f5e', fill: 'rgba(244, 63, 94, 0.10)' },
};

const range = ref(7);
const filter = ref('all');
const canvas = ref(null);

let chart = null;

const visibleDays = computed(() => props.days.slice(-range.value));

const totals = computed(() =>
    visibleDays.value.reduce(
        (accumulated, day) => ({
            justified: accumulated.justified + (day.justified ?? 0),
            unjustified: accumulated.unjustified + (day.unjustified ?? 0),
            pending: accumulated.pending + (day.pending ?? 0),
            total: accumulated.total + (day.total ?? 0),
        }),
        { justified: 0, unjustified: 0, pending: 0, total: 0 },
    ),
);

/**
 * Faltas por cada cien asistencias esperadas en el rango visible.
 * Es una estimación: no descuenta descansos, vacaciones ni días festivos.
 */
const absenceRate = computed(() => {
    const capacity = props.activeUsers * range.value;

    return capacity > 0 ? ((totals.value.total / capacity) * 100).toFixed(1) : '0.0';
});

const countFor = (value) => (value === 'all' ? totals.value.total : (totals.value[value] ?? 0));

const daySeries = (key) => visibleDays.value.map((day) => day[key] ?? 0);

const lineDataset = (key, label) => ({
    label,
    data: daySeries(key),
    borderColor: COLORS[key].line,
    backgroundColor: COLORS[key].fill,
    borderWidth: 2,
    fill: true,
    tension: 0.35,
    pointRadius: 3,
    pointHoverRadius: 5,
    pointBackgroundColor: '#ffffff',
    pointBorderColor: COLORS[key].line,
    pointBorderWidth: 2,
});

const chartData = () => {
    const datasets = [];

    if (filter.value !== 'unjustified') {
        datasets.push(lineDataset('justified', 'Justificadas'));
    }

    if (filter.value !== 'justified') {
        datasets.push(lineDataset('unjustified', 'Injustificadas'));
    }

    return {
        labels: visibleDays.value.map((day) => day.label),
        datasets,
    };
};

const chartOptions = () => ({
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 220 },
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: 'rgba(15, 23, 42, 0.92)',
            padding: 10,
            cornerRadius: 10,
            usePointStyle: true,
            boxWidth: 8,
            boxHeight: 8,
            callbacks: {
                title: (items) => visibleDays.value[items[0]?.dataIndex]?.title ?? '',
                label: (item) => {
                    const count = item.parsed.y;

                    return `${item.dataset.label}: ${count} ${count === 1 ? 'falta' : 'faltas'}`;
                },
            },
        },
    },
    scales: {
        x: {
            grid: { display: false },
            border: { display: false },
            ticks: {
                color: '#94a3b8',
                font: { size: 11 },
                maxRotation: 0,
                autoSkip: true,
                maxTicksLimit: range.value === 30 ? 10 : 14,
            },
        },
        y: {
            beginAtZero: true,
            suggestedMax: 2,
            grid: { color: 'rgba(148, 163, 184, 0.18)' },
            border: { display: false },
            ticks: { color: '#94a3b8', font: { size: 11 }, precision: 0 },
        },
    },
});

onMounted(() => {
    if (!canvas.value) {
        return;
    }

    chart = new Chart(canvas.value, {
        type: 'line',
        data: chartData(),
        options: chartOptions(),
    });
});

watch([visibleDays, filter], () => {
    if (!chart) {
        return;
    }

    chart.data = chartData();
    chart.options = chartOptions();
    chart.update();
});

onBeforeUnmount(() => {
    chart?.destroy();
    chart = null;
});
</script>

<template>
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:rounded-3xl sm:p-6">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                        <el-icon :size="16"><TrendCharts /></el-icon>
                    </span>

                    <h2 class="text-sm font-semibold text-slate-900">Tendencia de faltas</h2>
                </div>

                <p class="mt-2 text-xs text-slate-500">
                    Últimos {{ range }} días · {{ activeUsers }}
                    {{ activeUsers === 1 ? 'persona activa' : 'personas activas' }}
                </p>
            </div>

            <div class="flex items-center gap-1 rounded-full bg-slate-100 p-1">
                <button
                    v-for="option in RANGES"
                    :key="option"
                    type="button"
                    class="rounded-full px-2.5 py-1 text-[0.7rem] font-semibold transition"
                    :class="
                        range === option
                            ? 'bg-white text-slate-900 shadow-sm'
                            : 'text-slate-500 hover:text-slate-700'
                    "
                    @click="range = option"
                >
                    {{ option }} días
                </button>
            </div>
        </header>

        <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
            <button
                v-for="item in FILTERS"
                :key="item.value"
                type="button"
                :aria-pressed="filter === item.value"
                :title="`Ver el total de ${item.label.toLowerCase()}`"
                class="rounded-xl border px-3 py-2 text-left transition"
                :class="
                    filter === item.value
                        ? 'border-slate-300 bg-slate-50 shadow-sm'
                        : 'border-slate-200 bg-white hover:border-slate-300'
                "
                @click="filter = item.value"
            >
                <span
                    class="flex items-center gap-1.5 text-[0.66rem] font-semibold uppercase tracking-[0.1em] text-slate-400"
                >
                    <span
                        v-if="item.tone !== 'slate'"
                        class="size-1.5 rounded-full"
                        :class="item.tone === 'amber' ? 'bg-amber-500' : 'bg-rose-500'"
                    />
                    {{ item.label }}
                </span>

                <span class="mt-1 block text-2xl font-semibold leading-none tracking-tight text-slate-900">
                    {{ countFor(item.value) }}
                </span>
            </button>

            <div
                class="rounded-xl border border-slate-200 bg-slate-100 px-3 py-2"
                title="Faltas del rango entre las asistencias esperadas (personas activas × días)"
            >
                <span class="text-[0.66rem] font-semibold uppercase tracking-[0.1em] text-slate-500">
                    Ausentismo
                </span>

                <span class="mt-1 block text-2xl font-semibold leading-none tracking-tight text-indigo-600">
                    {{ absenceRate }}<span class="text-sm font-semibold">%</span>
                </span>
            </div>
        </div>

        <div class="mt-4 h-52 sm:h-64">
            <canvas ref="canvas" role="img" aria-label="Tendencia de faltas justificadas e injustificadas" />
        </div>

        <p class="mt-2 text-[0.7rem] leading-relaxed text-slate-400">
            <template v-if="totals.total === 0">
                Sin faltas registradas en los últimos {{ range }} días.
            </template>
            <template v-else>
                <template v-if="totals.pending > 0">
                    Incluye {{ totals.pending }} {{ totals.pending === 1 ? 'falta' : 'faltas' }} por justificar.
                </template>
                El índice es una estimación sobre {{ activeUsers }} personas activas.
            </template>
        </p>
    </section>
</template>
