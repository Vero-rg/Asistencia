# Legacy

Código que se retiró de la aplicación pero se conserva para reutilizarlo después.
Nada de esta carpeta se compila ni se ejecuta: no la importa Vite ni el autoload de Composer.

## `dashboard/AbsenceTrend.vue`

Gráfica "Tendencia de faltas" que vivía en el panel (`/dashboard`).
Muestra una línea de faltas justificadas / injustificadas de los últimos 7, 14 o 30 días,
totales por tipo e índice de ausentismo, y usa `chart.js` (sigue en `package.json`).

### Cómo restaurarla

1. Mover el componente de vuelta a `resources/js/vue/dashboard/AbsenceTrend.vue`.
2. Registrarlo en `resources/js/vue/islands.js`:

   ```js
   import AbsenceTrend from './dashboard/AbsenceTrend.vue';

   const components = {
       'absence-trend': AbsenceTrend,
       // ...
   };
   ```

3. Volver a agregar el método y la constante en `app/Http/Controllers/DashboardController.php`
   (imports: `App\Models\Incident`, `Illuminate\Support\Collection`):

   ```php
   /**
    * Days covered by the absence trend (the island slices the last 7, 14 or 30).
    */
   protected const TREND_DAYS = 30;

   // Dentro de __invoke(), al final del array de la vista:
   'absenceTrend' => $this->absenceTrend($today, $activeUsers),

   /**
    * Absences ("faltas") of the last {@see self::TREND_DAYS} days, split by follow-up status.
    *
    * @return array{days: array<int, array<string, mixed>>, active_users: int, range: int}
    */
   protected function absenceTrend(CarbonImmutable $today, int $activeUsers): array
   {
       $start = $today->subDays(self::TREND_DAYS - 1);

       $absences = Incident::query()
           ->where('type', Incident::TYPE_FALTA)
           ->whereBetween('occurred_on', [$start->toDateString(), $today->toDateString()])
           ->get(['occurred_on', 'status'])
           ->groupBy(fn (Incident $incident): string => $incident->occurred_on->toDateString());

       $days = [];

       for ($date = $start; $date->lessThanOrEqualTo($today); $date = $date->addDays(1)) {
           /** @var Collection<int, Incident> $dayAbsences */
           $dayAbsences = $absences->get($date->toDateString(), Collection::make());

           $justified = $dayAbsences->where('status', Incident::STATUS_JUSTIFIED)->count();
           $unjustified = $dayAbsences->where('status', Incident::STATUS_REJECTED)->count();
           $pending = $dayAbsences->where('status', Incident::STATUS_PENDING)->count();

           $days[] = [
               'date' => $date->toDateString(),
               'label' => $date->locale('es')->isoFormat('ddd D'),
               'title' => ucfirst($date->locale('es')->isoFormat('dddd D [de] MMMM')),
               'is_weekend' => $date->isWeekend(),
               'justified' => $justified,
               'unjustified' => $unjustified,
               'pending' => $pending,
               'total' => $justified + $unjustified + $pending,
           ];
       }

       return [
           'days' => $days,
           'active_users' => $activeUsers,
           'range' => self::TREND_DAYS,
       ];
   }
   ```

4. Volver a colocarla en `resources/views/dashboard.blade.php`:

   ```blade
   <x-vue-island
       component="absence-trend"
       :props="[
           'days' => $absenceTrend['days'],
           'activeUsers' => $absenceTrend['active_users'],
       ]"
   />
   ```

5. Recuperar su prueba en `tests/Feature/DashboardTest.php` (se eliminó junto con la gráfica).
