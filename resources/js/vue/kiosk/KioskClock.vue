<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    Aim,
    ArrowLeft,
    ArrowRight,
    CircleCheck,
    Clock,
    CoffeeCup,
    Delete,
    Loading,
    SwitchButton,
    Timer,
} from '@element-plus/icons-vue';

import { sendJson } from '../attendance/api';
import LocationBadge from './LocationBadge.vue';

const props = defineProps({
    identifyUrl: {
        type: String,
        required: true,
    },
    storeUrl: {
        type: String,
        required: true,
    },
    todayLabel: {
        type: String,
        default: '',
    },
});

/** Íconos y etiquetas de los cuatro registros del día. */
const STEP_META = {
    check_in: { label: 'Entrada', icon: Timer },
    meal_out: { label: 'Salida a comer', icon: CoffeeCup },
    meal_in: { label: 'Regreso de comida', icon: ArrowLeft },
    check_out: { label: 'Salida de jornada', icon: SwitchButton },
};

const DIGITS = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

/** Segundos que el kiosco muestra el resultado antes de limpiarse solo. */
const RESET_SECONDS = 15;
const MAX_CODE_LENGTH = 15;

const phase = ref('identify');
const code = ref('');
const employee = ref(null);
const record = ref({});
const steps = ref([]);
const actions = ref([]);
const nextAction = ref(null);

const identifying = ref(false);
const saving = ref(null);
const error = ref(null);
const successMessage = ref('');
const locationSaved = ref(false);
const countdown = ref(0);

const location = ref(null);
const locationStatus = ref('idle');
/** Estado del permiso de ubicación según el navegador: prompt | granted | denied. */
const permissionState = ref('unknown');

const codeInput = ref(null);
let countdownTimer = null;

const employeeName = computed(() => employee.value?.name ?? '');
const employeeInitials = computed(() => employee.value?.initials ?? '');
const employeeNumber = computed(() => String(employee.value?.employee_number ?? code.value));
const employeePosition = computed(() => employee.value?.position ?? null);

const scheduleLabel = computed(() => {
    const schedule = employee.value?.schedule;

    if (!schedule?.name) {
        return 'Sin horario asignado';
    }

    if (schedule.is_working_day === false) {
        return `${schedule.name} · Día de descanso`;
    }

    return schedule.time_range ? `${schedule.name} · ${schedule.time_range}` : schedule.name;
});

/**
 * Estado de la ubicación del dispositivo: nunca bloquea el registro, pero se
 * insiste hasta que el empleado acepte compartirla. El texto es corto porque
 * vive en una píldora dentro de la tarjeta, no en un bloque aparte.
 */
const locationLabel = computed(() => {
    switch (locationStatus.value) {
        case 'asking':
            return 'Ubicando…';
        case 'ready':
            return 'Ubicación lista';
        case 'blocked':
        case 'denied':
            return 'Ubicación bloqueada';
        case 'error':
            return 'Sin ubicación';
        case 'unsupported':
            return 'Sin GPS';
        default:
            return 'Ubicación pendiente';
    }
});

/**
 * Los navegadores no vuelven a mostrar el diálogo de permiso cuando ya se
 * negó: si eso pasa, se explica cómo reactivarlo en el propio navegador.
 * Solo aparece cuando hay algo que corregir, como aviso flotante arriba.
 */
const locationHint = computed(() => {
    if (['blocked', 'denied'].includes(locationStatus.value)) {
        return 'Toca el candado de la barra de direcciones, permite la ubicación y se activará sola. Puedes registrar tu asistencia igual.';
    }

    if (locationStatus.value === 'error') {
        return 'No se pudo obtener la ubicación. Puedes registrar tu asistencia igual o tocar el indicador para reintentar.';
    }

    return '';
});

const canRetryLocation = computed(() =>
    ['blocked', 'denied', 'error', 'idle'].includes(locationStatus.value),
);

/** El aviso de ubicación se puede cerrar y reaparece si el estado cambia. */
const hintDismissed = ref(false);
const showLocationHint = computed(() => Boolean(locationHint.value) && !hintDismissed.value);

