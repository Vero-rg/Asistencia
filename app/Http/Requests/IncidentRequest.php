<?php

namespace App\Http\Requests;

use App\Models\Incident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IncidentRequest extends FormRequest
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
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in(array_keys(Incident::selectableTypes()))],
            'occurred_on' => ['required', 'date', 'after_or_equal:2000-01-01'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', Rule::in(array_keys(Incident::statuses()))],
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
            'user_id.required' => 'Selecciona al empleado.',
            'user_id.exists' => 'El empleado seleccionado no existe.',
            'type.required' => 'Selecciona el tipo de incidencia.',
            'type.in' => 'El tipo de incidencia no es válido.',
            'occurred_on.required' => 'Selecciona la fecha de la incidencia.',
            'occurred_on.date' => 'La fecha de la incidencia no es válida.',
            'reason.max' => 'El detalle no puede exceder 1000 caracteres.',
            'status.in' => 'El estado de la incidencia no es válido.',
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
            'user_id' => 'empleado',
            'type' => 'tipo',
            'occurred_on' => 'fecha',
            'reason' => 'detalle',
            'status' => 'estado',
        ];
    }
}
