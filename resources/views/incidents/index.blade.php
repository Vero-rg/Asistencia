<x-layouts.app :title="__('Incidencias')">
    <x-module-page
        title="Incidencias"
        description="Registro y seguimiento de retardos, faltas, permisos y demás eventos que afectan la asistencia."
        icon="incidents"
        :vue-props="[
            'title' => 'Incidencias',
            'description' => 'Captura los eventos que modifican la asistencia del personal y da seguimiento a su justificación.',
            'planned' => [
                'Registro de incidencias',
                'Tipos: retardo, falta, permiso',
                'Justificaciones',
                'Estados y seguimiento',
                'Reportes por periodo',
            ],
            'emptyText' => 'Aún no hay incidencias registradas.',
        ]"
    />
</x-layouts.app>
