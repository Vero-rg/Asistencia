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
            'anchor_date' => ['required', 'date', 'after_or_equal:2000-01-01'],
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
        ];
    }
}
