<?php

namespace Tests\Feature\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo User (T03 ciclo #3a — ADR-0015 / ADR-0017).
 *
 * User es entidad GLOBAL (ADR-0017 D1/D3): se audita vía owen-it, pero su tag
 * de scope es su PROPIO id, no un operator_id (no tiene; pertenece a N operadores
 * vía operator_user). Mismo criterio que Operator (la raíz). Por su jerarquía
 * Authenticatable (D4) User NO extiende BaseAuditableModel: aplica owen-it directo.
 *
 * Setup: se crea el User con UserFactory porque users.uuid es NOT NULL unique y
 * el modelo User no auto-genera uuid (lo hace la factory). NO se bindea Operator:
 * User es global y no usa BelongsToOperator.
 *
 * El conteo se afirma consultando `audits` DIRECTAMENTE con DB::table (no vía
 * ->audits()): en RED, sin el trait, la relación no existiría y el test fallaría
 * por "method audits() not found" enmascarando la causa real (0 rows).
 *
 * Driver de tests = SQLite :memory: (phpunit.xml). audit.console activo en TestCase.
 */
class UserAuditingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function genera_un_audit_created_al_crear_un_user(): void
    {
        $user = User::factory()->create();

        // Confirma que el User SÍ persistió: el RED debe ser "0 audits",
        // no "no se pudo crear el User".
        $this->assertNotNull($user->id, 'el User debe persistir antes de verificar la auditoría');

        $audits = DB::table('audits')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $user->id)
            ->get();

        $this->assertCount(
            1,
            $audits,
            'crear un User debe generar exactamente 1 audit (trait Auditable)'
        );

        $this->assertSame(
            'created',
            $audits->first()->event,
            "el audit debe registrar el evento 'created'"
        );
    }

    #[Test]
    public function el_audit_taggea_con_el_id_propio_del_user(): void
    {
        $user = User::factory()->create();

        $audit = DB::table('audits')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $user->id)
            ->first();

        $this->assertNotNull(
            $audit,
            'debe existir un audit para el User recién creado'
        );

        // User es global: el tag de scope es su PROPIO id, no un operator_id.
        $this->assertStringContainsString(
            (string) $user->id,
            (string) $audit->tags,
            'tags del audit debe contener el id propio del User (entidad global, ADR-0017)'
        );
    }
}
