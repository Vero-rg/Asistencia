<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User|null $user */
        $user = $this->route('user');

        $hasAccess = $this->boolean('has_system_access');

        return [
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'name' => ['required', 'string', 'max:120'],
            'employee_number' => [
                'required',
                'string',
                'max:30',
                'regex:/^\d+$/',
                Rule::unique('users', 'employee_number')->ignore($user?->id),
            ],
            'hire_date' => ['required', 'date'],
            'position' => ['required', 'string', 'max:120'],
            'schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_INACTIVE])],
            'has_system_access' => ['boolean'],
            'email' => [
                Rule::requiredIf($hasAccess),
                'nullable',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'role_id' => [
                Rule::requiredIf($hasAccess),
                'nullable',
                'integer',
                'exists:roles,id',
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.image' => 'La imagen debe ser un archivo de imagen válido.',
            'photo.mimes' => 'La imagen debe ser JPG, PNG o WEBP.',
            'photo.max' => 'La imagen no debe pesar más de 2 MB.',
            'name.required' => 'El nombre del empleado es obligatorio.',
            'employee_number.required' => 'El número de empleado es obligatorio.',
            'employee_number.regex' => 'El número de empleado solo puede contener dígitos.',
            'employee_number.unique' => 'Ese número de empleado ya está registrado.',
            'hire_date.required' => 'La fecha de ingreso es obligatoria.',
            'hire_date.date' => 'La fecha de ingreso no es válida.',
            'position.required' => 'El puesto es obligatorio.',
            'schedule_id.required' => 'Selecciona un horario.',
            'schedule_id.exists' => 'El horario seleccionado no existe.',
            'status.required' => 'Selecciona el estatus del usuario.',
            'status.in' => 'El estatus debe ser activo o inactivo.',
            'email.required' => 'El correo es obligatorio cuando el usuario tiene acceso al sistema.',
            'email.email' => 'El correo no tiene un formato válido.',
            'email.unique' => 'Ese correo ya está asignado a otro usuario.',
            'role_id.required' => 'Selecciona un rol para el usuario.',
            'role_id.exists' => 'El rol seleccionado no existe.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña no debe tener más de 72 caracteres.',
        ];
    }

    /**
     * Get custom attribute names.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'employee_number' => 'número de empleado',
            'hire_date' => 'fecha de ingreso',
            'position' => 'puesto',
            'schedule_id' => 'horario',
            'status' => 'estatus',
            'email' => 'correo',
            'role_id' => 'rol',
            'password' => 'contraseña',
            'photo' => 'imagen',
        ];
    }
}
