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
            'type' => ['required', Rule::in(array_keys(Incident::types()))],
            'occurred_on' => ['required', 'date', 'after_or_equal:2000-01-01'],
            'minutes' => [
                Rule::requiredIf(fn (): bool => $this->input('type') === Incident::TYPE_RETARDO),
                'nullable',
                'integer',
                'min:1',
                'max:1440',
            ],
            'reason' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(array_keys(Incident::statuses()))],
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
            'minutes.required' => 'Indica los minutos de retardo.',
            'minutes.integer' => 'Los minutos de retardo deben ser un número entero.',
            'minutes.min' => 'Los minutos de retardo deben ser mayores a cero.',
            'minutes.max' => 'Los minutos de retardo no pueden superar un día.',
            'reason.max' => 'El detalle no puede exceder 1000 caracteres.',
            'status.required' => 'Selecciona el estado de la incidencia.',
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
            'minutes' => 'minutos',
            'reason' => 'detalle',
            'status' => 'estado',
        ];
    }
}
