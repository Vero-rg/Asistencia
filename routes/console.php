<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Al terminar el día, quien tenía que trabajar y no checó ni tuvo incidencia recibe falta injustificada.
Schedule::command('attendance:mark-absences')->dailyAt('00:05');
