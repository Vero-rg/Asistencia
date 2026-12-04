<x-layouts.app :title="__('Usuarios')">
    <x-module-page
        title="Usuarios"
        description="Alta, edición y control de las cuentas del personal que utiliza el sistema de asistencia."
        icon="users"
        :vue-props="[
            'title' => 'Usuarios',
            'description' => sprintf('El sistema tiene %d cuenta(s) registrada(s). Aquí se administrarán los datos generales, el acceso y el estado de cada usuario.', $usersCount),
            'planned' => [
                'Alta de usuarios',
                'Edición y baja',
                'Restablecer contraseña',
                'Asignación de roles',
                'Búsqueda y filtros',
            ],
            'emptyText' => 'Todavía no existe el listado de usuarios del módulo.',
        ]"
    />
</x-layouts.app>
