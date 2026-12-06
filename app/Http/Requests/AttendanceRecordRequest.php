<?php

namespace App\Http\Requests;

use App\Models\AttendanceRecord;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceRecordRequest extends FormRequest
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
        /** @var AttendanceRecord|null $record */
        $record = $this->route('record');

        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'date' => [
                'required',
                'date',
                Rule::unique('attendance_records', 'date')
                    ->where(fn (Builder $query) => $query->where('user_id', $this->integer('user_id')))
                    ->ignore($record?->getKey()),
            ],
            'check_in' => ['nullable', 'date_format:H:i'],
            'meal_out' => ['nullable', 'date_format:H:i'],
            'meal_in' => [
                'nullable',
                'date_format:H:i',
                Rule::when($this->filled('meal_out'), ['after:meal_out']),
            ],
            'check_out' => [
                'nullable',
                'date_format:H:i',
                Rule::when($this->filled('check_in'), ['after:check_in']),
            ],
            'status' => ['required', Rule::in(array_keys(AttendanceRecord::statuses()))],
            'notes' => ['nullable', 'string', 'max:500'],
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
            'date.required' => 'Selecciona la fecha del registro.',
            'date.date' => 'La fecha del registro no es válida.',
            'date.unique' => 'Ese empleado ya tiene un registro de asistencia para esa fecha.',
            'check_in.date_format' => 'La hora de entrada debe tener el formato HH:MM.',
            'meal_out.date_format' => 'La salida a comer debe tener el formato HH:MM.',
            'meal_in.date_format' => 'El regreso de comida debe tener el formato HH:MM.',
            'meal_in.after' => 'El regreso de comida debe ser posterior a la salida a comer.',
            'check_out.date_format' => 'La hora de salida debe tener el formato HH:MM.',
            'check_out.after' => 'La hora de salida debe ser posterior a la de entrada.',
            'status.required' => 'Selecciona el estado de asistencia.',
            'status.in' => 'El estado de asistencia no es válido.',
            'notes.max' => 'Las notas no pueden exceder 500 caracteres.',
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
            'date' => 'fecha',
            'check_in' => 'hora de entrada',
            'meal_out' => 'salida a comer',
            'meal_in' => 'regreso de comida',
            'check_out' => 'hora de salida',
            'status' => 'estado',
            'notes' => 'notas',
        ];
    }
}