watch(locationStatus, () => {
    hintDismissed.value = false;
});

/** El teclado numérico solo envía cuando hay dígitos y no hay una consulta en curso. */
const canSubmitCode = computed(
    () => phase.value === 'identify' && code.value.trim().length > 0 && !identifying.value,
);

const alreadyRegistered = computed(() => phase.value === 'done');
const remainingLabel = computed(() =>
    countdown.value > 0 ? `Esta pantalla se reinicia en ${countdown.value} s` : '',
);

function stepIcon(key) {
    return STEP_META[key]?.icon ?? Clock;
}

function stepLabel(step) {
    return STEP_META[step.key]?.label ?? step.label;
}

function messageFor(response, fallback) {
    if (response.status === 419) {
        return 'La pantalla estuvo abierta demasiado tiempo. Recarga la página para continuar.';
    }

    if (response.status === 429) {
        return 'Demasiados intentos seguidos. Espera un momento e inténtalo otra vez.';
    }

    const validation = Object.values(response.data?.errors ?? {})[0]?.[0];

    return response.data?.message ?? validation ?? fallback;
}

function pressKey(digit) {
    if (code.value.length >= MAX_CODE_LENGTH) {
        return;
    }

    error.value = null;
    code.value += digit;
}

function removeKey() {
    error.value = null;
    code.value = code.value.slice(0, -1);
}

function applyState(data) {
    employee.value = data?.employee ?? employee.value;
    record.value = data?.record ?? {};
    steps.value = data?.steps ?? [];
    actions.value = data?.actions ?? [];
    nextAction.value = data?.next_action ?? null;
}

/**
 * Lee el permiso real de ubicación del navegador. Mientras esté en «prompt» el
 * navegador sí muestra el diálogo; si ya está en «denied» lo bloquea sin
 * preguntar, y si pasa a «granted» se pide la posición otra vez sin tocar nada.
 */
async function refreshPermissionState() {
    if (!navigator.permissions?.query) {
        return permissionState.value;
    }

    try {
        const status = await navigator.permissions.query({ name: 'geolocation' });

        permissionState.value = status.state;
        status.onchange = () => {
            permissionState.value = status.state;

            if (status.state === 'granted' && locationStatus.value !== 'ready') {
                requestLocation();
            }
        };

        return status.state;
    } catch (permissionError) {
        return permissionState.value;
    }
}

/**
 * La ubicación es opcional: si el empleado la niega, el registro continúa y
 * aquí queda el botón para volver a pedirla.
 */
