<?php

namespace App\Http\Requests;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PermissionRequest extends FormRequest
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
        return [
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('permissions', 'name')
                    ->where(fn ($query) => $query->where('module', $this->input('module')))
                    ->ignore($this->route('permission')?->getKey()),
            ],
            'module' => ['required', Rule::in(array_keys(Permission::MODULES))],
            'description' => ['nullable', 'string', 'max:255'],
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
            'name.required' => 'Escribe el nombre del permiso.',
            'name.unique' => 'Ya existe un permiso con ese nombre en ese módulo.',
            'name.max' => 'El nombre no puede exceder 80 caracteres.',
            'module.required' => 'Selecciona el módulo del permiso.',
            'module.in' => 'El módulo seleccionado no es válido.',
            'description.max' => 'La descripción no puede exceder 255 caracteres.',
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
            'module' => 'módulo',
            'description' => 'descripción',
        ];
    }
}
