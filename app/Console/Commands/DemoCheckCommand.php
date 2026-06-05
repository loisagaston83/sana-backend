<?php

namespace App\Console\Commands;

use App\Models\Driver;
use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\PickupTag;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * sana:demo-check — verifica que los datos que alimentan los selects de la PWA del
 * Recolector (ParadaView) estén sembrados: catálogo de tipos de residuo, sucursales por
 * generador, responsables activos, etiquetas del talonario y la ruta del día del chofer
 * demo. Es de solo lectura (no toca la DB). Útil tras un `migrate:fresh --seed` + seeders
 * de demo, para confirmar la fuente de verdad del backend antes de mirar la cache del
 * cliente. Devuelve FAILURE si falta algo crítico (sin ruta hoy, o algún select quedaría
 * vacío), así sirve también en CI.
 */
class DemoCheckCommand extends Command
{
    protected $signature = 'sana:demo-check {--chofer=chofer.a1@sana.local : Email del chofer demo a verificar}';

    protected $description = 'Verifica los datos de demo que alimentan los selects del Recolector (ParadaView)';

    public function handle(): int
    {
        $ok = true;

        // --- Maestros globales / por operador (sin contexto de tenant en CLI) ---
        $tipos = ResidueType::where('active', true)->count();
        $sucursales = GeneratorSucursal::withoutGlobalScopes()->count();
        $responsables = GeneratorResponsible::withoutGlobalScopes()->where('active', true)->count();
        $etiquetas = PickupTag::withoutGlobalScopes()->where('status', 'assigned')->count();
        $pivote = DB::table('sucursal_residue_type')->count();

        $genSinSucursal = Generator::withoutGlobalScopes()
            ->whereNotIn('id', GeneratorSucursal::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->select('generator_id'))
            ->count();

        $this->info('Maestros (fuente de verdad del backend):');
        $this->table(['Métrica', 'Valor', 'Estado'], [
            ['Tipos de residuo activos', $tipos, $this->mark($tipos > 0, $ok)],
            ['Sucursales (total)', $sucursales, $this->mark($sucursales > 0, $ok)],
            ['Generadores SIN sucursal', $genSinSucursal, $this->mark($genSinSucursal === 0, $ok)],
            ['Responsables activos', $responsables, $this->mark($responsables > 0, $ok)],
            ['Etiquetas asignadas', $etiquetas, $this->mark($etiquetas > 0, $ok)],
            ['Pivote sucursal_residue_type', $pivote, $this->mark($pivote > 0, $ok)],
        ]);

        // --- Ruta del día del chofer demo (lo que arma GET /me/route-today) ---
        $email = (string) $this->option('chofer');
        $this->newLine();
        $this->info("Ruta de hoy para: {$email}");

        $user = User::where('email', $email)->first();
        if ($user === null) {
            $this->error("No existe el usuario {$email}. Corré el seed base (DriverSeeder).");

            return self::FAILURE;
        }

        $driver = Driver::withoutGlobalScopes()->where('user_id', $user->id)->first();
        if ($driver === null) {
            $this->error("{$email} no es chofer en ningún operador.");

            return self::FAILURE;
        }

        $route = Route::withoutGlobalScopes()
            ->where('driver_id', $driver->id)
            ->whereDate('scheduled_at', now()->toDateString())
            ->whereIn('status', [Route::STATUS_PUBLISHED, Route::STATUS_IN_PROGRESS])
            ->with(['stops.sucursal.activeResponsibles', 'stops.sucursal.residueTypes'])
            ->first();

        if ($route === null) {
            $this->error('No hay ruta publicada/en curso HOY para este chofer. Corré RecolectorDemoSeeder.');

            return self::FAILURE;
        }

        $tagsChofer = PickupTag::withoutGlobalScopes()
            ->where('assigned_to_driver_id', $driver->id)
            ->where('status', 'assigned')
            ->count();

        $this->line("  route={$route->uuid}  status={$route->status}  etiquetas del chofer={$tagsChofer}");

        $rows = [];
        $stopsSinResponsable = 0;
        foreach ($route->stops as $stop) {
            $resp = $stop->sucursal?->activeResponsibles->count() ?? 0;
            $exp = $stop->sucursal?->residueTypes->count() ?? 0;
            if ($resp === 0) {
                $stopsSinResponsable++;
            }
            $rows[] = [
                $stop->sequence_order,
                $stop->sucursal?->alias ?? '(sin sucursal)',
                $stop->sucursal?->address_city ?? '—',
                $resp,
                $exp,
            ];
        }
        $this->table(['#', 'Sucursal', 'Ciudad', 'Responsables', 'Tipos esperados'], $rows);

        // Un select queda vacío si: no hay etiquetas del chofer, o alguna parada sin responsable.
        if ($tagsChofer === 0) {
            $this->warn('El select "Etiqueta del talonario" quedaría VACÍO (0 etiquetas asignadas al chofer).');
            $ok = false;
        }
        if ($stopsSinResponsable > 0) {
            $this->warn("El select \"Responsable\" quedaría VACÍO en {$stopsSinResponsable} parada(s).");
            $ok = false;
        }
        if ($tipos === 0) {
            $this->warn('El select "Tipo de residuo" quedaría VACÍO (catálogo sin tipos activos).');
            $ok = false;
        }

        $this->newLine();
        if ($ok) {
            $this->info('OK: el backend tiene todo lo necesario. Si la PWA muestra selects vacíos, es cache del cliente (IndexedDB sana-recolector).');

            return self::SUCCESS;
        }

        $this->error('Faltan datos: revisá los seeders de demo arriba indicados.');

        return self::FAILURE;
    }

    /** Marca textual de estado; baja $ok por referencia si el check falla. */
    private function mark(bool $pass, bool &$ok): string
    {
        if (! $pass) {
            $ok = false;
        }

        return $pass ? 'OK' : 'REVISAR';
    }
}
