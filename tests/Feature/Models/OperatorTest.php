<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo Operator en su forma "bare" (T03 ciclo #1a).
 *
 * Cubre SOLO el comportamiento del modelo sobre la tabla `operators`:
 * persistencia + round-trip, auto-generación de uuid en el hook creating,
 * y cast de caa_expires_at a fecha. NO cubre auditoría (Auditable) ni
 * multi-tenant (BelongsToOperator): Operator es la raíz del tenant y el
 * trait Auditable se aplica en un ciclo posterior.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) Operator::create revienta en la primera
 * línea con Class "App\Models\Operator" not found — causa inequívoca.
 */
class OperatorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Datos mínimos válidos. `uuid` se omite a propósito para ejercitar
     * el auto-gen del hook creating.
     */
    private function validAttributes(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Operador de prueba',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ], $overrides);
    }

    #[Test]
    public function persiste_y_hace_round_trip_de_los_campos(): void
    {
        $operator = Operator::create($this->validAttributes([
            'cuit' => '30-71234567-4',
            'caa_number' => 'CAA-001',
            'municipal_license' => 'MUN-123',
            'provincial_license' => 'PROV-456',
            'default_timezone' => 'America/Argentina/Cordoba',
            'default_currency' => 'USD',
            'logo_url' => 'https://example.test/logo.png',
            'status' => 'suspended',
        ]));

        $this->assertDatabaseHas('operators', [
            'id' => $operator->id,
            'business_name' => 'Operador de prueba',
            'cuit' => '30-71234567-4',
        ]);

        $fresh = Operator::find($operator->id);

        $this->assertSame('Operador de prueba', $fresh->business_name);
        $this->assertSame('30-71234567-4', $fresh->cuit);
        $this->assertSame('CAA-001', $fresh->caa_number);
        $this->assertSame('MUN-123', $fresh->municipal_license);
        $this->assertSame('PROV-456', $fresh->provincial_license);
        $this->assertSame('America/Argentina/Cordoba', $fresh->default_timezone);
        $this->assertSame('USD', $fresh->default_currency);
        $this->assertSame('https://example.test/logo.png', $fresh->logo_url);
        $this->assertSame('suspended', $fresh->status);
    }

    #[Test]
    public function auto_genera_uuid_valido_cuando_no_se_pasa(): void
    {
        $operator = Operator::create($this->validAttributes([
            'cuit' => '30-71234560-1',
        ]));

        $this->assertNotNull($operator->uuid, 'uuid debe auto-generarse en el hook creating');
        $this->assertTrue(
            Str::isUuid($operator->uuid),
            'uuid auto-generado debe tener formato uuid válido'
        );
    }

    #[Test]
    public function castea_caa_expires_at_a_fecha(): void
    {
        $operator = Operator::create($this->validAttributes([
            'cuit' => '30-71234561-9',
            'caa_expires_at' => '2027-03-15',
        ]));

        $this->assertInstanceOf(
            CarbonInterface::class,
            $operator->caa_expires_at,
            'caa_expires_at debe castearse a instancia de fecha, no string'
        );
        $this->assertSame('2027-03-15', $operator->caa_expires_at->toDateString());
    }
}
