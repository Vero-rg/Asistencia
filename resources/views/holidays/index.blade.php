<x-layouts.app :title="__('Días festivos')">
    <x-module-page
        title="Días festivos"
        description="Calendario de días no laborables que el sistema debe considerar al calcular la asistencia."
        icon="calendar"
        :vue-props="[
            'title' => 'Días festivos',
            'description' => 'Administra el calendario de días festivos oficiales y locales para no contarlos como faltas.',
            'planned' => [
                'Calendario anual',
                'Días oficiales y locales',
                'Recurrencia anual',
                'Impacto en asistencia',
            ],
            'emptyText' => 'Aún no hay días festivos capturados.',
        ]"
    />
</x-layouts.app>
