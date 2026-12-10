<x-layouts.app :title="__('Editar usuario')">
    <x-user-form
        :user="$user"
        :roles="$roles"
        :schedules="$schedules"
        :action="route('users.update', $user)"
        method="PUT"
        :back-url="route('users.show', $user)"
        :back-label="__('Ficha del usuario')"
        :cancel-url="route('users.show', $user)"
        :title="__('Editar usuario')"
        :description="__('Actualiza los datos de :name, su horario y su acceso al sistema.', ['name' => $user->name])"
        :eyebrow="__('Edición de personal')"
        :submit-label="__('Guardar cambios')"
        form-id="user-edit-form"
    />
</x-layouts.app>
