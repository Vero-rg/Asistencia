<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecord;
use App\Models\Incident;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeAttendanceHistoryCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'incidents:purge-history
                            {--before= : Día de corte (Y-m-d). Por defecto, el inicio del periodo de nómina actual}
                            {--force : Borra sin pedir confirmación}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Borra asistencias e incidencias anteriores al periodo actual: solo queda la historia reciente';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $option = trim((string) $this->option('before'));

        if ($option !== '') {
            $matches = [];

            $isValidDate = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $option, $matches) === 1
                && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);

            if (! $isValidDate) {
                $this->error('La fecha debe tener el formato Y-m-d, por ejemplo 2026-12-07.');

                return self::FAILURE;
            }

            $cutoff = CarbonImmutable::create((int) $matches[1], (int) $matches[2], (int) $matches[3])->startOfDay();
        } else {
            $cutoff = PayrollPeriod::forDate(PayrollSetting::current(), CarbonImmutable::today())->start;
        }

        $date = $cutoff->toDateString();

        $attendance = AttendanceRecord::query()->where('date', '<', $date)->count();
        $incidents = Incident::query()->where('occurred_on', '<', $date)->count();

        $this->line("Corte: todo lo anterior al {$cutoff->format('d/m/Y')} se borra.");

        if ($attendance === 0 && $incidents === 0) {
            $this->info('No hay nada que borrar: la historia ya empieza en esa fecha.');

            return self::SUCCESS;
        }

        $this->warn(sprintf(
            'Se borrarán %d registro(s) de asistencia y %d incidencia(s) (con sus comentarios).',
            $attendance,
            $incidents,
        ));

        if (! $this->option('force') && ! $this->confirm('¿Continuar? Esta acción no se puede deshacer.', false)) {
            $this->warn('Cancelado: no se borró nada.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($date): void {
            // Los comentarios caen en cascada con su incidencia, pero se limpian antes por claridad.
            DB::table('incident_comments')
                ->whereIn('incident_id', Incident::query()->where('occurred_on', '<', $date)->select('id'))
                ->delete();

            Incident::query()->where('occurred_on', '<', $date)->delete();
            AttendanceRecord::query()->where('date', '<', $date)->delete();
        });

        $this->info(sprintf(
            'Listo: se borraron %d registro(s) de asistencia y %d incidencia(s) anteriores al %s.',
            $attendance,
            $incidents,
            $cutoff->format('d/m/Y'),
        ));

        return self::SUCCESS;
    }
}