async function requestLocation() {
    if (!('geolocation' in navigator)) {
        locationStatus.value = 'unsupported';

        return;
    }

    if (locationStatus.value === 'asking') {
        return;
    }

    if ((await refreshPermissionState()) === 'denied') {
        locationStatus.value = 'blocked';

        return;
    }

    locationStatus.value = 'asking';
    location.value = null;

    navigator.geolocation.getCurrentPosition(
        (position) => {
            location.value = {
                lat: Number(position.coords.latitude.toFixed(7)),
                lng: Number(position.coords.longitude.toFixed(7)),
                accuracy: Math.round(position.coords.accuracy),
            };
            locationStatus.value = 'ready';
        },
        (positionError) => {
            if (positionError?.code === 1) {
                locationStatus.value = 'blocked';
                refreshPermissionState();

                return;
            }

            locationStatus.value = 'error';
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    );
}

async function submitCode() {
    if (!canSubmitCode.value) {
        return;
    }

    identifying.value = true;
    error.value = null;

    try {
        const response = await sendJson(props.identifyUrl, { employee_number: code.value.trim() });

        if (!response.ok) {
            error.value = messageFor(response, 'No encontramos un empleado activo con ese código.');

            return;
        }

        applyState(response.data);
        phase.value = 'confirm';

        if (locationStatus.value !== 'ready') {
            requestLocation();
        }
    } catch (requestError) {
        error.value = 'No se pudo conectar con el servidor. Revisa la red e inténtalo de nuevo.';
    } finally {
        identifying.value = false;
    }
}

async function register(event) {
    saving.value = event;
    error.value = null;

    try {
        const response = await sendJson(props.storeUrl, {
            employee_number: code.value.trim(),
            event,
            location: location.value ?? undefined,
        });

        if (!response.ok) {
            error.value = messageFor(response, 'No se pudo guardar el registro.');

            // La validación del servidor puede haber recargado el estado del día.
            if (response.status === 422) {
                location.value = null;
                locationStatus.value = 'idle';
            }

            return;
        }

        applyState(response.data);
        successMessage.value = response.data?.message ?? 'Registro guardado.';
        locationSaved.value = Boolean(response.data?.location_saved);
        phase.value = 'done';
        startCountdown();
    } catch (requestError) {
        error.value = 'No se pudo conectar con el servidor. Revisa la red e inténtalo de nuevo.';
    } finally {
        saving.value = null;
    }
}

function startCountdown() {
    stopCountdown();
    countdown.value = RESET_SECONDS;

    countdownTimer = window.setInterval(() => {
        countdown.value -= 1;

        if (countdown.value <= 0) {
            reset();
        }
    }, 1000);
}

function stopCountdown() {
    if (countdownTimer !== null) {
        window.clearInterval(countdownTimer);
        countdownTimer = null;
    }

    countdown.value = 0;
}

/** Deja el kiosco listo para el siguiente empleado. */
function reset() {
    stopCountdown();
    phase.value = 'identify';
    code.value = '';
    employee.value = null;
    record.value = {};
    steps.value = [];
    actions.value = [];
    nextAction.value = null;
    error.value = null;
    successMessage.value = '';
    locationSaved.value = false;
    saving.value = null;
    identifying.value = false;

    // La ubicación del dispositivo sigue siendo la misma: solo se renueva si falló.
    if (locationStatus.value !== 'ready') {
        requestLocation();
    }
}

function cancel() {
    reset();
}

onMounted(() => {
    requestLocation();
});

onBeforeUnmount(() => {
    stopCountdown();
});
</script>

<template>
    <div class="flex h-full min-h-0 w-full flex-col">
        <!-- Avisos flotantes: no empujan el teclado ni los botones. -->
        <div class="pointer-events-none fixed inset-x-0 top-3 z-50 flex flex-col items-center gap-2 px-4">
            <div
                v-if="error"
                class="pointer-events-auto flex max-w-[min(94vw,34rem)] items-start gap-3 rounded-2xl border border-rose-400/40 bg-rose-950/90 px-4 py-3 text-sm font-medium text-rose-100 shadow-2xl shadow-rose-950/40 backdrop-blur-md"
                role="alert"
                aria-live="polite"
            >
                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-rose-400"></span>
                <p class="min-w-0">{{ error }}</p>

                <button
                    type="button"
                    class="ml-auto shrink-0 rounded-lg px-2 py-0.5 text-xs font-semibold text-rose-200/80 transition hover:bg-rose-500/20 hover:text-white"
                    @click="error = null"
                >
                    Cerrar
                </button>
            </div>

            <div
                v-if="showLocationHint"
                class="pointer-events-auto flex max-w-[min(94vw,34rem)] items-start gap-2.5 rounded-2xl border border-amber-300/40 bg-amber-950/90 px-4 py-2.5 text-xs font-medium text-amber-50 shadow-2xl shadow-amber-950/40 backdrop-blur-md sm:text-sm"
                role="status"
                aria-live="polite"
            >
                <el-icon :size="15" class="mt-0.5 shrink-0"><Aim /></el-icon>
                <p class="min-w-0">{{ locationHint }}</p>

                <button
                    type="button"
                    class="ml-auto shrink-0 rounded-lg px-2 py-0.5 text-xs font-semibold text-amber-200/80 transition hover:bg-amber-500/20 hover:text-white"
                    @click="hintDismissed = true"
                >
                    Cerrar
                </button>
            </div>
        </div>

        <!-- Paso 1: número de empleado. -->
        <section
            v-if="phase === 'identify'"
            class="mx-auto my-auto flex max-h-full w-full max-w-lg flex-col gap-3 overflow-y-auto rounded-[28px] border border-white/10 bg-white/[0.055] p-4 shadow-[0_40px_80px_-60px_rgba(0,0,0,0.9)] backdrop-blur-xl sm:gap-4 sm:p-6"
        >
            <div class="flex shrink-0 items-center justify-between gap-3">
                <p
                    v-if="todayLabel"
                    class="hidden truncate text-[0.6rem] font-semibold tracking-[0.18em] text-slate-500 uppercase sm:block"
                >
                    {{ todayLabel }}
                </p>

                <LocationBadge
                    :status="locationStatus"
                    :label="locationLabel"
                    :can-retry="canRetryLocation"
                    @retry="requestLocation"
                />
            </div>

            <header class="shrink-0 text-center">
                <h1 class="text-xl font-semibold tracking-tight text-white sm:text-2xl">
                    Registra tu asistencia
                </h1>
                <p class="mt-1 text-xs text-slate-400 sm:text-sm">
                    Escribe tu número de empleado con el teclado de la pantalla.
                </p>
            </header>

            <div class="shrink-0">
                <label for="kiosk-code" class="sr-only">Número de empleado</label>

                <input
                    id="kiosk-code"
                    ref="codeInput"
                    v-model="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    :maxlength="MAX_CODE_LENGTH"
                    placeholder="0000"
                    class="w-full rounded-2xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-center text-2xl font-bold tracking-[0.35em] text-white tabular-nums transition outline-none placeholder:text-slate-600 focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-400/35 sm:text-[2rem]"
                    @keyup.enter="submitCode"
                >
            </div>

            <div class="grid shrink-0 auto-rows-[clamp(3.25rem,9vh,5rem)] grid-cols-3 gap-2 sm:gap-3">
                <button
                    v-for="digit in DIGITS"
                    :key="digit"
                    type="button"
                    class="flex h-full items-center justify-center rounded-2xl border border-white/10 bg-white/[0.06] text-xl font-semibold text-white tabular-nums transition hover:bg-white/[0.12] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 active:scale-[0.97] sm:text-2xl"
                    @click="pressKey(digit)"
                >
                    {{ digit }}
                </button>

                <button
                    type="button"
                    class="flex h-full items-center justify-center rounded-2xl border border-white/10 bg-white/[0.03] text-slate-300 transition hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 active:scale-[0.97]"
                    aria-label="Borrar último dígito"
                    @click="removeKey"
                >
                    <el-icon :size="22"><Delete /></el-icon>
                </button>

                <button
                    type="button"
                    class="col-span-2 flex h-full items-center justify-center rounded-2xl border border-white/10 bg-white/[0.06] text-xl font-semibold text-white tabular-nums transition hover:bg-white/[0.12] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 active:scale-[0.97] sm:text-2xl"
                    @click="pressKey('0')"
                >
                    0
                </button>
            </div>

            <button
                type="button"
                class="flex min-h-[clamp(3.25rem,7vh,3.75rem)] w-full items-center justify-center gap-2.5 rounded-2xl bg-gradient-to-br from-indigo-500 via-indigo-600 to-violet-600 px-5 text-base font-semibold text-white shadow-lg shadow-indigo-950/60 ring-1 ring-inset ring-white/20 transition hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-300 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-45"
                :disabled="!canSubmitCode"
                @click="submitCode"
            >
                <template v-if="identifying">
                    <el-icon :size="20" class="is-loading"><Loading /></el-icon>
                    Buscando…
                </template>
                <template v-else>
                    Continuar
                    <el-icon :size="18"><ArrowRight /></el-icon>
                </template>
            </button>
        </section>

        <!-- Paso 2: qué registrar hoy. -->
        <section
            v-else-if="phase === 'confirm'"
            class="mx-auto my-auto flex max-h-full w-full max-w-xl flex-col gap-3 overflow-y-auto rounded-[28px] border border-white/10 bg-white/[0.055] p-4 shadow-[0_40px_80px_-60px_rgba(0,0,0,0.9)] backdrop-blur-xl sm:gap-4 sm:p-6"
        >
            <div class="flex shrink-0 items-center justify-between gap-3">
                <p
                    v-if="todayLabel"
                    class="hidden truncate text-[0.6rem] font-semibold tracking-[0.18em] text-slate-500 uppercase sm:block"
                >
                    {{ todayLabel }}
                </p>

                <LocationBadge
                    :status="locationStatus"
                    :label="locationLabel"
                    :can-retry="canRetryLocation"
                    @retry="requestLocation"
                />
            </div>

            <header class="flex shrink-0 items-center gap-3">
                <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-br from-indigo-400/90 via-indigo-500 to-violet-600 text-base font-bold text-white ring-1 ring-inset ring-white/20">
                    <img
                        v-if="employee?.photo_url"
                        :src="employee.photo_url"
                        :alt="employeeName"
                        class="size-full object-cover"
                    >
                    <span v-else>{{ employeeInitials }}</span>
                </span>

                <div class="min-w-0">
                    <p class="text-[0.6rem] font-semibold tracking-[0.24em] text-indigo-300/80 uppercase">
                        Código {{ employeeNumber }}
                    </p>
                    <h2 class="truncate text-lg font-semibold tracking-tight text-white sm:text-xl">
                        {{ employeeName }}
                    </h2>
                    <p class="truncate text-xs text-slate-400">
                        {{ employeePosition ?? scheduleLabel }}
                    </p>
                </div>
            </header>

            <ol class="flex shrink-0 flex-col gap-1 rounded-2xl border border-white/10 bg-slate-950/40 p-1.5">
                <li
                    v-for="step in steps"
                    :key="step.key"
                    class="flex items-center gap-3 rounded-xl px-3 py-1.5"
                    :class="{
                        'bg-emerald-500/10': step.time,
                        'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/30': !step.time && step.key === nextAction,
                    }"
                >
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-lg"
                        :class="step.time ? 'bg-emerald-500/15 text-emerald-300' : 'bg-white/5 text-slate-500'"
                    >
                        <el-icon :size="14">
                            <CircleCheck v-if="step.time" />
                            <component :is="stepIcon(step.key)" v-else />
                        </el-icon>
                    </span>

                    <span
                        class="min-w-0 flex-1 truncate text-sm font-medium"
                        :class="step.time ? 'text-white' : 'text-slate-400'"
                    >
                        {{ stepLabel(step) }}
                    </span>

                    <span
                        class="shrink-0 text-sm font-semibold tabular-nums"
                        :class="step.time ? 'text-emerald-300' : 'text-slate-600'"
                    >
                        {{ step.time ?? '—' }}
                    </span>
                </li>
            </ol>

            <div v-if="actions.length" class="flex shrink-0 flex-col gap-2">
                <button
                    v-for="(action, index) in actions"
                    :key="action.value"
                    type="button"
                    class="flex min-h-[clamp(3.25rem,7.5vh,4.5rem)] items-center gap-3 rounded-2xl border px-3.5 py-2.5 text-left transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        index === 0
                            ? 'border-indigo-400/40 bg-gradient-to-br from-indigo-500/95 via-indigo-600 to-violet-600 text-white shadow-xl shadow-indigo-950/50 hover:brightness-110'
                            : 'border-white/10 bg-white/[0.05] text-white hover:bg-white/10'
                    "
                    :disabled="saving !== null"
                    @click="register(action.value)"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl"
                        :class="index === 0 ? 'bg-white/20 text-white' : 'bg-white/5 text-slate-300'"
                    >
                        <el-icon :size="18">
                            <Loading v-if="saving === action.value" class="is-loading" />
                            <component :is="stepIcon(action.value)" v-else />
                        </el-icon>
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="block text-[0.95rem] leading-tight font-semibold tracking-tight sm:text-base">
                            {{ action.label }}
                        </span>
                        <span
                            class="block text-xs leading-tight"
                            :class="index === 0 ? 'text-indigo-100/90' : 'text-slate-400'"
                        >
                            {{ action.description }}
                        </span>
                    </span>
                </button>
            </div>

            <div
                v-else
                class="flex items-start gap-3 rounded-2xl border border-emerald-400/30 bg-emerald-500/10 px-4 py-3.5 text-emerald-100"
            >
                <el-icon :size="18" class="mt-0.5 shrink-0"><CircleCheck /></el-icon>
                <div class="min-w-0">
                    <p class="text-sm font-semibold">Jornada completada</p>
                    <p class="text-xs text-emerald-200/80">
                        Cerraste el día a las {{ record.check_out ?? '—' }}. Nos vemos mañana.
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 justify-center border-t border-white/10 pt-2.5">
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-xs font-semibold text-slate-300 transition hover:bg-white/10 hover:text-white"
                    @click="cancel"
                >
                    <el-icon :size="13"><ArrowLeft /></el-icon>
                    Buscar a otra persona
                </button>
            </div>
        </section>

        <!-- Paso 3: confirmación. -->
        <section
            v-else
            class="mx-auto my-auto flex max-h-full w-full max-w-xl flex-col items-center gap-3 overflow-y-auto rounded-[28px] border border-emerald-400/25 bg-emerald-500/[0.08] p-5 text-center shadow-[0_40px_80px_-60px_rgba(0,0,0,0.9)] backdrop-blur-xl sm:gap-4 sm:p-6"
        >
            <div class="flex w-full shrink-0 items-center justify-between gap-3">
                <p
                    v-if="todayLabel"
                    class="hidden truncate text-[0.6rem] font-semibold tracking-[0.18em] text-emerald-200/70 uppercase sm:block"
                >
                    {{ todayLabel }}
                </p>

                <LocationBadge
                    :status="locationStatus"
                    :label="locationLabel"
                    :can-retry="canRetryLocation"
                    @retry="requestLocation"
                />
            </div>

            <span class="flex size-14 shrink-0 items-center justify-center rounded-full bg-emerald-500/20 text-emerald-300 ring-1 ring-inset ring-emerald-400/40">
                <el-icon :size="30"><CircleCheck /></el-icon>
            </span>

            <div class="shrink-0 space-y-1">
                <h2 class="text-xl font-semibold tracking-tight text-white sm:text-2xl">{{ employeeName }}</h2>
                <p class="text-sm font-medium text-emerald-200" aria-live="polite">{{ successMessage }}</p>
                <p class="text-xs text-slate-400">
                    {{ locationSaved ? 'Registro guardado con tu ubicación.' : 'Registro guardado sin ubicación.' }}
                </p>
            </div>

            <ol class="flex w-full flex-col gap-1.5 rounded-2xl border border-white/10 bg-slate-950/40 p-1.5">
                <li
                    v-for="step in steps"
                    :key="step.key"
                    class="flex items-center gap-3 rounded-xl px-3 py-2"
                >
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-lg"
                        :class="step.time ? 'bg-emerald-500/15 text-emerald-300' : 'bg-white/5 text-slate-600'"
                    >
                        <el-icon :size="14">
                            <CircleCheck v-if="step.time" />
                            <component :is="stepIcon(step.key)" v-else />
                        </el-icon>
                    </span>

                    <span
                        class="min-w-0 flex-1 truncate text-sm font-medium"
                        :class="step.time ? 'text-white' : 'text-slate-500'"
                    >
                        {{ stepLabel(step) }}
                    </span>

                    <span
                        class="shrink-0 text-sm font-semibold tabular-nums"
                        :class="step.time ? 'text-emerald-300' : 'text-slate-600'"
                    >
                        {{ step.time ?? '—' }}
                    </span>
                </li>
            </ol>

            <button
                type="button"
                class="w-full rounded-2xl bg-white/10 px-4 py-3.5 text-sm font-semibold text-white transition hover:bg-white/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-300 active:scale-[0.99]"
                @click="reset"
            >
                Registrar a otra persona
            </button>

            <p v-if="remainingLabel" class="text-xs text-slate-500">{{ remainingLabel }}</p>

            <p v-if="alreadyRegistered" class="sr-only">Registro completado.</p>
        </section>
    </div>
</template>

