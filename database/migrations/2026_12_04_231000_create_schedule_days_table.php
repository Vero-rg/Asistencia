<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('schedule_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->boolean('is_working_day')->default(true);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->timestamps();

            $table->unique(['schedule_id', 'day_of_week']);
        });

        $now = now();

        foreach (DB::table('schedules')->get() as $schedule) {
            $rows = [];

            for ($day = 1; $day <= 7; $day++) {
                $isWorkingDay = $day <= 5;

                $rows[] = [
                    'schedule_id' => $schedule->id,
                    'day_of_week' => $day,
                    'is_working_day' => $isWorkingDay,
                    'start_time' => $isWorkingDay ? $schedule->start_time : null,
                    'end_time' => $isWorkingDay ? $schedule->end_time : null,
                    'break_minutes' => $isWorkingDay ? 60 : 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('schedule_days')->insert($rows);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedule_days');
    }
};
