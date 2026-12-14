<?php

namespace Database\Seeders;

use App\Models\Schedule;
use Illuminate\Database\Seeder;

class ScheduleSeeder extends Seeder
{
    /**
     * Default working schedules.
     */
    public function run(): void
    {
        $schedules = [
            ['name' => 'Matutino', 'start_time' => '08:00', 'end_time' => '16:00', 'break_minutes' => 60],
            ['name' => 'Vespertino', 'start_time' => '14:00', 'end_time' => '22:00', 'break_minutes' => 60],
            ['name' => 'Nocturno', 'start_time' => '22:00', 'end_time' => '06:00', 'break_minutes' => 60],
        ];

        foreach ($schedules as $data) {
            $schedule = Schedule::updateOrCreate(
                ['name' => $data['name']],
                [
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'is_active' => true,
                ],
            );

            foreach (range(1, 7) as $dayOfWeek) {
                $isWorkingDay = $dayOfWeek <= 5;

                $schedule->days()->updateOrCreate(
                    ['day_of_week' => $dayOfWeek],
                    [
                        'is_working_day' => $isWorkingDay,
                        'start_time' => $isWorkingDay ? $data['start_time'] : null,
                        'end_time' => $isWorkingDay ? $data['end_time'] : null,
                        'break_minutes' => $isWorkingDay ? $data['break_minutes'] : 0,
                    ],
                );
            }
        }
    }
}
