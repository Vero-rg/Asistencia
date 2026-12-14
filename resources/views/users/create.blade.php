<x-layouts.app :title="__('Nuevo usuario')">
    <x-user-form
        :roles="$roles"
        :schedules="$schedules"
        :action="route('users.store')"
        method="POST"
        :back-url="route('users.index')"
        :back-label="__('Usuarios')"
        :cancel-url="route('users.index')"
        :title="__('Nuevo usuario')"
        :description="__('Captura los datos del empleado, define su horario y, si lo necesita, habilita su acceso al sistema.')"
        :eyebrow="__('Alta de personal')"
        :submit-label="__('Crear usuario')"
        form-id="user-create-form"
    />
</x-layouts.app>
