<script setup>
/**
 * Campo aislado de Element Plus para formularios Blade.
 *
 * Mantiene un input oculto con el `name` real, de modo que el formulario
 * nativo sigue enviando los datos sin cambiar el controlador.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';

const props = defineProps({
    type: {
        type: String,
        default: 'select',
        validator: (value) => ['select', 'date'].includes(value),
    },
    name: {
        type: String,
        required: true,
    },
    value: {
        type: [String, Number],
        default: null,
    },
    options: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: '',
    },
    required: {
        type: Boolean,
        default: false,
    },
    accessRequired: {
        type: Boolean,
        default: false,
    },
    clearable: {
        type: Boolean,
        default: true,
    },
    filterable: {
        type: Boolean,
        default: false,
    },
    format: {
        type: String,
        default: 'DD/MM/YYYY',
    },
    valueFormat: {
        type: String,
        default: 'YYYY-MM-DD',
    },
});

const nativeInput = ref(null);
const invalid = ref(false);
const model = ref(normalize(props.value));

let form = null;

function normalize(value) {
    if (value === null || value === undefined) {
        return null;
    }

    const text = String(value).trim();

    return text === '' ? null : text;
}

function labelFor(value) {
    const match = props.options.find((option) => String(option.value) === String(value));

    return match ? String(match.label) : '';
}

/**
 * Vuelca el valor al input oculto y avisa a los scripts de la página
 * (vista previa, validaciones visuales, etc.).
 */
function syncNativeInput() {
    const input = nativeInput.value;

    if (!input) {
        return;
    }

    const current = normalize(model.value);

    input.value = current === null ? '' : current;
    input.dataset.label = current === null ? '' : labelFor(current);

    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

function validateOnSubmit(event) {
    const input = nativeInput.value;

    if (!input || !input.required) {
        return;
    }

    if (normalize(model.value) !== null) {
        return;
    }

    event.preventDefault();
    invalid.value = true;

    ElMessage.warning({
        message: props.placeholder || 'Selecciona una opción para continuar.',
        grouping: true,
    });
}

watch(model, () => {
    invalid.value = false;
    syncNativeInput();
});

watch(
    () => props.value,
    (value) => {
        model.value = normalize(value);
    },
);

onMounted(() => {
    syncNativeInput();

    form = nativeInput.value?.form ?? null;
    form?.addEventListener('submit', validateOnSubmit, true);
});

onBeforeUnmount(() => {
    form?.removeEventListener('submit', validateOnSubmit, true);
});
</script>

<template>
    <div @keydown.enter.prevent>
        <input
            ref="nativeInput"
            type="hidden"
            :name="name"
            :value="model ?? ''"
            :required="required"
            :data-access-required="accessRequired ? '' : null"
        >

        <el-select
            v-if="type === 'select'"
            v-model="model"
            :id="name"
            :class="{ 'is-invalid': invalid }"
            :placeholder="placeholder"
            :clearable="clearable"
            :filterable="filterable"
            size="large"
        >
            <el-option
                v-for="option in options"
                :key="option.value"
                :label="option.label"
                :value="String(option.value)"
            />
        </el-select>

        <el-date-picker
            v-else
            v-model="model"
            :id="name"
            :class="{ 'is-invalid': invalid }"
            type="date"
            :format="format"
            :value-format="valueFormat"
            :placeholder="placeholder"
            :clearable="clearable"
            size="large"
        />
    </div>
</template>
