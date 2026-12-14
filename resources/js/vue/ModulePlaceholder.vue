<script setup>
import { Tools } from '@element-plus/icons-vue';

defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: '',
    },
    planned: {
        type: Array,
        default: () => [],
    },
    status: {
        type: String,
        default: 'En construcción',
    },
    emptyText: {
        type: String,
        default: 'Este módulo todavía no tiene registros ni formularios.',
    },
});
</script>

<template>
    <el-card shadow="never" class="placeholder-card">
        <template #header>
            <div class="placeholder-header">
                <div class="placeholder-header__main">
                    <el-icon class="placeholder-header__icon" :size="18">
                        <Tools />
                    </el-icon>
                    <div>
                        <p class="placeholder-header__eyebrow">Módulo</p>
                        <h2 class="placeholder-header__title">{{ title }}</h2>
                        <p v-if="description" class="placeholder-header__description">{{ description }}</p>
                    </div>
                </div>
                <el-tag type="warning" effect="light" round>{{ status }}</el-tag>
            </div>
        </template>

        <el-alert
            type="info"
            :closable="false"
            show-icon
            title="Base del módulo lista"
            description="La ruta, el controlador y la vista ya están creados. Cuando definas los campos y reglas del módulo, aquí se agregará la captura y consulta de la información."
        />

        <el-divider content-position="left">Contenido planeado</el-divider>

        <el-space wrap :size="8">
            <el-tag v-for="feature in planned" :key="feature" effect="plain">
                {{ feature }}
            </el-tag>
        </el-space>

        <el-empty :description="emptyText" :image-size="96" />
    </el-card>
</template>

<style scoped>
.placeholder-card {
    border-radius: 14px;
    border-color: var(--ios-line);
}

.placeholder-card :deep(.el-card__header) {
    border-bottom-color: var(--ios-line);
    padding: 20px 24px;
}

.placeholder-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
}

.placeholder-header__main {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.placeholder-header__icon {
    border-radius: 10px;
    background: var(--ios-tint-soft);
    color: var(--ios-tint-fg);
    padding: 6px;
}

.placeholder-header__eyebrow {
    margin: 0;
    color: var(--ios-tint-fg);
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.placeholder-header__title {
    margin: 2px 0 0;
    color: var(--ios-text);
    font-size: 1.05rem;
    font-weight: 600;
}

.placeholder-header__description {
    margin: 6px 0 0;
    max-width: 42rem;
    color: var(--ios-text-muted);
    font-size: 0.875rem;
    line-height: 1.5;
}
</style>
