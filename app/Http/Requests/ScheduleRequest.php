<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ScheduleRequest extends FormRequest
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
                Rule::unique('schedules', 'name')->ignore($this->route('schedule')?->getKey()),
            ],
            'is_active' => ['boolean'],
            'days' => ['required', 'array', 'size:7'],
            'days.*.day_of_week' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.is_working_day' => ['boolean'],
            'days.*.start_time' => ['nullable', 'date_format:H:i'],
            'days.*.end_time' => ['nullable', 'date_format:H:i'],
            'days.*.break_minutes' => ['nullable', 'integer', 'min:0', 'max:480'],
        ];
    }

    /**
     * Validate the weekly day configuration as a whole.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $days = collect($this->input('days', []));

                $workingDays = $days->filter(
                    fn (array $day): bool => filter_var($day['is_working_day'] ?? false, FILTER_VALIDATE_BOOLEAN),
                );

                if ($workingDays->isEmpty()) {
                    $validator->errors()->add('days', 'Marca al menos un día como laborable.');

                    return;
                }

                $days->each(function (array $day, int $index) use ($validator): void {
                    if (! filter_var($day['is_working_day'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        return;
                    }

                    $start = $day['start_time'] ?? null;
                    $end = $day['end_time'] ?? null;

                    if (blank($start)) {
                        $validator->errors()->add("days.{$index}.start_time", 'Indica la hora de entrada.');
                    }

                    if (blank($end)) {
                        $validator->errors()->add("days.{$index}.end_time", 'Indica la hora de salida.');
                    }

                    if (blank($start) || blank($end)) {
                        return;
                    }

                    if ($start === $end) {
                        $validator->errors()->add("days.{$index}.end_time", 'La salida debe ser distinta a la entrada.');

                        return;
                    }

                    $startAt = Carbon::createFromFormat('H:i', $start);
                    $endAt = Carbon::createFromFormat('H:i', $end);

                    $minutes = $endAt->lessThanOrEqualTo($startAt)
                        ? (int) $startAt->diffInMinutes($endAt->copy()->addDay())
                        : (int) $startAt->diffInMinutes($endAt);

                    if ((int) ($day['break_minutes'] ?? 0) >= $minutes) {
                        $validator->errors()->add(
                            "days.{$index}.break_minutes",
                            'El tiempo de comida debe ser menor que la jornada.',
                        );
                    }
                });
            },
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
            'name.required' => 'Escribe el nombre del horario.',
            'name.unique' => 'Ya existe un horario con ese nombre.',
            'name.max' => 'El nombre no puede exceder 80 caracteres.',
            'days.required' => 'Configura los días de la semana.',
            'days.size' => 'El horario debe incluir los siete días de la semana.',
            'days.*.day_of_week.required' => 'Falta el día de la semana.',
            'days.*.day_of_week.between' => 'El día de la semana no es válido.',
            'days.*.day_of_week.distinct' => 'Hay días repetidos en el horario.',
            'days.*.start_time.date_format' => 'La hora de entrada debe tener el formato HH:MM.',
            'days.*.end_time.date_format' => 'La hora de salida debe tener el formato HH:MM.',
            'days.*.break_minutes.integer' => 'El tiempo de comida debe ser un número de minutos.',
            'days.*.break_minutes.min' => 'El tiempo de comida no puede ser negativo.',
            'days.*.break_minutes.max' => 'El tiempo de comida no puede superar 8 horas.',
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
            'is_active' => 'estatus',
            'days' => 'días',
            'days.*.day_of_week' => 'día',
            'days.*.start_time' => 'hora de entrada',
            'days.*.end_time' => 'hora de salida',
            'days.*.break_minutes' => 'tiempo de comida',
        ];
    }
}
