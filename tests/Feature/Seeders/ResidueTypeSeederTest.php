<?php

namespace Tests\Feature\Seeders;

use App\Models\ResidueType;
use Database\Seeders\ResidueTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ResidueTypeSeeder — catálogo GLOBAL de tipos de residuo (T02-C, ADR-0018).
 * Siembra EXACTAMENTE 3 filas A/B/C, idempotente por `code`.
 *
 * ResidueType es catálogo global (sin operator_id, sin SoftDeletes); su baja
 * lógica es `active`. El seeder NO depende de operador ni de FK.
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class ResidueTypeSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Catálogo cerrado A/B/C (ADR-0018): code => [name, color_code]. hazard_class = null en las 3. */
    private const CATALOG = [
        'A' => ['name' => 'Patogénico Tipo A', 'color_code' => 'green'],
        'B' => ['name' => 'Patogénico Tipo B', 'color_code' => 'red'],
        'C' => ['name' => 'Patogénico Tipo C', 'color_code' => 'yellow'],
    ];

    #[Test]
    public function siembra_exactamente_3_tipos_a_b_c(): void
    {
        $this->seed(ResidueTypeSeeder::class);

        // Conteo EXACTO == 3 (no >=): bloquea un seeder que agregue de más.
        $this->assertSame(3, ResidueType::count(), 'deben existir exactamente 3 tipos de residuo');

        $codes = ResidueType::orderBy('code')->pluck('code')->all();
        $this->assertSame(['A', 'B', 'C'], $codes, 'los codes sembrados deben ser exactamente {A,B,C}');
    }

    #[Test]
    public function cada_fila_tiene_el_binding_correcto_por_code(): void
    {
        $this->seed(ResidueTypeSeeder::class);

        foreach (self::CATALOG as $code => $attrs) {
            $row = ResidueType::where('code', $code)->first();
            $this->assertNotNull($row, "debe existir el tipo {$code}");

            // Binding por code (A→green, B→red, C→yellow), no "que haya 3 colores".
            $this->assertSame($attrs['name'], $row->name, "name de {$code}");
            $this->assertSame($attrs['color_code'], $row->color_code, "color_code de {$code}");
            $this->assertNull($row->hazard_class, "hazard_class de {$code} debe ser null");
        }
    }

    #[Test]
    public function es_idempotente_sin_recrear_registros(): void
    {
        $this->seed(ResidueTypeSeeder::class);

        $idBefore = ResidueType::where('code', 'A')->value('id');

        $this->seed(ResidueTypeSeeder::class); // segunda corrida

        $this->assertSame(3, ResidueType::count(), 'la segunda corrida no debe duplicar filas');

        $idAfter = ResidueType::where('code', 'A')->value('id');
        $this->assertSame($idBefore, $idAfter, 'la fila A debe ser el MISMO registro (updateOrCreate, no borra-reinserta)');
    }
}
