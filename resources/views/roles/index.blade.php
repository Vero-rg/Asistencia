<x-layouts.app :title="__('Roles y permisos')">
    <x-module-page
        title="Roles y permisos"
        description="Catálogo de roles y permisos que determinan a qué módulos puede acceder cada usuario."
        icon="shield"
        :vue-props="[
            'title' => 'Roles y permisos',
            'description' => 'Define los roles del sistema y los permisos por módulo que se asignan a cada usuario.',
            'planned' => [
                'Catálogo de roles',
                'Permisos por módulo',
                'Asignación a usuarios',
                'Restricciones de acceso',
            ],
            'emptyText' => 'Aún no hay roles configurados.',
        ]"
    />
</x-layouts.app>
