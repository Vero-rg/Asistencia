<x-layouts.app :title="__('Horarios de personal')">
    <x-module-page
        title="Horarios de personal"
        description="Definición de turnos, días de descanso y horas de entrada y salida de cada colaborador."
        icon="clock"
        :vue-props="[
            'title' => 'Horarios de personal',
            'description' => 'Configura los turnos de trabajo y asígnalos al personal para calcular entradas, salidas y retardos.',
            'planned' => [
                'Turnos de trabajo',
                'Asignación por empleado',
                'Días de descanso',
                'Horas de entrada y salida',
                'Excepciones por temporada',
            ],
            'emptyText' => 'Aún no hay horarios configurados.',
        ]"
    />
</x-layouts.app>
