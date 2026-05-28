<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `drivers` (T01-L, tabla #12 del orden FK).
 *
 * Segunda tabla del bounded context "Transporte". Cuelga directo del
 * operator (Gate 1 simple, paridad con T01-K vehicles) y además se
 * vincula 1:N con users — un usuario puede ser Chofer en N operadores
 * distintos; dentro de cada operador, la relación user↔driver es 1:1.
 *
 * MODELO B (1:N) — REFORMULACIÓN DE REGLA-037:
 *
 * REGLA-037 original (spec.md L376): "Un Chofer está vinculado 1:1 a un
 * usuario con rol Recolector." Implementación previa propuesta:
 * `drivers.user_id` UNIQUE simple global.
 *
 * Decisión de negocio del analista (gate humano T01-L, modelo B): una
 * persona puede ser conductor de N operadores. Identidad compartida via
 * `users` global; el "legajo de chofer" es por operador. user_id pasa de
 * unique simple a parte de un unique compuesto (operator_id, user_id) —
 * 1:1 garantizado DENTRO del operador.
 *
 * Justificación del cambio:
 *   1. REGLA-037 NO está en ningún ADR (verificado: 14 ADRs aceptados,
 *      0 menciones). Es regla de spec sin respaldo arquitectónico — no
 *      requiere ADR de superseed, basta reformular en spec/data-model.
 *   2. ADR-0012 (Spatie teams, ACEPTADO) ya permite que un mismo user
 *      tenga roles distintos en operadores distintos ("Administrativo en
 *      Operador A y Recolector en Operador B"). El user_id unique simple
 *      bloqueaba ese escenario para el rol Recolector específicamente.
 *      El cambio 1:N ALINEA el schema con un ADR ya aceptado.
 *
 * Decisiones aprobadas en gate humano (T01-L PASO 6 + confirmación 1:N):
 *  - user_id: cascadeOnDelete (paridad con operator_user.user_id de
 *    T01-F). user tiene SoftDeletes → cascade FK solo dispara en
 *    forceDelete físico (patrón 10 sabor 3).
 *  - operator_id: FK directa, cascadeOnDelete (Gate 1 simple, paridad
 *    con vehicles).
 *  - dni SIN unique (Q1 resuelta bajo 1:N): el dni aparece en N filas
 *    legítimas bajo el modelo (mismo dni del mismo user driver de N
 *    operadores). Unique global impracticable. Identidad de la persona
 *    vive en `users`, no en `dni`.
 *  - status enum default 'active' (patrón 5.5, paridad con T01-K).
 *  - SoftDeletes propio (REGLA-031, paridad con vehicles/generators).
 *    `status='inactive'` y deleted_at son ortogonales.
 *  - license_expires_at NOT NULL: asimetría regulatoria vs vehicles
 *    (caa/insurance/vtv todos nullable). La licencia del chofer es
 *    obligatoria por regulación (REGLA-038).
 *  - weekly_days_off json NOT NULL: primera columna json NOT NULL del
 *    proyecto. Antecedentes nullable: business_hours (T01-I),
 *    allowed_states (T01-K).
 *  - Solo idx_drivers_operator_user UNIQUE compuesto. NO idx_drivers_
 *    user simple (eliminado: derogado bajo 1:N). NO idx_drivers_operator
 *    simple (redundante por leftmost-prefix del compuesto — patrón 12,
 *    divergencia deliberada vs tasks.md L231 + data-model.md §11 L558).
 *
 * Driver de tests = SQLite :memory:. La assertion del set de enum es
 * MySQL-only y se skippea. NOT NULL, UNIQUE compuesto, defaults y FK se
 * enforzan en SQLite con foreign_keys=ON.
 */
class DriversSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'drivers';

    private function foreignKeyEnforcementActive(): bool
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return true;
        }

        return (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
    }

    private function makeOperator(string $cuit = '30-99999999-1'): int
    {
        return DB::table('operators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'business_name' => 'Test Operator',
            'cuit' => $cuit,
            'default_timezone' => 'America/Argentina/Buenos_Aires',
            'default_currency' => 'ARS',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeUser(string $email = 'driver@test.local'): int
    {
        // users tiene columnas SANA agregadas en T01-C: uuid unique NOT
        // NULL, status enum (default pending_activation), activated_at,
        // last_login_at, failed_login_attempts (default 0), locked_until,
        // softDeletes. password NOT NULL — uso string fijo (no hash real
        // para evitar overhead de bcrypt en tests).
        return DB::table('users')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Driver User',
            'email' => $email,
            'password' => 'not-a-real-hash-test-only',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validDriverRow(
        int $operatorId,
        int $userId,
        ?string $uuid = null,
        ?string $dni = null
    ): array {
        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'user_id' => $userId,
            'operator_id' => $operatorId,
            'first_name' => 'Juan',
            'last_name' => 'Pérez',
            'dni' => $dni ?? '28456789',
            'phone' => null,
            'license_number' => 'B12345678',
            'license_class' => 'B1',
            'license_expires_at' => '2030-12-31',
            'hazardous_training_cert' => null,
            'hazardous_training_expires_at' => null,
            'preferred_zone' => null,
            // weekly_days_off NOT NULL: pasamos json serializado
            // explícito. Laravel también acepta arrays pero el bind
            // explícito evita ambigüedad cross-driver.
            'weekly_days_off' => json_encode([0, 6]),
            'status' => 'active',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    // ========================================================================
    // CAPA 1 — Estructura: columnas presentes
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        // 19 columnas físicas: 16 nominales + created_at + updated_at +
        // deleted_at. Precondición de tabla para que el RED sea claro.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'drivers debe existir como tabla'
        );

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id', 'uuid', 'user_id', 'operator_id',
                'first_name', 'last_name', 'dni', 'phone',
                'license_number', 'license_class', 'license_expires_at',
                'hazardous_training_cert', 'hazardous_training_expires_at',
                'preferred_zone', 'weekly_days_off', 'status', 'notes',
                'created_at', 'updated_at', 'deleted_at',
            ]),
            'faltan columnas esperadas en drivers'
        );
    }

    #[Test]
    public function test_uuid_is_unique(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');
        $u2 = $this->makeUser('u2@test.local');
        $uuid = (string) Str::uuid();

        // Baseline fuera del try: en RED falla acá por tabla inexistente.
        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1, $uuid));

        $threw = false;
        try {
            // Mismo uuid, distinto user — la única violación posible es uuid.
            // Distinto user evita disparar el unique compuesto
            // (operator_id, user_id) en este test.
            DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u2, $uuid));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    // ========================================================================
    // CAPA 2 — NOT NULL cross-driver (patrón 8) — los que cargan decisión
    // ========================================================================

    #[Test]
    public function test_user_id_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        // Baseline válida fuera del try.
        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1));

        $row = $this->validDriverRow($opId, $u1);
        unset($row['user_id']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        // Bajo 1:N el user_id ya no es unique global, pero SIGUE siendo
        // NOT NULL: todo driver pertenece a un user. La vinculación
        // user↔driver es eje del DriverService (T08-A edge cases).
        $this->assertTrue($threw, 'user_id es NOT NULL — insert sin user_id debe fallar');
    }

    #[Test]
    public function test_dni_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1));

        $row = $this->validDriverRow($opId, $u1, null, '99999999');
        unset($row['dni']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'dni es NOT NULL — insert sin dni debe fallar');
    }

    #[Test]
    public function test_license_number_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1));

        $row = $this->validDriverRow($opId, $u1);
        unset($row['license_number']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'license_number es NOT NULL — insert sin valor debe fallar');
    }

    #[Test]
    public function test_license_expires_at_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1));

        $row = $this->validDriverRow($opId, $u1);
        unset($row['license_expires_at']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        // Asimetría regulatoria explícita vs vehicles: en vehicles los
        // vencimientos (caa/insurance/vtv) son date NULLABLE — los
        // documentos del vehículo se capturan "progresivamente". La
        // licencia del chofer es obligatoria por regulación (REGLA-038):
        // sin licencia, no hay chofer.
        $this->assertTrue($threw, 'license_expires_at es NOT NULL (REGLA-038) — insert sin valor debe fallar');
    }

    #[Test]
    public function test_weekly_days_off_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1));

        $row = $this->validDriverRow($opId, $u1);
        unset($row['weekly_days_off']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        // Primera columna json NOT NULL del proyecto. Antecedentes
        // nullable: business_hours (T01-I), allowed_states (T01-K). En
        // drivers es NOT NULL porque la disponibilidad semanal es input
        // obligatorio del alta (afecta el armado de rutas — validación
        // operativa en SANA-3).
        $this->assertTrue($threw, 'weekly_days_off es NOT NULL (primera json NOT NULL del proyecto)');
    }

    // ========================================================================
    // CAPA 3 — Enum status (patrón 5.5, paridad con T01-K)
    // ========================================================================

    #[Test]
    public function test_status_defaults_to_active(): void
    {
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        $row = $this->validDriverRow($opId, $u1);
        $uuid = $row['uuid'];
        unset($row['status']);  // omitir status para verificar default DB

        DB::table(self::TABLE)->insert($row);

        $inserted = DB::table(self::TABLE)->where('uuid', $uuid)->first();
        $this->assertNotNull($inserted);
        $this->assertSame(
            'active',
            $inserted->status,
            'status debe defaultear a active (patrón 5.5, paridad con vehicles.status)'
        );
    }

    #[Test]
    public function test_status_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');
        $u2 = $this->makeUser('u2@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validDriverRow($opId, $u2),
                ['status' => 'on_vacation']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'status debe rechazar valores fuera del set (active, on_leave, inactive)'
        );
    }

    // ========================================================================
    // CAPA 4 — Patrón 13: unique compuesto (operator_id, user_id)
    // ========================================================================

    #[Test]
    public function test_user_unique_within_same_operator(): void
    {
        // Mismo operator, mismo user → bajo 1:N esto sigue siendo 1:1
        // DENTRO del operador: una misma persona no se carga dos veces
        // como chofer en el mismo operador. uuids y dnis distintos para
        // que la violación sea CLARAMENTE del compuesto (operator_id,
        // user_id), no del unique de uuid ni de algún otro accidente.
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1, null, '11111111'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($this->validDriverRow($opId, $u1, null, '22222222'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            '(operator_id, user_id) debe ser unique — 1:1 dentro del operador (reformulación REGLA-037)'
        );
    }

    #[Test]
    public function test_same_user_allowed_across_different_operators(): void
    {
        // Operators distintos, MISMO user → AMBOS inserts deben pasar.
        // ESTA prueba el modelo B: la misma persona es driver de N
        // operadores. Caza regresión al 1:1 global de la REGLA-037
        // original (user_id unique simple), que bloqueaba este caso
        // y contradecía ADR-0012 (Spatie teams).
        $opA = $this->makeOperator('30-11111111-1');
        $opB = $this->makeOperator('30-22222222-2');
        $u1 = $this->makeUser('u1@test.local');

        DB::table(self::TABLE)->insert($this->validDriverRow($opA, $u1));
        DB::table(self::TABLE)->insert($this->validDriverRow($opB, $u1));

        $count = DB::table(self::TABLE)->where('user_id', $u1)->count();
        $this->assertSame(
            2,
            $count,
            'mismo user debe poder ser driver en operadores distintos (1:N, alinea con ADR-0012)'
        );
    }

    // ========================================================================
    // CAPA 5 — Cascade FK + asimetría SoftDeletes
    // ========================================================================

    #[Test]
    public function test_force_delete_user_cascades_drivers(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // forceDelete físico del user (escenario extraordinario tipo
        // GDPR/cleanup) limpia todos los drivers que apunten a él en
        // cualquier operador. user tiene SoftDeletes propio → en
        // operación normal nunca se borra físicamente, sino que se
        // setea deleted_at (ver test_soft_delete_user_does_not_remove_driver).
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');
        $row = $this->validDriverRow($opId, $u1);
        DB::table(self::TABLE)->insert($row);
        $dId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $dId]);

        DB::table('users')->where('id', $u1)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $dId]);
    }

    #[Test]
    public function test_force_delete_operator_cascades_drivers(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Gate 1 simple: driver cuelga directo del operator. Paridad
        // con vehicles (T01-K).
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');
        $row = $this->validDriverRow($opId, $u1);
        DB::table(self::TABLE)->insert($row);
        $dId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $dId]);

        DB::table('operators')->where('id', $opId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $dId]);
    }

    #[Test]
    public function test_soft_delete_user_does_not_remove_driver(): void
    {
        // Patrón 10 sabor 3: padre (users) con SoftDeletes propio, hijo
        // (drivers) con SoftDeletes propio también, pero el cascade FK
        // solo dispara en forceDelete. UPDATE deleted_at en users NO
        // dispara cascade → el driver queda intacto. Comportamiento
        // operativo normal: si se "suspende" un user, el driver sigue
        // existiendo en BD (puede reactivarse). No requiere FK guard:
        // es solo UPDATE.
        $opId = $this->makeOperator();
        $u1 = $this->makeUser('u1@test.local');
        $row = $this->validDriverRow($opId, $u1);
        DB::table(self::TABLE)->insert($row);
        $dId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        DB::table('users')->where('id', $u1)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas(self::TABLE, [
            'id' => $dId,
            'deleted_at' => null,
        ]);
    }
}
