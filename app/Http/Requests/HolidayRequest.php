<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HolidayRequest extends FormRequest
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
                'max:120',
                Rule::unique('holidays', 'name')
                    ->where(fn ($query) => $query->where('date', $this->input('date')))
                    ->ignore($this->route('holiday')?->getKey()),
            ],
            'date' => ['required', 'date', 'after_or_equal:2000-01-01'],
            'type' => ['required', Rule::in(array_keys(Holiday::types()))],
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
            'name.required' => 'Escribe el nombre del día festivo.',
            'name.unique' => 'Ya existe un día festivo con ese nombre en esa fecha.',
            'name.max' => 'El nombre no puede exceder 120 caracteres.',
            'date.required' => 'Selecciona la fecha del día festivo.',
            'date.date' => 'La fecha del día festivo no es válida.',
            'type.required' => 'Selecciona el tipo de día festivo.',
            'type.in' => 'El tipo de día festivo no es válido.',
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
            'name' => 'nombre',
            'date' => 'fecha',
            'type' => 'tipo',
            'notes' => 'notas',
        ];
    }
}
