<?php

namespace App\Console\Commands;

use App\Actions\Attendance\RegisterMissingAbsences;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RegisterMissingAbsencesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:mark-absences
                            {--date= : Día a revisar (Y-m-d). Por defecto, ayer}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Registra una falta injustificada a quien debía trabajar y no checó ni tuvo incidencia';

    /**
     * Execute the console command.
     */
    public function handle(RegisterMissingAbsences $action): int
    {
        $option = trim((string) $this->option('date'));

        if ($option !== '') {
            $matches = [];

            $isValidDate = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $option, $matches) === 1
                && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);

            if (! $isValidDate) {
                $this->error('La fecha debe tener el formato Y-m-d, por ejemplo 2026-12-11.');

                return self::FAILURE;
            }

            $date = CarbonImmutable::create((int) $matches[1], (int) $matches[2], (int) $matches[3])->startOfDay();
        } else {
            $date = CarbonImmutable::yesterday();
        }

        $result = $action->execute($date);

        if (! $result['finished']) {
            $this->warn("El día {$result['date']} todavía no termina: no se registró ninguna falta.");

            return self::SUCCESS;
        }

        if ($result['holiday']) {
            $this->info("El {$result['date']} es día festivo: no se registró ninguna falta.");

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%s falta(s) injustificada(s) el %s. Se revisaron %s persona(s) activa(s) con horario.',
            $result['created'],
            $result['date'],
            $result['expected'],
        ));

        return self::SUCCESS;
    }
}
