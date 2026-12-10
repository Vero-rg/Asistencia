<?php

namespace App\Http\Requests;

use App\Models\PayrollSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollSettingRequest extends FormRequest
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
            'frequency' => ['required', Rule::in(array_keys(PayrollSetting::frequencies()))],
            'anchor_date' => ['sometimes', 'date', 'after_or_equal:2000-01-01'],
            'payment_weekday' => ['sometimes', 'integer', 'between:1,7'],
            'tolerance_minutes' => ['sometimes', 'integer', 'between:0,120'],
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
            'frequency.required' => 'Selecciona la frecuencia de nómina.',
            'frequency.in' => 'La frecuencia debe ser semanal, catorcenal o quincenal.',
            'anchor_date.required' => 'Selecciona la fecha de inicio.',
            'anchor_date.date' => 'La fecha de inicio no es válida.',
            'payment_weekday.between' => 'El día de pago debe ser un día de la semana válido.',
            'tolerance_minutes.integer' => 'La tolerancia debe expresarse en minutos.',
            'tolerance_minutes.between' => 'La tolerancia debe estar entre 0 y 120 minutos.',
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
            'frequency' => 'frecuencia',
            'anchor_date' => 'fecha de inicio',
            'payment_weekday' => 'día de pago',
            'tolerance_minutes' => 'tolerancia',
        ];
    }
}
