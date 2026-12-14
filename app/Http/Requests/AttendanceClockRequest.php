<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceClockRequest extends FormRequest
{
    /**
     * Attendance events the clock can register.
     *
     * @var array<int, string>
     */
    public const EVENTS = ['check_in', 'meal_out', 'meal_in', 'check_out'];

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
            'event' => ['required', 'string', Rule::in(self::EVENTS)],
            'location' => ['nullable', 'array'],
            'location.lat' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.lng' => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.accuracy' => ['nullable', 'numeric', 'min:0'],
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
            'event.required' => 'Selecciona el registro que quieres guardar.',
            'event.in' => 'El tipo de registro no es válido.',
            'location.lat.between' => 'La ubicación recibida no es válida.',
            'location.lng.between' => 'La ubicación recibida no es válida.',
        ];
    }
}
